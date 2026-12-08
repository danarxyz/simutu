<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;

/**
 * Satu-satunya jalan memberi atau mencabut penanda superadmin.
 *
 * Sengaja tidak ada di form Daftar Pengguna: kalau bisa diberikan dari panel,
 * admin mana pun bisa menaikkan dirinya sendiri lalu mengambil alih admin lain,
 * dan pembatasan di UserPolicy jadi tidak berarti. Akses ke server adalah
 * batasnya.
 */
class SetSuperadmin extends Command
{
    protected $signature = 'user:superadmin
                            {username : Username akun admin}
                            {--revoke : Cabut penanda superadmin}';

    protected $description = 'Beri atau cabut wewenang superadmin (mengelola akun admin lain)';

    public function handle(): int
    {
        $user = User::where('username', $this->argument('username'))->first();

        if ($user === null) {
            $this->error('Pengguna dengan username itu tidak ditemukan.');

            return self::FAILURE;
        }

        $grant = ! $this->option('revoke');

        if ($grant && ! $user->hasRole('admin')) {
            $this->error("{$user->username} bukan admin. Jadikan admin dulu lewat panel, lalu jalankan lagi.");

            return self::FAILURE;
        }

        if ((bool) $user->is_superadmin === $grant) {
            $this->info($grant
                ? "{$user->username} sudah superadmin."
                : "{$user->username} memang bukan superadmin.");

            return self::SUCCESS;
        }

        // forceFill karena kolom ini sengaja tidak fillable. Simpan lewat model
        // supaya perubahannya tercatat di audit log.
        $user->forceFill(['is_superadmin' => $grant])->save();

        $this->info($grant
            ? "{$user->username} sekarang superadmin: bisa mengelola akun admin lain."
            : "Wewenang superadmin {$user->username} dicabut.");

        return self::SUCCESS;
    }
}
