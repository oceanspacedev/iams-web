<?php

namespace App\Notifications;

use App\Models\BapRevisionNote;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Str;

class BapRevisionNoteNotification extends Notification
{
    public function __construct(
        private readonly BapRevisionNote $revisionNote,
    ) {}

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toArray(object $notifiable): array
    {
        $rev = $this->revisionNote;
        $rev->loadMissing(['bapNumber', 'creator']);

        $bap = $rev->bapNumber;
        $bapNum = (string) ($bap?->formatted_bap_number ?: 'BAP');
        $unit = $bap ? $bap->resolvedLocationLabel() : '';
        $sender = $rev->creator?->name ?: 'Admin';
        $snippet = Str::limit(trim((string) $rev->note), 120);

        return [
            'kind'             => 'bap_revision_note',
            'bap_number_id'    => $bap?->id,
            'revision_note_id' => $rev->id,
            'title'            => "Catatan Perbaikan BAP ({$bapNum})",
            'message'          => "{$sender}" . ($unit && $unit !== '-' ? " · {$unit}" : '') . ": {$snippet}",
            'url'              => route('bap.index', ['search' => $bapNum], false),
        ];
    }
}
