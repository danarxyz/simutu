<?php

namespace Tests\Unit\Enums;

use App\Enums\SatuanPengukur;
use App\Enums\TargetType;
use PHPUnit\Framework\TestCase;

/**
 * Capaian persen tidak pernah di atas 100%, jadi target maksimal 100% berarti
 * "sama dengan 100%", bukan "≥ 100%". Batasnya dibaca dari nilai target, jadi
 * target lain tetap memakai simbol biasa.
 */
class TargetLabelTest extends TestCase
{
    public function test_maximize_target_at_100_percent_reads_as_equal(): void
    {
        $this->assertSame('= 100%', SatuanPengukur::Persentase->targetLabel(100.0, TargetType::Maximize));
    }

    public function test_maximize_target_below_100_percent_keeps_greater_or_equal(): void
    {
        $this->assertSame('≥ 95%', SatuanPengukur::Persentase->targetLabel(95.0, TargetType::Maximize));
        $this->assertSame('≥ 99.5%', SatuanPengukur::Persentase->targetLabel(99.5, TargetType::Maximize));
    }

    public function test_minimize_target_is_unchanged(): void
    {
        $this->assertSame('≤ 100%', SatuanPengukur::Persentase->targetLabel(100.0, TargetType::Minimize));
        $this->assertSame('≤ 5%', SatuanPengukur::Persentase->targetLabel(5.0, TargetType::Minimize));
    }

    public function test_units_without_a_ceiling_keep_greater_or_equal(): void
    {
        $this->assertSame('≥ 100 kejadian', SatuanPengukur::JumlahKejadian->targetLabel(100.0, TargetType::Maximize));
        $this->assertSame('≥ 100', SatuanPengukur::Rasio->targetLabel(100.0, TargetType::Maximize));
    }

    public function test_permil_ceiling_is_1000(): void
    {
        $this->assertSame('= 1000‰', SatuanPengukur::Permil->targetLabel(1000.0, TargetType::Maximize));
        $this->assertSame('≥ 100‰', SatuanPengukur::Permil->targetLabel(100.0, TargetType::Maximize));
    }
}
