<?php

namespace Database\Seeders;

use App\Models\SignatureRole;
use App\Models\User;
use Illuminate\Database\Seeder;

/**
 * Slot tanda tangan statis untuk export PDF laporan.
 * Dipakai ExportLaporanPdfJob via SignatureRole::forExportType().
 * Slot "disusun_oleh" bersifat dinamis (pengekspor) — tidak di-seed di sini.
 */
class SignatureRoleSeeder extends Seeder
{
    public function run(): void
    {
        $admin     = User::where('username', 'admin')->first();
        $manajemen = User::where('username', 'manajemen')->first();

        if (! $admin || ! $manajemen) {
            return;
        }

        SignatureRole::updateOrCreate(
            ['slot' => 'verifikasi', 'applies_to' => 'all'],
            [
                'user_id'       => $admin->id,
                'label_jabatan' => 'Ketua Komite Mutu (PMKP)',
                'sort_order'    => 1,
                'active_since'  => now()->subYear(),
            ]
        );

        SignatureRole::updateOrCreate(
            ['slot' => 'mengetahui', 'applies_to' => 'all'],
            [
                'user_id'       => $manajemen->id,
                'label_jabatan' => 'Direktur RS Prima Medika',
                'sort_order'    => 2,
                'active_since'  => now()->subYear(),
            ]
        );
    }
}
