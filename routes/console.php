<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

/**
 * 1. Otomatisasi Notifikasi Jadwal Audit (H-7, H-3, H-1, Hari H)
 * - Berjalan setiap menit mengecek antrean jadwal pengiriman
 * - Mengirim pesan WhatsApp ke penerima dan mengupdate status Menunggu -> Terkirim / Gagal
 */
Schedule::command('audit:dispatch-scheduled-notifications')
    ->everyMinute()
    ->withoutOverlapping()
    ->appendOutputTo(storage_path('logs/audit-scheduled-notifications.log'));

/**
 * 2. Otomatisasi Reminder Action Plan (mengikuti jam & aturan di menu Jadwal Notifikasi)
 * - Mengecek setiap menit aturan aktif (Minor H-1, Medium H-3, Major H-5, Overdue, dll)
 * - Mengirim maksimal 1 kali per hari sesuai jam kirim yang diatur pada NotificationRules
 */
Schedule::command('audit:send-reminders')
    ->everyMinute()
    ->timezone('Asia/Jakarta')
    ->withoutOverlapping()
    ->appendOutputTo(storage_path('logs/audit-reminders.log'));
