<?php

namespace App\Models;

use App\Support\PublicAssetHelper;
use Illuminate\Database\Eloquent\Model;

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
}
