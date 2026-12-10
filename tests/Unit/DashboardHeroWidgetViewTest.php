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

    public function test_kartu_utama_menampilkan_jumlah_terisi_dan_satu_tombol_aksi(): void
    {
        $this->assertStringContainsString('indikator terisi hari ini', $this->view);
        $this->assertStringContainsString('$showTodayCount', $this->view);
        $this->assertStringContainsString("'btn'    => 'bg-primary-600 hover:bg-primary-700'", $this->view);
        $this->assertStringNotContainsString('bg-amber-500 hover:bg-amber-600', $this->view);
        $this->assertStringNotContainsString('bg-red-600 hover:bg-red-700', $this->view);
        $this->assertStringContainsString('min-h-12 w-full', $this->view);
    }

    public function test_kartu_utama_tidak_lagi_diwarnai_seluruhnya_oleh_status(): void
    {
        $this->assertStringNotContainsString("{{ \$heroConfig['wrap'] }}", $this->view);
        $this->assertSame(2, substr_count($this->view, 'role="status" aria-live="polite"'));
    }

    public function test_daftar_perlu_diisi_dan_tren_punya_label_aksesibel(): void
    {
        $this->assertSame(2, substr_count($this->view, 'aria-labelledby="perlu-diisi-judul"'));
        $this->assertStringContainsString('min-h-14 items-center', $this->view);
        $this->assertStringContainsString('role="img" aria-label="Indikator tercapai: {{ $trendLabel }}"', $this->view);
    }
}
