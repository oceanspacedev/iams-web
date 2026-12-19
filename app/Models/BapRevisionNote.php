<?php

namespace App\Models;

use App\Support\PublicAssetHelper;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BapRevisionNote extends Model
{
    protected $fillable = [
        'bap_number_id',
        'coordinator_id',
        'created_by',
        'note',
        'attachment_path',
        'attachment_name',
        'wa_sent',
        'resolved_at',
    ];

    protected $casts = [
        'wa_sent'     => 'boolean',
        'resolved_at' => 'datetime',
    ];

    public function bapNumber(): BelongsTo
    {
        return $this->belongsTo(BapNumber::class, 'bap_number_id');
    }

    public function coordinator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'coordinator_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function attachmentUrl(): ?string
    {
        return PublicAssetHelper::url($this->attachment_path);
    }

    public function isImageAttachment(): bool
    {
        if (!filled($this->attachment_path)) {
            return false;
        }
        $ext = strtolower(pathinfo((string) ($this->attachment_name ?: $this->attachment_path), PATHINFO_EXTENSION));

        return in_array($ext, ['jpg', 'jpeg', 'png', 'webp', 'gif'], true);
    }
}
