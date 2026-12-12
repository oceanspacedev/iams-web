<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BapNumberNbhItem extends Model
{
    protected $fillable = [
        'bap_number_id',
        'sort_order',
        'nik',
        'employee_name',
        'position',
        'percentage',
        'amount',
        'salary_burden_entity',
        'hrd_pic',
        'notes',
    ];

    protected $casts = [
        'sort_order' => 'integer',
        'percentage' => 'decimal:2',
        'amount'     => 'decimal:2',
    ];

    public function bapNumber(): BelongsTo
    {
        return $this->belongsTo(BapNumber::class, 'bap_number_id');
    }
}
