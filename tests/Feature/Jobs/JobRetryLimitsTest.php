<?php

namespace Tests\Feature\Jobs;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Queue\Attributes\Tries;
use ReflectionClass;
use Symfony\Component\Finder\Finder;
use Tests\TestCase;

/**
 * Cegah kelas bug 2026-07-07: ExpireRevisionRequestsJob gagal karena drift
 * enum/CHECK constraint, dan karena tidak ada batas retry, Horizon me-retry
 * tanpa henti (~10-40ms/attempt) sampai disk penuh 100% dan Horizon mati
 * ~13 jam. Test ini memastikan SETIAP job queueable punya batas retry
 * eksplisit, supaya job baru yang lupa dikasih batas tidak lolos ke production.
 */
class JobRetryLimitsTest extends TestCase
{
    /** @return array<int, class-string> */
    private function queueableJobClasses(): array
    {
        $files = Finder::create()
            ->in(app_path('Jobs'))
            ->depth(0)
            ->name('*.php')
            ->files();

        $classes = [];

        foreach ($files as $file) {
            $class = 'App\\Jobs\\'.$file->getBasename('.php');

            if (class_exists($class) && is_a($class, ShouldQueue::class, true)) {
                $classes[] = $class;
            }
        }

        return $classes;
    }

    private function hasBoundedTries(ReflectionClass $reflection): bool
    {
        if ($reflection->getAttributes(Tries::class) !== []) {
            return true;
        }

        if (! $reflection->hasProperty('tries')) {
            return false;
        }

        $property = $reflection->getProperty('tries');
        $defaults = $reflection->getDefaultProperties();

        return $property->isPublic() && isset($defaults['tries']) && is_int($defaults['tries']) && $defaults['tries'] > 0;
    }

    public function test_every_queueable_job_declares_a_bounded_retry_limit(): void
    {
        $classes = $this->queueableJobClasses();

        $this->assertNotEmpty($classes, 'Tidak ada job ShouldQueue ditemukan di app/Jobs — cek path pencarian.');

        $missing = [];

        foreach ($classes as $class) {
            $reflection = new ReflectionClass($class);

            if (! $this->hasBoundedTries($reflection)) {
                $missing[] = $class;
            }
        }

        $this->assertEmpty(
            $missing,
            "Job berikut tidak punya batas retry eksplisit (#[Tries(n)] atau public int \$tries):\n".
            implode("\n", $missing).
            "\n\nTanpa batas ini, job yang gagal akan di-retry Horizon tanpa henti sampai disk penuh ".
            '(lihat insiden ExpireRevisionRequestsJob, 2026-07-07). Tambahkan #[Tries(n)] ke class-nya.'
        );
    }
}
