<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * NIP pendek tidak boleh membawa spasi.
 *
 * Kolomnya dulu bertipe character(10) — berukuran TETAP di PostgreSQL, sehingga
 * nilai yang lebih pendek diisi spasi sampai penuh. NIP 8 digit tersimpan
 * sebagai "10000001  ", dan NIP 5 digit seperti 25435 membawa lima spasi.
 * Spasi itu ikut terbawa ke PHP: masuk ke tabel, hasil ekspor, dan PDF, serta
 * membuat perbandingan ketat gagal tanpa sebab yang terlihat.
 */
class NipStorageTest extends TestCase
{
    use RefreshDatabase;

    /** @return array<string, array{string}> */
    public static function nipProvider(): array
    {
        return [
            'lima digit' => ['25435'],
            'delapan digit' => ['10000001'],
            'sepuluh digit' => ['1234567890'],
        ];
    }

    #[DataProvider('nipProvider')]
    public function test_nip_round_trips_unchanged(string $nip): void
    {
        $user = User::factory()->create(['nip' => $nip]);

        $stored = $user->fresh()->nip;

        $this->assertSame($nip, $stored, "NIP '{$nip}' berubah saat disimpan menjadi '{$stored}'.");
    }

    /**
     * Penjaga yang sebenarnya.
     *
     * Test suite berjalan di SQLite, yang tidak punya tipe berukuran tetap —
     * padding ini khas PostgreSQL, jadi test di atas akan lolos di SQLite
     * bahkan kalau kolomnya kembali bertipe char(). Karena itu tipe kolom di
     * PostgreSQL diperiksa langsung.
     */
    public function test_nip_column_is_not_a_fixed_width_type_in_postgres(): void
    {
        // phpunit.xml menimpa DB_DATABASE=:memory: untuk SQLite, dan config
        // pgsql ikut membacanya karena berbagi kunci env yang sama.
        config(['database.connections.pgsql.database' => env('POSTGRES_DB', 'simutu')]);
        DB::purge('pgsql');

        try {
            DB::connection('pgsql')->getPdo();
        } catch (\Throwable $e) {
            $this->markTestSkipped('PostgreSQL tidak dapat dijangkau ('.$e->getMessage().').');
        }

        $column = DB::connection('pgsql')->selectOne(
            'select data_type from information_schema.columns where table_name = ? and column_name = ?',
            ['users', 'nip'],
        );

        if ($column === null) {
            $this->markTestSkipped('Tabel users belum ada di database pgsql.');
        }

        $this->assertNotSame(
            'character',
            $column->data_type,
            'Kolom users.nip kembali bertipe character(n). Tipe itu berukuran tetap, '
            .'sehingga NIP yang lebih pendek dari lebar kolom akan diisi spasi.'
        );
    }
}
