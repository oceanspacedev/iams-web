<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class StoreType extends Model
{
    protected $fillable = [
        'code',
        'name',
        'is_active',
        'sort_order',
    ];

    protected $casts = [
        'is_active'  => 'boolean',
        'sort_order' => 'integer',
    ];

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    /**
     * @return array<int, array{value: string, label: string}>
     */
    public static function activeOptions(): array
    {
        return static::active()
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get(['code', 'name'])
            ->map(fn ($t) => [
                'value' => $t->code,
                'label' => $t->name,
            ])
            ->all();
    }

    /**
     * @return array<int, array{value: string, label: string}>
     */
    public static function allOptions(): array
    {
        return static::orderBy('sort_order')
            ->orderBy('name')
            ->get(['code', 'name'])
            ->map(fn ($t) => [
                'value' => $t->code,
                'label' => $t->name,
            ])
            ->all();
    }

    /**
     * @return array<int, string>
     */
    public static function validCodes(): array
    {
        $codes = static::pluck('code')->all();
        if (!in_array('hub', $codes, true)) {
            $codes[] = 'hub';
        }
        return $codes;
    }

    /**
     * @return array<string, string>
     */
    public static function labelMap(): array
    {
        return static::pluck('name', 'code')->all();
    }
}
