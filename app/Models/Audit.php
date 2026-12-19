<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

class Audit extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'audit_number',
        'title',
        'store_id',
        'category_id',
        'audit_type',
        'location',
        'auditor_id',
        'audit_date',
        'audit_time',
        'status',
        'notes',
    ];

    protected $casts = [
        'audit_date' => 'date:Y-m-d',
        'status'     => 'string',
    ];

    protected static function booted(): void
    {
        static::deleting(function (self $audit) {
            if ($audit->isForceDeleting()) {
                return;
            }

            $suffix = '-DEL-' . $audit->id;
            $current = (string) ($audit->audit_number ?? '');
            if ($current !== '' && !str_ends_with($current, $suffix)) {
                $maxBase = max(1, 50 - strlen($suffix));
                $audit->audit_number = mb_substr($current, 0, $maxBase) . $suffix;
                $audit->saveQuietly();
            }
        });
    }

    // Relationships
    public function category(): BelongsTo
    {
        return $this->belongsTo(AuditCategory::class, 'category_id')->withTrashed();
    }

    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class)->withTrashed();
    }

    public function auditor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'auditor_id');
    }

    public function auditors(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'audit_auditor');
    }

    public function scheduledAuditors(): BelongsToMany
    {
        return $this->auditors()->wherePivot('is_scheduled', true);
    }

    public function closureCoordinators(): BelongsToMany
    {
        return $this->scheduledAuditors()->whereHas('roles', fn ($q) => $q->where('name', 'coordinator'))
            ->where('users.is_active', true);
    }

    /**
     * Resolve active coordinators authorized to approve closure for this audit.
     * Priority:
     * 1. Active coordinators explicitly scheduled in this audit's team (is_scheduled = true).
     * 2. Active coordinators assigned to this audit's category in Users master.
     */
    public function resolveClosureCoordinators(): \Illuminate\Database\Eloquent\Collection
    {
        $scheduled = $this->closureCoordinators()
            ->orderBy('users.name')
            ->get();

        if ($scheduled->isNotEmpty()) {
            return $scheduled;
        }

        if (!$this->category_id) {
            return new \Illuminate\Database\Eloquent\Collection();
        }

        return User::whereHas('roles', fn ($q) => $q->where('name', 'coordinator'))
            ->where('is_active', true)
            ->where(function ($q) {
                $q->whereHas('auditCategories', fn ($cq) => $cq->where('audit_categories.id', $this->category_id))
                  ->orWhere('audit_category_id', $this->category_id);
            })
            ->orderBy('name')
            ->get();
    }

    public function canBeApprovedBy(?User $user): bool
    {
        if (!$user) {
            return false;
        }

        return $this->resolveClosureCoordinators()->contains('id', $user->id);
    }

    public function scopeForClosureCoordinator($query, User $user)
    {
        $isActiveCoordinator = User::whereKey($user->id)
            ->where('is_active', true)
            ->whereHas('roles', fn ($q) => $q->where('name', 'coordinator'))
            ->exists();

        if (!$isActiveCoordinator) {
            return $query->whereRaw('1 = 0');
        }

        $categoryIds = $user->monitoredCategoryIds();

        return $query->where(function ($q) use ($user, $categoryIds) {
            $q->whereHas('closureCoordinators', fn ($members) => $members->whereKey($user->id));

            if (!empty($categoryIds)) {
                $q->orWhere(function ($fallback) use ($categoryIds) {
                    $fallback->whereDoesntHave('closureCoordinators')
                        ->whereIn('audits.category_id', $categoryIds);
                });
            }
        });
    }

    public function findings(): HasMany
    {
        return $this->hasMany(Finding::class);
    }

    public function qualityFindings(): HasMany
    {
        return $this->hasMany(QualityFinding::class);
    }

    public function documents(): HasMany
    {
        return $this->hasMany(AuditDocument::class);
    }

    public function notifications(): HasMany
    {
        return $this->hasMany(AuditNotification::class);
    }

    public function closureRequests(): HasMany
    {
        return $this->hasMany(AuditClosureRequest::class);
    }

    public function latestClosureRequest(): HasOne
    {
        return $this->hasOne(AuditClosureRequest::class)->latestOfMany();
    }

    // Scopes
    public function scopeForAuditor($query, int $userId)
    {
        return $query->where(function ($q) use ($userId) {
            $q->where('auditor_id', $userId)
              ->orWhereHas('auditors', fn ($sub) => $sub->where('users.id', $userId))
              ->orWhere(fn ($unassigned) => $unassigned->whereNull('auditor_id')->whereDoesntHave('auditors'));
        });
    }

    /**
     * Automatically assign the latest acting user (uploader/updater) as active auditor on duty,
     * while preserving any previously added team auditors.
     */
    public function recordActingAuditor(?User $actor): void
    {
        if (!$actor) {
            return;
        }

        if ((int) $this->auditor_id !== (int) $actor->id) {
            $this->auditor_id = $actor->id;
            $this->save();
        }

        // Recording activity must never grant closure approval rights.
        $this->getConnection()->table('audit_auditor')->insertOrIgnore([
            'audit_id' => $this->id, 'user_id' => $actor->id, 'is_scheduled' => false,
        ]);
    }

    public function scopeForStore($query, int $storeId)
    {
        return $query->where('store_id', $storeId);
    }

    public function scopeActive($query)
    {
        return $query->whereIn('status', ['PLANNED', 'IN_PROGRESS']);
    }

    // Auto-generate unique audit number (safe against soft-deleted collisions)
    public static function generateNumber(): string
    {
        $prefix = 'AUD';
        $year   = now()->format('Y');
        $month  = now()->format('m');
        $seq    = static::withTrashed()->whereYear('created_at', $year)->whereMonth('created_at', $month)->count() + 1;

        do {
            $candidate = sprintf('%s/%s/%s/%04d', $prefix, $year, $month, $seq);
            $seq++;
        } while (static::withTrashed()->where('audit_number', $candidate)->exists());

        return $candidate;
    }

    /**
     * Automatically calculate and synchronize notification schedules based on NotificationRules.
     */
    public function syncNotificationSchedules(): void
    {
        $rules = NotificationRule::auditSchedule()->get();

        foreach ($rules as $rule) {
            $sendTime = $rule->send_time ?: '08:00';
            $dateStr = $this->audit_date->format('Y-m-d');
            $scheduledAt = Carbon::parse("{$dateStr} {$sendTime}")->subDays($rule->days_before);

            $notification = $this->notifications()->firstOrNew([
                'notification_rule_id' => $rule->id,
            ]);

            // Don't modify already sent notifications
            if ($notification->status === 'SENT') {
                continue;
            }

            $notification->scheduled_at = $scheduledAt;
            $notification->channel      = $rule->channel ?: 'whatsapp';
            $notification->status       = $rule->is_active ? 'PENDING' : 'INACTIVE';
            $notification->save();
        }
    }
}
