<?php

namespace Database\Seeders;

use App\Models\Setting;
use Illuminate\Database\Seeder;

class SettingsSeeder extends Seeder
{
    public function run(): void
    {
        Setting::firstOrCreate(
            ['key' => 'grace_period_days'],
            ['value' => '5', 'description' => 'Jumlah hari grace period setelah akhir bulan sebelum periode terkunci otomatis']
        );

        Setting::firstOrCreate(
            ['key' => 'admin_wa_number'],
            ['value' => '', 'description' => 'Nomor WhatsApp Admin untuk deep link wa.me (format: 628xxxxxxxxx)']
        );

        Setting::firstOrCreate(
            ['key' => 'laporan_form_prefix'],
            ['value' => '02', 'description' => 'Nomor urut form pada header PDF laporan (contoh: 02 → 02/IGD/2025)']
        );

        Setting::firstOrCreate(
            ['key' => 'system_banner_active'],
            ['value' => '0', 'description' => 'Aktifkan banner pengumuman di semua panel (1 = aktif, 0 = nonaktif)']
        );

        Setting::firstOrCreate(
            ['key' => 'system_banner_message'],
            ['value' => '', 'description' => 'Pesan yang ditampilkan di banner pengumuman sistem']
        );

        Setting::firstOrCreate(
            ['key' => 'system_banner_type'],
            ['value' => 'info', 'description' => 'Tipe banner: info, warning, atau danger']
        );

        Setting::firstOrCreate(
            ['key' => 'kaiwa_api_key'],
            ['value' => '', 'description' => 'API key KaiwaAI untuk pengiriman WhatsApp (diatur dari Pengaturan Sistem)']
        );

        Setting::firstOrCreate(
            ['key' => 'kaiwa_device_id'],
            ['value' => '', 'description' => 'ID perangkat WhatsApp di KaiwaAI (diatur dari Pengaturan Sistem)']
        );

        Setting::firstOrCreate(
            ['key' => 'wa_webhook_secret'],
            ['value' => '', 'description' => 'Secret URL webhook WhatsApp, dibuat otomatis saat koneksi disiapkan']
        );

        Setting::firstOrCreate(
            ['key' => 'push_reminder_enabled'],
            ['value' => '1', 'description' => 'Aktifkan pengingat input harian lewat notifikasi aplikasi']
        );

        Setting::firstOrCreate(
            ['key' => 'push_reminder_first_hour'],
            ['value' => '15', 'description' => 'Jam pengingat pertama input harian (0-23)']
        );

        Setting::firstOrCreate(
            ['key' => 'push_reminder_second_hour'],
            ['value' => '20', 'description' => 'Jam pengingat susulan input harian (0-23)']
        );

        Setting::firstOrCreate(
            ['key' => 'push_mirror_wa'],
            ['value' => '1', 'description' => 'Kirim juga notifikasi aplikasi setiap kali SIMUTU mengirim WhatsApp']
        );

        Setting::firstOrCreate(
            ['key' => 'training_mode_started_at'],
            ['value' => '', 'description' => 'Waktu mulai Mode Latihan. Terisi berarti mode sedang aktif; kosong berarti tidak aktif.']
        );

        Setting::firstOrCreate(
            ['key' => 'training_mode_started_by'],
            ['value' => '', 'description' => 'ID pengguna yang menyalakan Mode Latihan']
        );

        Setting::firstOrCreate(
            ['key' => 'training_mode_unit_ids'],
            ['value' => '', 'description' => 'ID unit peserta latihan, dipisah koma. Hanya data unit ini yang boleh dibersihkan.']
        );

        Setting::firstOrCreate(
            ['key' => 'training_mode_restore'],
            ['value' => '', 'description' => 'Nilai pengaturan sebelum Mode Latihan menimpanya, untuk dipulihkan saat mode dimatikan (JSON)']
        );

        Setting::firstOrCreate(
            ['key' => 'training_mode_backup_file'],
            ['value' => '', 'description' => 'Nama arsip backup yang dibuat otomatis sebelum sesi latihan terakhir']
        );
    }
}
