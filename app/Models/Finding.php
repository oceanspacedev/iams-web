<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

class Finding extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'audit_id',
        'category_id',
        'finding_topic',
        'sop_id',
        'finding',
        'loss_amount',
        'surplus_amount',
        'auditor_opinion',
        'recommendation',
        'severity',
        'severity_status',
        'severity_reviewed_by',
        'severity_reviewed_at',
        'severity_notes',
        'is_severity_locked',
        'status',
    ];

    protected $casts = [
        'loss_amount'          => 'decimal:2',
        'surplus_amount'       => 'decimal:2',
        'severity'             => 'string',
        'severity_status'      => 'string',
        'is_severity_locked'   => 'boolean',
        'severity_reviewed_at' => 'datetime',
        'status'               => 'string',
    ];

    // Workflow constants
    const STATUS_OPEN                 = 'OPEN';
    const STATUS_IN_PROGRESS          = 'IN_PROGRESS';
    const STATUS_WAITING_VERIFICATION = 'WAITING_VERIFICATION';
    const STATUS_VERIFIED             = 'VERIFIED';
    const STATUS_CLOSED               = 'CLOSED';

    const SEVERITY_MINOR      = 'MINOR';
    const SEVERITY_MEDIUM     = 'MEDIUM';
    const SEVERITY_MAJOR      = 'MAJOR';
    const SEVERITY_CONTINUOUS = 'CONTINUOUS';
    const SEVERITY_KESESUAIAN = 'KESESUAIAN';

    const NON_SLA_SEVERITIES = [
        self::SEVERITY_CONTINUOUS,
        self::SEVERITY_KESESUAIAN,
    ];

    const VALIDATION_RULE_SEVERITY = 'required|in:MINOR,MEDIUM,MAJOR,CRITICAL,OBSERVATION,CONTINUOUS,KESESUAIAN';

    // Legacy fallback
    const SEVERITY_CRITICAL    = 'CRITICAL';
    const SEVERITY_OBSERVATION = 'OBSERVATION';

    public static function severityOptions(): array
    {
        return [
            self::SEVERITY_MINOR  => [
                'id'       => self::SEVERITY_MINOR,
                'label'    => 'Minor',
                'timeline' => '3 - 7 hari',
                'badge'    => 'bg-sky-100 text-sky-800 border-sky-200',
            ],
            self::SEVERITY_MEDIUM => [
                'id'       => self::SEVERITY_MEDIUM,
                'label'    => 'Medium',
                'timeline' => '8 - 14 hari',
                'badge'    => 'bg-amber-100 text-amber-800 border-amber-300',
            ],
            self::SEVERITY_MAJOR  => [
                'id'       => self::SEVERITY_MAJOR,
                'label'    => 'Major',
                'timeline' => '15 - 30 hari',
                'badge'    => 'bg-rose-100 text-rose-800 border-rose-300',
            ],
            self::SEVERITY_CONTINUOUS => [
                'id'       => self::SEVERITY_CONTINUOUS,
                'label'    => 'Continuous',
                'timeline' => 'Dalam Monitoring',
                'badge'    => 'bg-purple-100 text-purple-800 border-purple-300',
            ],
            self::SEVERITY_KESESUAIAN => [
                'id'       => self::SEVERITY_KESESUAIAN,
                'label'    => 'Kesesuaian',
                'timeline' => 'Tidak Ada Temuan',
                'badge'    => 'bg-sky-100 text-sky-800 border-sky-300',
            ],
        ];
    }

    // Relationships
    public function audit(): BelongsTo
    {
        return $this->belongsTo(Audit::class)->withTrashed();
    }

    public function severityReviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'severity_reviewed_by');
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(AuditCategory::class, 'category_id')->withTrashed();
    }

    public function sop(): BelongsTo
    {
        return $this->belongsTo(Sop::class, 'sop_id')->withTrashed();
    }

    public function actionPlan(): HasOne
    {
        return $this->hasOne(ActionPlan::class);
    }

    public function followUp(): HasOne
    {
        return $this->hasOne(FindingFollowUp::class);
    }

    public function evidences(): HasMany
    {
        return $this->hasMany(Evidence::class);
    }

    public function qualityReport(): HasOne
    {
        return $this->hasOne(QualityFinding::class);
    }

    public function documents(): HasMany
    {
        return $this->hasMany(AuditDocument::class);
    }

    // Scopes
    public function scopeOpen($query)
    {
        return $query->where('status', self::STATUS_OPEN);
    }

    public function scopeWaitingVerification($query)
    {
        return $query->where('status', self::STATUS_WAITING_VERIFICATION);
    }

    public function scopeForCategory($query, int $categoryId)
    {
        return $this->scopeForCategories($query, [$categoryId]);
    }

    /**
     * @param  array<int, int>  $categoryIds
     */
    public function scopeForCategories($query, array $categoryIds)
    {
        return $query->where(function ($q) use ($categoryIds) {
            $q->whereHas('audit', fn ($audit) => $audit->whereIn('audits.category_id', $categoryIds))
                ->orWhere(function ($legacy) use ($categoryIds) {
                    $legacy->whereIn('findings.category_id', $categoryIds)
                        ->whereHas('audit', fn ($audit) => $audit->whereNull('audits.category_id'));
                });
        });
    }

    /**
     * Terapkan visibilitas temuan sesuai role & kategori audit akun:
     * - Admin, Chief, Asmen: semua kategori.
     * - Koordinator & Staff (jika >= 1 kategori ditetapkan): semua temuan pada kategori auditnya.
     * - Staff sebelum kategori ditetapkan: fallback ke penugasan auditnya agar tetap bisa bekerja.
     */
    public function scopeVisibleToUser($query, User $user)
    {
        $categoryIds = $user->monitoredCategoryIds();
        if (!empty($categoryIds)) {
            if (!$user->hasRole('coordinator') && $user->isAuditor()) {
                return $query->where(function ($q) use ($categoryIds, $user) {
                    $q->forCategories($categoryIds)
                        ->orWhereHas('audit', fn ($audit) => $audit->forAuditor((int) $user->id));
                });
            }

            return $query->forCategories($categoryIds);
        }

        if ($user->hasCategoryScopedFindings() && !$user->hasRole('coordinator') && $user->isAuditor()) {
            return $query->whereHas('audit', fn ($q) => $q->forAuditor((int) $user->id));
        }

        return $query;
    }

    public function scopeOverdue($query)
    {
        return $query->whereNotIn('severity', self::NON_SLA_SEVERITIES)
            ->whereHas('actionPlan', function ($q) {
                $q->where('deadline', '<', now()->toDateString())
                  ->where('status', '!=', 'COMPLETED');
            })->whereNotIn('status', [self::STATUS_VERIFIED, self::STATUS_CLOSED]);
    }

    public function scopeClosedOnTime($query)
    {
        return $query->where('status', self::STATUS_CLOSED)
            ->where(function ($q) {
                $q->whereIn('severity', self::NON_SLA_SEVERITIES)
                  ->orWhereDoesntHave('actionPlan')
                  ->orWhereHas('actionPlan', function ($ap) {
                      $ap->whereNull('deadline')
                         ->orWhereRaw('DATE(findings.updated_at) <= action_plans.deadline');
                  });
            });
    }

    public function scopeClosedOverdue($query)
    {
        return $query->where('status', self::STATUS_CLOSED)
            ->whereNotIn('severity', self::NON_SLA_SEVERITIES)
            ->whereHas('actionPlan', function ($ap) {
                $ap->whereNotNull('deadline')
                   ->whereRaw('DATE(findings.updated_at) > action_plans.deadline');
            });
    }

    // Helpers
    public function isContinuous(): bool
    {
        return $this->severity === self::SEVERITY_CONTINUOUS;
    }

    public function isKesesuaian(): bool
    {
        return $this->severity === self::SEVERITY_KESESUAIAN;
    }

    public function isWithoutDeadline(): bool
    {
        return in_array($this->severity, self::NON_SLA_SEVERITIES, true);
    }

    public function isCloseable(): bool
    {
        return $this->status !== self::STATUS_CLOSED;
    }

    public function canUploadEvidence(): bool
    {
        return $this->status !== self::STATUS_CLOSED;
    }

    public static function hasDecimalCents(mixed $amount): bool
    {
        return ((int) round(abs((float) ($amount ?? 0)) * 100) % 100) !== 0;
    }

    public static function formatRupiah(mixed $amount, bool $withPrefix = true): string
    {
        $num = (float) ($amount ?? 0);
        $decimals = self::hasDecimalCents($num) ? 2 : 0;
        $formatted = number_format($num, $decimals, ',', '.');

        return $withPrefix ? "Rp {$formatted}" : $formatted;
    }
}
