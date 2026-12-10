<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * Chart.js dimuat belakangan lewat window.simutuLoadChart() (resources/js/chart.js),
 * jadi window.Chart belum ada saat halaman dibuka. View yang memakai Chart tanpa
 * menunggu loader itu menggambar kanvas kosong tanpa galat apa pun; Laporan Unit di
 * panel unit pernah begitu setelah pemuatan grafik ditunda.
 */
class ChartLoaderUsageTest extends TestCase
{
    public function test_every_view_using_chart_js_waits_for_the_lazy_loader(): void
    {
        $views = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(dirname(__DIR__, 2).'/resources/views'));
        $offenders = [];

        foreach ($views as $file) {
            if (! str_ends_with($file->getFilename(), '.blade.php')) {
                continue;
            }

            $source = file_get_contents($file->getPathname());
            $uses = preg_match_all('/new Chart\(|Chart\.getChart\(/', $source);

            if ($uses > 0 && substr_count($source, 'simutuLoadChart()') === 0) {
                $offenders[] = str_replace('\\', '/', substr($file->getPathname(), strlen(dirname(__DIR__, 2)) + 1));
            }
        }

        $this->assertSame([], $offenders, 'View ini memakai Chart.js tanpa await window.simutuLoadChart().');
    }
}
