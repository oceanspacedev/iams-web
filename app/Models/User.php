<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Spatie\Permission\Traits\HasRoles;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, HasRoles, Notifiable;

    protected $fillable = [
        'name',
        'email',
        'phone',
        'password',
        'is_active',
        'approval_status',
        'requested_role',
        'audit_category_id',
        'rejection_reason',
    ];

    public function auditCategory(): BelongsTo
    {
        return $this->belongsTo(AuditCategory::class)->withTrashed();
    }

    public function auditCategories(): BelongsToMany
    {
        return $this->belongsToMany(AuditCategory::class, 'audit_category_user')
            ->withTrashed()
            ->withTimestamps();
    }

    public function syncAuditCategories(array $categoryIds): void
    {
        $cleanIds = collect($categoryIds)
            ->filter(fn ($id) => is_numeric($id) && (int) $id > 0)
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->all();

        $this->auditCategories()->sync($cleanIds);
        $this->update(['audit_category_id' => $cleanIds[0] ?? null]);
        $this->unsetRelation('auditCategories');
        $this->unsetRelation('auditCategory');
    }

    /**
     * Admin, Chief, dan Asmen bebas melihat temuan dari seluruh kategori audit.
     */
    public function isMonitoringCategoryUnrestricted(): bool
    {
        return $this->hasAnyRole(['admin', 'chief', 'asmen']);
    }

    /**
     * Pembatasan kategori berlaku khusus untuk Coordinator dan Staff/Auditor.
     */
    public function hasCategoryScopedFindings(): bool
    {
        return !$this->isMonitoringCategoryUnrestricted()
            && $this->hasAnyRole(['coordinator', 'auditor']);
    }

    /**
     * Daftar ID kategori audit yang dimonitor user (kosong jika unrestricted atau belum ditetapkan).
     *
     * @return array<int, int>
     */
    public function monitoredCategoryIds(): array
    {
        if (!$this->hasCategoryScopedFindings()) {
            return [];
        }

        $ids = $this->relationLoaded('auditCategories')
            ? $this->auditCategories->pluck('id')->all()
            : $this->auditCategories()->pluck('audit_categories.id')->all();

        $clean = collect($ids)
            ->map(fn ($id) => (int) $id)
            ->filter(fn ($id) => $id > 0)
            ->unique()
            ->values()
            ->all();

        if (empty($clean) && $this->audit_category_id) {
            return [(int) $this->audit_category_id];
        }

        return $clean;
    }

    public function monitoredCategoryLabel(): ?string
    {
        $ids = $this->monitoredCategoryIds();
        if (empty($ids)) {
            return null;
        }

        return AuditCategory::withTrashed()
            ->whereIn('id', $ids)
            ->orderBy('name')
            ->pluck('name')
            ->implode(', ');
    }

    /**
     * ID kategori audit pertama yang dimonitor user (null jika unrestricted atau belum ditetapkan).
     */
    public function monitoredCategoryId(): ?int
    {
        return $this->monitoredCategoryIds()[0] ?? null;
    }

    public function monitorsAuditCategory(?int $categoryId): bool
    {
        $scopedIds = $this->monitoredCategoryIds();
        if (empty($scopedIds)) {
            return !$this->hasCategoryScopedFindings();
        }

        return $categoryId !== null && in_array($categoryId, $scopedIds, true);
    }

    /**
     * Koordinator aktif yang membawahi kategori audit tertentu.
     * Prioritas: koordinator kategori cocok -> koordinator belum di-set kategori -> semua koordinator aktif.
     */
    public static function coordinatorsForAuditCategory(?int $categoryId): \Illuminate\Database\Eloquent\Collection
    {
        return static::resolveUsersForCategory(['coordinator'], $categoryId);
    }

    /**
     * Koordinator & Staff aktif untuk jadwal audit yang belum menunjuk auditor tertentu.
     */
    public static function teamForUnassignedAuditCategory(?int $categoryId): \Illuminate\Database\Eloquent\Collection
    {
        return static::resolveUsersForCategory(['coordinator', 'auditor'], $categoryId);
    }

    private static function resolveUsersForCategory(array $roles, ?int $categoryId): \Illuminate\Database\Eloquent\Collection
    {
        $base = static::whereHas('roles', fn ($q) => $q->whereIn('name', $roles))
            ->where('is_active', true)
            ->orderBy('name');

        if ($categoryId !== null) {
            $matched = (clone $base)
                ->where(function ($q) use ($categoryId) {
                    $q->whereHas('auditCategories', fn ($cq) => $cq->where('audit_categories.id', $categoryId))
                      ->orWhere('audit_category_id', $categoryId);
                })
                ->get();

            if ($matched->isNotEmpty()) {
                return $matched;
            }

            $unassigned = (clone $base)
                ->whereDoesntHave('auditCategories')
                ->whereNull('audit_category_id')
                ->get();

            if ($unassigned->isNotEmpty()) {
                return $unassigned;
            }
        }

        return $base->get();
    }

    public function isApproved(): bool
    {
        return $this->approval_status === 'approved';
    }

    public function isPendingApproval(): bool
    {
        return $this->approval_status === 'pending';
    }

    public function isRejected(): bool
    {
        return $this->approval_status === 'rejected';
    }

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password'          => 'hashed',
            'is_active'         => 'boolean',
        ];
    }

    // Relationships
    public function audits(): HasMany
    {
        return $this->hasMany(Audit::class, 'auditor_id');
    }

    public function assignedAudits(): BelongsToMany
    {
        return $this->belongsToMany(Audit::class, 'audit_auditor');
    }

    public function stores(): BelongsToMany
    {
        return $this->belongsToMany(Store::class, 'store_user');
    }

    public function uploadedEvidences(): HasMany
    {
        return $this->hasMany(Evidence::class, 'uploaded_by');
    }

    public function verifiedEvidences(): HasMany
    {
        return $this->hasMany(Evidence::class, 'verified_by');
    }

    // Helpers
    public function isAdmin(): bool
    {
        return $this->hasRole('admin');
    }

    public function isChief(): bool
    {
        return $this->hasRole('chief');
    }

    public function isAsmen(): bool
    {
        return $this->hasRole('asmen');
    }

    public function isCoordinator(): bool
    {
        return $this->hasRole('coordinator');
    }

    public function isAuditor(): bool
    {
        return $this->hasRole('auditor');
    }

    public function isAuditee(): bool
    {
        return $this->hasRole('auditee');
    }

    public function getRedirectRoute(): string
    {
        if ($this->isAdmin()) {
            return '/admin/dashboard';
        }
        if ($this->isChief() || $this->isAsmen() || $this->isCoordinator()) {
            return '/coordinator/dashboard';
        }
        if ($this->isAuditor()) {
            return '/auditor/dashboard';
        }

        return '/coordinator/dashboard';
    }
}
