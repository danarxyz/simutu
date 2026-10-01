<?php

namespace Tests\Feature\Integrity;

use App\Enums\RevisionStatus;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Cegah kelas bug root-cause insiden 2026-07-07: enum PHP RevisionStatus
 * menambah case Expired tanpa migration yang menyinkronkan CHECK constraint
 * revision_requests_status_check di database. Akibatnya setiap kali job
 * mencoba set status ke 'expired', query gagal, dan karena job itu tanpa
 * batas retry, Horizon retry tanpa henti sampai disk penuh.
 *
 * Test ini query CHECK constraint langsung dari PostgreSQL (bukan SQLite
 * default test suite) dan bandingkan nilai yang diizinkan dengan
 * Enum::cases(). Kalau ada enum baru yang di-backing CHECK constraint,
 * daftarkan di enumBackedConstraints() supaya ikut diaudit otomatis.
 */
class EnumConstraintSyncTest extends TestCase
{
    /** @return array<string, array{table: string, column: string, enum: class-string}> */
    private function enumBackedConstraints(): array
    {
        return [
            'revision_requests_status_check' => [
                'table' => 'revision_requests',
                'column' => 'status',
                'enum' => RevisionStatus::class,
            ],
        ];
    }

    public function test_enum_cases_match_database_check_constraint(): void
    {
        // phpunit.xml override DB_DATABASE=:memory: (untuk koneksi sqlite default test suite)
        // ikut kebaca oleh config pgsql karena share env key yang sama. Timpa balik ke nama
        // database pgsql asli supaya koneksi eksplisit ini benar.
        //
        // Sengaja TIDAK memakai env('DB_DATABASE'): kunci itulah yang ditimpa
        // phpunit.xml, jadi hasilnya akan ':memory:'. POSTGRES_DB sudah tidak ada
        // di berkas .env mana pun (SIMUTU memakai Postgres milik shared-infrastructure,
        // bukan container sendiri), sehingga fallback 'simutu' yang dipakai —
        // sama dengan DB_DATABASE di seluruh berkas .env.
        config(['database.connections.pgsql.database' => env('POSTGRES_DB', 'simutu')]);
        DB::purge('pgsql');

        try {
            $connection = DB::connection('pgsql');
            $connection->getPdo();
        } catch (\Throwable $e) {
            // Di CI (job postgres-integrity) Postgres WAJIB ada: skip diam-diam di
            // sana berarti audit ini tidak pernah jalan sama sekali.
            if (filter_var(env('REQUIRE_PGSQL_TESTS', false), FILTER_VALIDATE_BOOL)) {
                $this->fail('REQUIRE_PGSQL_TESTS=1 tetapi PostgreSQL tidak dapat dijangkau: '.$e->getMessage());
            }

            $this->markTestSkipped(
                'PostgreSQL tidak dapat dijangkau untuk audit CHECK constraint ('.$e->getMessage().'). '.
                'Test ini butuh koneksi pgsql langsung karena SQLite (default test suite) tidak support ALTER TABLE ADD/DROP CONSTRAINT.'
            );
        }

        foreach ($this->enumBackedConstraints() as $constraintName => $meta) {
            $row = $connection->selectOne(
                'SELECT pg_get_constraintdef(oid) AS def FROM pg_constraint WHERE conname = ?',
                [$constraintName]
            );

            $this->assertNotNull(
                $row,
                "Constraint {$constraintName} tidak ditemukan di database {$meta['table']}.{$meta['column']}."
            );

            preg_match_all("/'([^']+)'::character varying/", $row->def, $matches);
            $allowedInDb = $matches[1];

            $enumValues = array_map(fn ($case) => $case->value, $meta['enum']::cases());

            sort($allowedInDb);
            sort($enumValues);

            $this->assertSame(
                $enumValues,
                $allowedInDb,
                "{$meta['enum']} punya case yang tidak sinkron dengan CHECK constraint {$constraintName} ".
                "pada {$meta['table']}.{$meta['column']}.\n".
                'Enum: ['.implode(', ', $enumValues)."]\n".
                'DB constraint mengizinkan: ['.implode(', ', $allowedInDb)."]\n".
                'Tambahkan migration untuk sinkronkan (lihat pola: '.
                'database/migrations/2026_07_08_094927_add_expired_to_revision_requests_status_check.php).'
            );
        }
    }
}
