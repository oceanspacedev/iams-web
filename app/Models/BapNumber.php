<?php

namespace App\Models;

use App\Support\PublicAssetHelper;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class BapNumber extends Model
{
    use SoftDeletes;

    public const STATUS_PENDING = 'PENDING';
    public const STATUS_SELESAI = 'SELESAI';

    public const SO_RESULT_TYPES = [
        'NBH',
        'NBL',
        'KOREKSI',
        'WRITE OFF',
        'SELISIH',
        'KESESUAIAN',
        'FRAUD',
        'DENDA',
        'NBH CASHBACK',
        'LAINNYA',
    ];

    protected $fillable = [
        'bap_date',
        'business_entities',
        'primary_business_entity',
        'bap_number',
        'formatted_bap_number',
        'pic',
        'store_code',
        'purpose',
        'so_result_types',
        'nominal',
        'status',
        'attachment_path',
        'attachment_name',
        'created_by',
    ];

    protected $casts = [
        'bap_date'          => 'date:Y-m-d',
        'business_entities' => 'array',
        'bap_number'        => 'integer',
        'so_result_types'   => 'array',
        'nominal'           => 'decimal:2',
    ];

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function attachmentUrl(): ?string
    {
        return PublicAssetHelper::url($this->attachment_path);
    }

    public function statusLabel(): string
    {
        return $this->status === self::STATUS_SELESAI ? 'Selesai' : 'Pending';
    }

    public static function nextNumberForEntity(string $primaryEntity, int $year): int
    {
        $max = (int) static::withTrashed()
            ->where('primary_business_entity', $primaryEntity)
            ->whereYear('bap_date', $year)
            ->max('bap_number');

        return $max + 1;
    }

    public static function formatNumberString(int $sequence, string $letterCode, Carbon $date): string
    {
        return Bap::formatNumber($sequence, $letterCode, $date);
    }
}
