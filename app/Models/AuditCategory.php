<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class AuditCategory extends Model
{
    use SoftDeletes;
    protected $fillable = [
        'name',
        'description',
        'audit_types',
        'finding_topics',
        'is_active',
    ];

    protected $casts = [
        'audit_types'    => 'array',
        'finding_topics' => 'array',
        'is_active'      => 'boolean',
    ];

    // Relationships
    public function findings(): HasMany
    {
        return $this->hasMany(Finding::class, 'category_id');
    }

    public function masterAuditTypes(): HasMany
    {
        return $this->hasMany(AuditType::class, 'audit_category_id')
            ->orderBy('sort_order')
            ->orderBy('id');
    }

    public function masterFindingTopics(): HasMany
    {
        return $this->hasMany(FindingTopic::class, 'audit_category_id')
            ->orderBy('sort_order')
            ->orderBy('id');
    }

    public function syncMasterJson(): void
    {
        $this->audit_types = $this->masterAuditTypes()
            ->where('is_active', true)
            ->pluck('name')
            ->values()
            ->all();

        $this->finding_topics = $this->masterFindingTopics()
            ->where('is_active', true)
            ->pluck('name')
            ->values()
            ->all();

        $this->saveQuietly();
    }

    // Scopes
    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }
}
