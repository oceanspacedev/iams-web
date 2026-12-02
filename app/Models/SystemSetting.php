<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SystemSetting extends Model
{
    protected $table = 'system_settings';

    protected $fillable = [
        'key',
        'value',
        'description',
    ];

    /**
     * Get a setting value by key with optional default fallback.
     */
    public static function get(string $key, mixed $default = null): mixed
    {
        $setting = static::where('key', $key)->first();
        if (!$setting) {
            return $default;
        }

        $val = $setting->value;
        if ($val === 'true') return true;
        if ($val === 'false') return false;
        if (is_numeric($val)) return $val + 0;

        return $val;
    }

    /**
     * Set or update a setting by key.
     */
    public static function set(string $key, mixed $value, ?string $description = null): static
    {
        if (is_bool($value)) {
            $formattedValue = $value ? 'true' : 'false';
        } else {
            $formattedValue = (string) $value;
        }

        $data = ['value' => $formattedValue];
        if ($description !== null) {
            $data['description'] = $description;
        }

        return static::updateOrCreate(['key' => $key], $data);
    }

    /**
     * Check if demo accounts display is enabled.
     */
    public static function isDemoAccountsEnabled(): bool
    {
        return (bool) static::get('show_demo_accounts', true);
    }

    /**
     * Catalog of sidebar menus that administrators can hide/show.
     * Dashboard and Pengaturan Sistem are intentionally excluded so admins cannot lock themselves out.
     *
     * @return array<int, array{key: string, label: string, group: string, description: string}>
     */
    public static function configurableMenus(): array
    {
        return [
            ['key' => 'audits', 'label' => 'Audits / My Audits', 'group' => 'Audit Management', 'description' => 'Daftar jadwal dan surat tugas audit'],
            ['key' => 'findings', 'label' => 'Findings', 'group' => 'Audit Management', 'description' => 'Review dan standardisasi temuan audit'],
            ['key' => 'finding_quality', 'label' => 'Finding Quality', 'group' => 'Audit Management', 'description' => 'Laporan kualitas dan penilaian temuan'],
            ['key' => 'action_plans', 'label' => 'Action Plans', 'group' => 'Audit Management', 'description' => 'Monitoring komitmen tindak lanjut toko'],
            ['key' => 'lhp', 'label' => 'LHP', 'group' => 'Audit Management', 'description' => 'Generator Laporan Hasil Pemeriksaan'],
            ['key' => 'bap', 'label' => 'BAP', 'group' => 'Audit Management', 'description' => 'Pembuatan surat resmi Berita Acara Pemeriksaan'],
            ['key' => 'audit_checklists', 'label' => 'Form Ceklis Audit', 'group' => 'Audit Management', 'description' => 'Pengisian, arsip, dan ekspor Form Ceklis Audit'],
            ['key' => 'reports', 'label' => 'Reports', 'group' => 'Audit Management', 'description' => 'Rekap laporan dan ekspor data audit'],
            ['key' => 'stores', 'label' => 'Master Data Toko, Gudang, HO', 'group' => 'Master Data', 'description' => 'Master lokasi toko, gudang, dan HO'],
            ['key' => 'bap_numbers', 'label' => 'Nomor BAP Audit', 'group' => 'Master Data', 'description' => 'Register penomoran dan format penulisan BAP'],
            ['key' => 'store_masters', 'label' => 'Badan Usaha & Tipe', 'group' => 'Master Data', 'description' => 'Master badan usaha, kop surat, dan tipe unit'],
            ['key' => 'audit_categories', 'label' => 'Audit Categories', 'group' => 'Master Data', 'description' => 'Master divisi dan kategori audit'],
            ['key' => 'audit_masters', 'label' => 'Jenis & Item Temuan', 'group' => 'Master Data', 'description' => 'Master jenis audit dan kelompok temuan'],
            ['key' => 'checklist_masters', 'label' => 'Form Ceklis', 'group' => 'Master Data', 'description' => 'Pengelolaan template, bagian, dan daftar item ceklis audit'],
            ['key' => 'sops', 'label' => 'SOP / SE', 'group' => 'Master Data', 'description' => 'Master dokumen SOP dan Surat Edaran'],
            ['key' => 'notification_rules', 'label' => 'Jadwal Notifikasi', 'group' => 'Master Data', 'description' => 'Pengaturan pengingat otomatis WhatsApp'],
        ];
    }

    /**
     * Get list of hidden sidebar menu keys.
     *
     * @return array<int, string>
     */
    public static function hiddenMenus(): array
    {
        $raw = static::get('hidden_menus', '[]');
        if (is_array($raw)) {
            return array_values($raw);
        }

        $decoded = json_decode((string) $raw, true);
        if (!is_array($decoded)) {
            return [];
        }

        $validKeys = array_column(static::configurableMenus(), 'key');

        return array_values(array_intersect($decoded, $validKeys));
    }

    /**
     * Save hidden sidebar menu keys.
     *
     * @param  array<int, string>  $keys
     */
    public static function setHiddenMenus(array $keys): void
    {
        $validKeys = array_column(static::configurableMenus(), 'key');
        $clean = array_values(array_unique(array_intersect($keys, $validKeys)));

        static::set(
            'hidden_menus',
            json_encode($clean),
            'Daftar menu sidebar yang disembunyikan oleh Administrator'
        );
    }
}
