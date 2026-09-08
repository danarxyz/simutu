<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * `nip` bertipe character(10) — tipe berukuran TETAP di PostgreSQL: nilai yang
 * lebih pendek diisi spasi sampai penuh. NIP 8 digit tersimpan sebagai
 * "10000001  ", dan NIP 5 digit seperti 25435 akan membawa lima spasi.
 *
 * Spasi itu ikut terbawa ke PHP: masuk ke tabel, hasil ekspor, dan PDF, serta
 * membuat perbandingan ketat (===) gagal tanpa sebab yang terlihat. Selama
 * seluruh NIP kebetulan 10 digit hal ini tidak pernah muncul; begitu NIP pendek
 * dipakai, ia langsung menjadi masalah.
 *
 * SQLite (dipakai test suite) tidak punya tipe berukuran tetap dan tidak
 * mendukung ALTER COLUMN TYPE, jadi di sana tidak ada yang perlu diubah —
 * padding ini memang khas PostgreSQL.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (DB::connection()->getDriverName() !== 'pgsql') {
            return;
        }

        // Cast bpchar -> varchar di PostgreSQL membuang spasi di ujung, jadi
        // konversi tipe ini sekaligus membersihkan data lama.
        DB::statement('ALTER TABLE users ALTER COLUMN nip TYPE varchar(10)');

        // Jaring pengaman kalau ada nilai yang terlanjur menyimpan spasi sebagai
        // isi sungguhan, bukan sebagai padding.
        DB::statement('UPDATE users SET nip = TRIM(nip) WHERE nip <> TRIM(nip)');
    }

    public function down(): void
    {
        if (DB::connection()->getDriverName() !== 'pgsql') {
            return;
        }

        DB::statement('ALTER TABLE users ALTER COLUMN nip TYPE char(10)');
    }
};
