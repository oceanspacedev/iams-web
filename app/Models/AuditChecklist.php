<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class AuditChecklist extends Model
{
    use SoftDeletes;

    public const STATUS_DRAFT = 'DRAFT';
    public const STATUS_COMPLETED = 'COMPLETED';

    public const TARGET_STORE = 'store';
    public const TARGET_BUSINESS_ENTITY = 'business_entity';

    public const ANSWER_VERIFIED = 'VERIFIED';
    public const ANSWER_NOT_VERIFIED = 'NOT_VERIFIED';
    public const ANSWER_NA = 'NA';

    protected $fillable = [
        'checklist_number',
        'checklist_template_id',
        'template_name',
        'target_type',
        'store_id',
        'store_name',
        'store_code',
        'business_entity',
        'business_entity_id',
        'audit_id',
        'check_date',
        'audit_mode',
        'auditor_name',
        'auditee_pic',
        'general_notes',
        'status',
        'responses',
        'total_items',
        'answered_items',
        'verified_count',
        'not_verified_count',
        'na_count',
        'compliance_score',
        'created_by',
    ];

    protected $casts = [
        'check_date'         => 'date:Y-m-d',
        'responses'          => 'array',
        'total_items'        => 'integer',
        'answered_items'     => 'integer',
        'verified_count'     => 'integer',
        'not_verified_count' => 'integer',
        'na_count'           => 'integer',
        'compliance_score'   => 'decimal:2',
    ];

    public function template(): BelongsTo
    {
        return $this->belongsTo(ChecklistTemplate::class, 'checklist_template_id');
    }

    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class)->withTrashed();
    }

    public function businessEntity(): BelongsTo
    {
        return $this->belongsTo(BusinessEntity::class, 'business_entity_id');
    }

    public function audit(): BelongsTo
    {
        return $this->belongsTo(Audit::class)->withTrashed();
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function histories(): HasMany
    {
        return $this->hasMany(AuditChecklistHistory::class, 'audit_checklist_id')->orderByDesc('id');
    }

    /**
     * Find an existing non-deleted checklist for the same template, unit/entity, and calendar month.
     */
    public static function findExistingForPeriod(
        ?int $templateId,
        string $targetType,
        ?int $storeId,
        ?int $businessEntityId,
        ?string $businessEntityName,
        Carbon $date,
        ?int $ignoreId = null
    ): ?self {
        if (!$templateId) {
            return null;
        }

        $query = static::query()
            ->where('checklist_template_id', $templateId)
            ->where('target_type', $targetType)
            ->whereBetween('check_date', [
                $date->copy()->startOfMonth()->toDateString(),
                $date->copy()->endOfMonth()->toDateString(),
            ]);

        if ($ignoreId) {
            $query->where('id', '!=', $ignoreId);
        }

        if ($targetType === self::TARGET_STORE) {
            if (!$storeId) {
                return null;
            }
            $query->where('store_id', $storeId);
        } else {
            $normalized = mb_strtolower(trim((string) $businessEntityName));
            if (!$businessEntityId && $normalized === '') {
                return null;
            }
            $query->where(function ($q) use ($businessEntityId, $normalized) {
                if ($businessEntityId) {
                    $q->where('business_entity_id', $businessEntityId);
                }
                if ($normalized !== '') {
                    $method = $businessEntityId ? 'orWhereRaw' : 'whereRaw';
                    $q->{$method}('LOWER(TRIM(business_entity)) = ?', [$normalized]);
                }
            });
        }

        return $query->orderByDesc('id')->first();
    }

    public function statusLabel(): string
    {
        return $this->status === self::STATUS_DRAFT ? 'Draft' : 'Selesai';
    }

    public static function answerLabel(?string $answer): string
    {
        return match ($answer) {
            self::ANSWER_VERIFIED     => 'Sesuai',
            self::ANSWER_NOT_VERIFIED => 'Tidak Sesuai',
            self::ANSWER_NA           => 'N/A',
            default                   => 'Belum Diisi',
        };
    }

    public static function nextNumberForDate(Carbon $date): string
    {
        $year = $date->format('Y');
        $prefix = "CHK/{$year}/";

        $last = static::withTrashed()
            ->where('checklist_number', 'like', $prefix . '%')
            ->orderByDesc('id')
            ->value('checklist_number');

        $seq = 1;
        if (is_string($last) && preg_match('/(\d+)$/', $last, $m)) {
            $seq = ((int) $m[1]) + 1;
        }

        do {
            $candidate = $prefix . str_pad((string) $seq, 3, '0', STR_PAD_LEFT);
            $seq++;
        } while (static::withTrashed()->where('checklist_number', $candidate)->exists());

        return $candidate;
    }

    /**
     * Compute aggregate counters and compliance percentage from structured responses.
     *
     * @param  array<int, array<string, mixed>>  $sections
     * @return array{total_items: int, answered_items: int, verified_count: int, not_verified_count: int, na_count: int, compliance_score: float}
     */
    public static function summarizeResponses(array $sections): array
    {
        $total = 0;
        $answered = 0;
        $verified = 0;
        $notVerified = 0;
        $na = 0;

        foreach ($sections as $section) {
            foreach (($section['items'] ?? []) as $item) {
                $total++;
                $ans = $item['answer'] ?? null;
                if ($ans === self::ANSWER_VERIFIED) {
                    $answered++;
                    $verified++;
                } elseif ($ans === self::ANSWER_NOT_VERIFIED) {
                    $answered++;
                    $notVerified++;
                } elseif ($ans === self::ANSWER_NA) {
                    $answered++;
                    $na++;
                }
            }
        }

        $applicable = $verified + $notVerified;
        $score = $applicable > 0 ? round(($verified / $applicable) * 100, 2) : 0.0;

        return [
            'total_items'        => $total,
            'answered_items'     => $answered,
            'verified_count'     => $verified,
            'not_verified_count' => $notVerified,
            'na_count'           => $na,
            'compliance_score'   => $score,
        ];
    }
}
