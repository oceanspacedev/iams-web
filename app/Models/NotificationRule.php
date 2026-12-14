<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class NotificationRule extends Model
{
    public const SCOPE_AUDIT_SCHEDULE = 'AUDIT_SCHEDULE';
    public const SCOPE_ACTION_PLAN    = 'ACTION_PLAN';

    public const SCOPES = [
        self::SCOPE_AUDIT_SCHEDULE,
        self::SCOPE_ACTION_PLAN,
    ];

    public const ACTION_PLAN_SEVERITIES = [
        'MINOR',
        'MEDIUM',
        'MAJOR',
        'ALL',
        'OVERDUE',
        'UNFILLED',
    ];

    protected $fillable = [
        'name',
        'rule_scope',
        'severity',
        'days_before',
        'send_time',
        'channel',
        'recipient_type',
        'is_active',
    ];

    protected $casts = [
        'days_before' => 'integer',
        'is_active'   => 'boolean',
    ];

    public function auditNotifications(): HasMany
    {
        return $this->hasMany(AuditNotification::class);
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    public function scopeAuditSchedule($query)
    {
        return $query->where(function ($q) {
            $q->where('rule_scope', self::SCOPE_AUDIT_SCHEDULE)
              ->orWhereNull('rule_scope');
        });
    }

    public function scopeActionPlan($query)
    {
        return $query->where('rule_scope', self::SCOPE_ACTION_PLAN);
    }

    public function isActionPlanRule(): bool
    {
        return $this->rule_scope === self::SCOPE_ACTION_PLAN;
    }

    public function trackingCode(): string
    {
        return match ($this->severity) {
            'OVERDUE'  => 'OVERDUE',
            'UNFILLED' => 'UNFILLED',
            default    => 'H-' . (int) $this->days_before,
        };
    }
}
