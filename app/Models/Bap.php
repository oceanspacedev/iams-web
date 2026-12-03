<?php

namespace App\Models;

use App\Support\PublicAssetHelper;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class Bap extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'number',
        'sequence',
        'year',
        'business_entity_id',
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

    public function auditorSignatureUrl(): ?string
    {
        return PublicAssetHelper::url($this->auditor_signature_path);
    }

    public function auditorSignatureDataUri(): ?string
    {
        return PublicAssetHelper::dataUri($this->auditor_signature_path);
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
