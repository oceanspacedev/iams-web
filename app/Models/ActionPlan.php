<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ActionPlan extends Model
{
    public const REMINDER_DAYS_BY_SEVERITY = [
        Finding::SEVERITY_MINOR    => 1,
        Finding::SEVERITY_MEDIUM   => 3,
        Finding::SEVERITY_MAJOR    => 5,
        Finding::SEVERITY_CRITICAL => 5,
    ];

    protected $fillable = [
        'finding_id',
        'action_plan',
        'response',
        'pic',
        'deadline',
        'status',
        'last_reminder_sent_at',
        'last_reminder_type',
    ];

    protected $casts = [
        'deadline'              => 'date:Y-m-d',
        'status'                => 'string',
        'last_reminder_sent_at' => 'datetime',
    ];

    protected $appends = [
        'formatted_deadline',
    ];

    public function getFormattedDeadlineAttribute(): ?string
    {
        return $this->deadline ? $this->deadline->format('d M Y') : null;
    }

    // Relationships
    public function finding(): BelongsTo
    {
        return $this->belongsTo(Finding::class);
    }

    // Scopes
    public function scopeOverdue($query)
    {
        $today = Carbon::now('Asia/Jakarta')->toDateString();

        return $query->whereNotNull('deadline')
            ->where('deadline', '<', $today)
            ->where('status', '!=', 'COMPLETED')
            ->whereHas('finding', fn ($q) => $q
                ->where('status', '!=', Finding::STATUS_CLOSED)
                ->whereNotIn('severity', Finding::NON_SLA_SEVERITIES));
    }

    public function isClosedOrCompleted(): bool
    {
        if ($this->status === 'COMPLETED') {
            return true;
        }

        if ($this->finding && $this->finding->status === Finding::STATUS_CLOSED) {
            return true;
        }

        return false;
    }

    public function isOverdue(?Carbon $referenceDate = null): bool
    {
        if ($this->isClosedOrCompleted()) {
            return false;
        }

        if ($this->finding && $this->finding->isWithoutDeadline()) {
            return false;
        }

        if (!$this->deadline) {
            return false;
        }

        $today = ($referenceDate ? $referenceDate->copy() : Carbon::now('Asia/Jakarta'))->startOfDay();

        return $this->deadline->copy()->startOfDay()->lt($today);
    }

    public function effectiveStatus(?Carbon $referenceDate = null): string
    {
        if ($this->isClosedOrCompleted()) {
            return 'COMPLETED';
        }

        if ($this->isOverdue($referenceDate)) {
            return 'OVERDUE';
        }

        return $this->status === 'OVERDUE' ? 'IN_PROGRESS' : ($this->status ?: 'OPEN');
    }

    /**
     * Number of days before deadline when automatic WA reminder should be sent.
     * MINOR = H-1, MEDIUM = H-3, MAJOR/CRITICAL = H-5.
     */
    public function reminderDaysBefore(): ?int
    {
        $severity = strtoupper(trim((string) ($this->finding?->severity ?? '')));
        if ($severity === '' || in_array($severity, Finding::NON_SLA_SEVERITIES, true)) {
            return null;
        }

        return self::REMINDER_DAYS_BY_SEVERITY[$severity] ?? null;
    }

    /**
     * Signed day delta from today (Asia/Jakarta) to deadline.
     * Positive = days remaining, 0 = due today, negative = days overdue.
     */
    public function daysUntilDeadline(?Carbon $referenceDate = null): ?int
    {
        if (!$this->deadline) {
            return null;
        }

        $today = ($referenceDate ? $referenceDate->copy() : Carbon::now('Asia/Jakarta'))->startOfDay();
        $deadlineDay = $this->deadline->copy()->startOfDay();

        return (int) $today->diffInDays($deadlineDay, false);
    }

    /**
     * Determine whether an automatic pre-deadline reminder is due today based on severity.
     * Sends on the severity's H-N day (H-1 MINOR, H-3 MEDIUM, H-5 MAJOR) and on H-0 (deadline day).
     */
    public function dueUpcomingReminderCode(?Carbon $referenceDate = null): ?string
    {
        if ($this->isClosedOrCompleted() || !$this->deadline) {
            return null;
        }

        $targetDays = $this->reminderDaysBefore();
        if ($targetDays === null) {
            return null;
        }

        $daysLeft = $this->daysUntilDeadline($referenceDate);
        if ($daysLeft === null || $daysLeft < 0) {
            return null;
        }

        if ($daysLeft === $targetDays) {
            return 'H-' . $targetDays;
        }

        if ($daysLeft === 0) {
            return 'H-0';
        }

        return null;
    }

    public function wasRemindedTodayWith(string $code, ?Carbon $referenceDate = null): bool
    {
        if (!$this->last_reminder_sent_at || $this->last_reminder_type !== $code) {
            return false;
        }

        $today = ($referenceDate ? $referenceDate->copy() : Carbon::now('Asia/Jakarta'))->toDateString();

        return $this->last_reminder_sent_at->copy()->timezone('Asia/Jakarta')->toDateString() === $today;
    }

    /**
     * Synchronize stored status to OVERDUE for past-due open/in-progress plans whose finding is still open.
     */
    public static function syncOverdueStatuses(?Carbon $referenceDate = null): int
    {
        $today = ($referenceDate ? $referenceDate->copy() : Carbon::now('Asia/Jakarta'))->toDateString();

        return static::query()
            ->whereIn('status', ['OPEN', 'IN_PROGRESS'])
            ->whereNotNull('deadline')
            ->where('deadline', '<', $today)
            ->whereHas('finding', fn ($q) => $q
                ->where('status', '!=', Finding::STATUS_CLOSED)
                ->whereNotIn('severity', Finding::NON_SLA_SEVERITIES))
            ->update(['status' => 'OVERDUE']);
    }

    /**
     * Format the configured Action Plan reminder rules matching this plan's severity.
     *
     * @param  \Illuminate\Support\Collection<int, NotificationRule>  $activeRules
     */
    public function configuredReminderLabel(\Illuminate\Support\Collection $activeRules): string
    {
        $severity = strtoupper(trim((string) ($this->finding?->severity ?? '')));
        if ($severity === '' || in_array($severity, Finding::NON_SLA_SEVERITIES, true)) {
            return '—';
        }

        $targetSev = $severity === Finding::SEVERITY_CRITICAL ? Finding::SEVERITY_MAJOR : $severity;

        $matching = $activeRules
            ->filter(fn (NotificationRule $r) => in_array($r->severity, [$targetSev, 'ALL'], true))
            ->map(fn (NotificationRule $r) => 'H-' . (int) $r->days_before . ' (' . $r->send_time . ')')
            ->unique()
            ->values();

        return $matching->isNotEmpty() ? $matching->implode(', ') : 'Nonaktif';
    }

    /**
     * Build a concise human-readable summary of active Action Plan WA rules.
     *
     * @param  \Illuminate\Support\Collection<int, NotificationRule>  $activeRules
     */
    public static function summarizeActiveScheduleRules(\Illuminate\Support\Collection $activeRules): string
    {
        if ($activeRules->isEmpty()) {
            return 'Belum ada aturan reminder Action Plan yang aktif di Jadwal Notifikasi.';
        }

        $parts = $activeRules->map(function (NotificationRule $r) {
            $label = match ($r->severity) {
                'MINOR'    => 'Minor H-' . (int) $r->days_before,
                'MEDIUM'   => 'Medium H-' . (int) $r->days_before,
                'MAJOR'    => 'Major H-' . (int) $r->days_before,
                'ALL'      => (int) $r->days_before === 0 ? 'Hari H' : 'SLA H-' . (int) $r->days_before,
                'OVERDUE'  => 'Overdue',
                'UNFILLED' => 'Belum Diisi',
                default    => $r->name,
            };

            return "{$label} ({$r->send_time})";
        })->unique()->values();

        return 'Jadwal WA aktif: ' . $parts->implode(' · ');
    }
}
