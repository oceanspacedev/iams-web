<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FindingTopic extends Model
{
    protected $fillable = [
        'audit_category_id',
        'name',
        'is_active',
        'sort_order',
    ];

    protected $casts = [
        'is_active'  => 'boolean',
        'sort_order' => 'integer',
    ];

    public function category(): BelongsTo
    {
        return $this->belongsTo(AuditCategory::class, 'audit_category_id')->withTrashed();
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }
}
