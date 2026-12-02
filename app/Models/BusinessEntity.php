<?php

namespace App\Models;

use App\Support\PublicAssetHelper;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

class BusinessEntity extends Model
{
    protected $fillable = [
        'name',
        'legal_name',
        'letter_code',
        'address',
        'phone',
        'logo_path',
        'is_active',
        'sort_order',
    ];

    protected $casts = [
        'is_active'  => 'boolean',
        'sort_order' => 'integer',
    ];

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    /**
     * @return array<int, string>
     */
    public static function activeNames(): array
    {
        return static::active()
            ->orderBy('sort_order')
            ->orderBy('name')
            ->pluck('name')
            ->all();
    }

    /**
     * Normalized key used to match the comma-separated names stored on stores.
     */
    public static function compactKey(?string $name): string
    {
        return strtolower(preg_replace('/\s+/', '', (string) $name));
    }

    /**
     * Alphanumeric-only key to tolerate punctuation like dots/slashes in legal names.
     */
    public static function normalizedKey(?string $name): string
    {
        return preg_replace('/[^a-z0-9]/', '', strtolower((string) $name)) ?? '';
    }

    /**
     * Strip corporate prefixes (PT, CV, UD, TBK) for fuzzy matching.
     */
    private static function strippedCorporateKey(?string $name): string
    {
        $clean = preg_replace('/\b(pt|cv|ud|tbk)\b\.?/i', '', (string) $name);

        return self::normalizedKey($clean);
    }

    /**
     * Resolve BusinessEntity records matching a store's comma-separated business_entity string.
     *
     * @return Collection<int, static>
     */
    public static function resolveForStore(?string $raw, ?Collection $entities = null): Collection
    {
        $raw = trim((string) $raw);
        if ($raw === '') {
            return collect();
        }

        $pool = $entities ?? static::active()
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get();

        $aliases = [
            'tokomas'        => 'tokomasafiliasi',
            'csaretail'      => 'cvcompleteselular',
            'ptcsaretail'    => 'cvcompleteselular',
            'autoev'         => 'autoev',
            'csn'            => 'ptcompletesolusinusantara',
            'completemulia'  => 'completemulia',
        ];

        $tokens = collect(preg_split('/\s*[,;|]\s*/', $raw))
            ->map(fn ($v) => trim((string) $v))
            ->filter();

        $matched = collect();
        $seenIds = [];

        foreach ($tokens as $token) {
            $tokenCompact = self::compactKey($token);
            $tokenNorm = self::normalizedKey($token);
            $tokenStripped = self::strippedCorporateKey($token);
            $tokenUpper = strtoupper($token);
            $aliasTarget = $aliases[$tokenNorm] ?? null;

            $found = $pool->first(function (self $entity) use ($tokenCompact, $tokenNorm, $tokenStripped, $tokenUpper, $aliasTarget) {
                if (
                    self::compactKey($entity->name) === $tokenCompact
                    || self::compactKey($entity->legal_name) === $tokenCompact
                    || self::normalizedKey($entity->name) === $tokenNorm
                    || self::normalizedKey($entity->legal_name) === $tokenNorm
                ) {
                    return true;
                }

                if (filled($entity->letter_code) && strtoupper(trim((string) $entity->letter_code)) === $tokenUpper) {
                    return true;
                }

                if ($aliasTarget !== null && (
                    self::normalizedKey($entity->name) === $aliasTarget
                    || self::normalizedKey($entity->legal_name) === $aliasTarget
                )) {
                    return true;
                }

                return $tokenStripped !== '' && (
                    self::strippedCorporateKey($entity->name) === $tokenStripped
                    || self::strippedCorporateKey($entity->legal_name) === $tokenStripped
                );
            });

            if ($found && !isset($seenIds[$found->id])) {
                $seenIds[$found->id] = true;
                $matched->push($found);
            }
        }

        return $matched;
    }

    /**
     * Name printed on the letterhead (falls back to the short name).
     */
    public function letterheadName(): string
    {
        return filled($this->legal_name) ? $this->legal_name : $this->name;
    }

    /**
     * Code used in the BAP number, e.g. 388/INTERNAL AUDIT/{CS}/XI/2026.
     */
    public function letterCode(): string
    {
        if (filled($this->letter_code)) {
            return strtoupper($this->letter_code);
        }

        $initials = collect(preg_split('/[\s.]+/', (string) $this->name))
            ->filter(fn ($w) => $w !== '' && !in_array(strtoupper($w), ['PT', 'CV', 'TBK', 'UD'], true))
            ->map(fn ($w) => strtoupper(mb_substr($w, 0, 1)))
            ->implode('');

        return $initials !== '' ? $initials : 'IA';
    }

    public function hasCompleteLetterhead(): bool
    {
        return filled($this->address) && filled($this->logo_path);
    }

    public function logoUrl(): ?string
    {
        return PublicAssetHelper::url($this->logo_path);
    }

    public function logoDataUri(): ?string
    {
        return PublicAssetHelper::dataUri($this->logo_path);
    }

    public function localLogoPath(): ?string
    {
        return PublicAssetHelper::localPath($this->logo_path);
    }

    /**
     * @return array<string, mixed>
     */
    public function toLetterheadArray(): array
    {
        return [
            'id'           => $this->id,
            'name'         => $this->name,
            'legal_name'   => $this->letterheadName(),
            'letter_code'  => $this->letterCode(),
            'address'      => $this->address,
            'phone'        => $this->phone,
            'logo_path'    => $this->logo_path,
            'logo_url'     => $this->logoUrl(),
        ];
    }
}
