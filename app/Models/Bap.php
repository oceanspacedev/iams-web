<?php

namespace App\Models;

use App\Support\PublicAssetHelper;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

class Bap extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'number',
        'sequence',
        'year',
        'business_entity_id',
        'custom_entity_name',
        'custom_entity_code',
        'custom_entity_address',
        'custom_entity_phone',
        'store_id',
        'audit_id',
        'subject',
        'location_label',
        'bap_date',
        'city',
        'intro_text',
        'finding_text',
        'table_template',
        'item_groups',
        'total_loss',
        'loss_narrative',
        'responsibles',
        'auditor_name',
        'auditor_position',
        'auditor_signature_path',
        'created_by',
    ];

    protected $casts = [
        'sequence'     => 'integer',
        'year'         => 'integer',
        'bap_date'     => 'date:Y-m-d',
        'item_groups'  => 'array',
        'total_loss'   => 'decimal:2',
        'responsibles' => 'array',
    ];

    private const ROMAN_MONTHS = [
        1  => 'I',
        2  => 'II',
        3  => 'III',
        4  => 'IV',
        5  => 'V',
        6  => 'VI',
        7  => 'VII',
        8  => 'VIII',
        9  => 'IX',
        10 => 'X',
        11 => 'XI',
        12 => 'XII',
    ];

    public function businessEntity(): BelongsTo
    {
        return $this->belongsTo(BusinessEntity::class);
    }

    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class)->withTrashed();
    }

    public function audit(): BelongsTo
    {
        return $this->belongsTo(Audit::class)->withTrashed();
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function bapNumber(): HasOne
    {
        return $this->hasOne(BapNumber::class, 'bap_id');
    }

    public function auditorSignatureUrl(): ?string
    {
        return PublicAssetHelper::url($this->auditor_signature_path);
    }

    public function auditorSignatureDataUri(): ?string
    {
        return PublicAssetHelper::dataUri($this->auditor_signature_path);
    }

    public function resolvedEntityData(): ?array
    {
        if ($this->businessEntity) {
            return [
                'id'          => $this->businessEntity->id,
                'name'        => $this->businessEntity->name,
                'legal_name'  => $this->businessEntity->letterheadName(),
                'letter_code' => $this->businessEntity->letterCode(),
                'address'     => $this->businessEntity->address,
                'phone'       => $this->businessEntity->phone,
                'logo_url'    => $this->businessEntity->logoUrl(),
                'is_custom'   => false,
            ];
        }

        if (filled($this->custom_entity_name)) {
            $code = strtoupper(trim((string) ($this->custom_entity_code ?? ''))) ?: 'IA';

            return [
                'id'          => null,
                'name'        => $this->custom_entity_name,
                'legal_name'  => $this->custom_entity_name,
                'letter_code' => $code,
                'address'     => $this->custom_entity_address,
                'phone'       => $this->custom_entity_phone,
                'logo_url'    => null,
                'is_custom'   => true,
            ];
        }

        return null;
    }

    public function resolvedLetterCode(): string
    {
        if ($this->businessEntity) {
            return $this->businessEntity->letterCode();
        }

        return strtoupper(trim((string) ($this->custom_entity_code ?? ''))) ?: 'IA';
    }

    public static function nextSequenceForYear(int $year): int
    {
        $max = (int) static::withTrashed()
            ->where('year', $year)
            ->max('sequence');

        return $max + 1;
    }

    public static function formatNumber(int $sequence, string $letterCode, Carbon $date): string
    {
        $seqStr = str_pad((string) $sequence, 3, '0', STR_PAD_LEFT);
        $code = strtoupper(trim($letterCode)) ?: 'IA';
        $roman = self::ROMAN_MONTHS[(int) $date->format('n')] ?? 'I';

        return "{$seqStr}/INTERNAL AUDIT/{$code}/{$roman}/{$date->format('Y')}";
    }
}
