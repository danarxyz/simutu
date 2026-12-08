<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

class DashboardHeroWidgetViewTest extends TestCase
{
    private string $view;

    protected function setUp(): void
    {
        parent::setUp();

        $path = dirname(__DIR__, 2).'/resources/views/filament/unit/widgets/dashboard-hero-widget.blade.php';
        $this->view = file_get_contents($path);
    }

    public function test_overflow_triase_dikelompokkan_berdasarkan_tujuannya(): void
    {
        $this->assertStringContainsString('$triageOverflowGroups', $this->view);
        $this->assertStringNotContainsString('$triageOverflowUrl', $this->view);
    }

    public function test_tanpa_mapping_tidak_ditampilkan_sebagai_nol_persen(): void
    {
        $this->assertStringContainsString("\$state === 'no_mapping' ? '-' : \$kelengkapanPersen.'%'", $this->view);
    }

    public function test_kalender_memiliki_label_status_dan_live_region_yang_granular(): void
    {
        $this->assertStringContainsString('role="img" aria-label="{{ $calendarLabel }}"', $this->view);
        $this->assertStringNotContainsString('<section class="space-y-3" aria-live=', $this->view);
        $this->assertStringContainsString('role="status" aria-live="polite"', $this->view);
    }

    public function test_aksi_cepat_memenuhi_target_sentuh_minimal(): void
    {
        $this->assertStringContainsString('flex min-h-11 flex-col items-center', $this->view);
    }
}
