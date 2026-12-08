<?php

namespace Tests\Unit;

use App\Filament\Unit\Widgets\DashboardHeroWidget;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

class DashboardHeroWidgetStateTest extends TestCase
{
    public function test_periode_yang_belum_dibuat_tidak_ditampilkan_sebagai_terkunci(): void
    {
        $widget = new DashboardHeroWidget;
        $widget->todayTotal = 1;
        $widget->periodExists = false;
        $widget->periodOpen = false;

        $this->assertSame('period_missing', $this->heroState($widget));
    }

    public function test_periode_yang_sudah_ada_dan_ditutup_tetap_ditampilkan_sebagai_terkunci(): void
    {
        $widget = new DashboardHeroWidget;
        $widget->todayTotal = 1;
        $widget->periodExists = true;
        $widget->periodOpen = false;

        $this->assertSame('locked', $this->heroState($widget));
    }

    private function heroState(DashboardHeroWidget $widget): string
    {
        $method = new ReflectionMethod($widget, 'getHeroState');

        return $method->invoke($widget);
    }
}
