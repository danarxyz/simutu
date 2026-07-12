<?php

namespace Tests\Unit\Enums;

use App\Enums\TargetType;
use PHPUnit\Framework\TestCase;

class TargetTypeWordingTest extends TestCase
{
    public function test_minimize_target_dibaca_sebagai_batas_maksimal(): void
    {
        $this->assertSame('maksimal 2%', TargetType::Minimize->targetPhrase(2.0));
        $this->assertSame('Makin kecil makin baik', TargetType::Minimize->directionLabel());
        $this->assertSame('≤ 2%', TargetType::Minimize->targetLabel(2.0));
    }

    public function test_maximize_target_dibaca_sebagai_batas_minimal(): void
    {
        $this->assertSame('minimal 85%', TargetType::Maximize->targetPhrase(85.0));
        $this->assertSame('Makin besar makin baik', TargetType::Maximize->directionLabel());
        $this->assertSame('≥ 85%', TargetType::Maximize->targetLabel(85.0));
    }

    public function test_trailing_zero_dibuang_sesuai_aturan_presisi(): void
    {
        $this->assertSame('maksimal 2%', TargetType::Minimize->targetPhrase(2.00));
        $this->assertSame('minimal 87.55%', TargetType::Maximize->targetPhrase(87.55));
        $this->assertSame('minimal 100%', TargetType::Maximize->targetPhrase(100.0));
    }

    /**
     * The exact confusion Diah hit: an IDO indicator at 2% against a "≤ 2%" target
     * is achieved, and the sentence has to say so in words, not glyphs.
     */
    public function test_minimize_tepat_di_batas_dijelaskan_sebagai_tercapai(): void
    {
        $this->assertTrue(TargetType::Minimize->isAchieved(2.0, 2.0));
        $this->assertSame(
            '2% masih di bawah batas maksimal 2%',
            TargetType::Minimize->explain(2.0, 2.0),
        );
    }

    public function test_minimize_di_atas_batas_dijelaskan_sebagai_melebihi(): void
    {
        $this->assertSame(
            '5% melebihi batas maksimal 2%',
            TargetType::Minimize->explain(5.0, 2.0),
        );
    }

    public function test_maximize_dijelaskan_relatif_terhadap_target(): void
    {
        $this->assertSame(
            '90% sudah memenuhi target minimal 85%',
            TargetType::Maximize->explain(90.0, 85.0),
        );
        $this->assertSame(
            '70% masih di bawah target minimal 85%',
            TargetType::Maximize->explain(70.0, 85.0),
        );
    }

    /**
     * Answers "harus berapa dong diisi biar 2%?" by showing the arithmetic.
     */
    public function test_kalimat_pecahan_menunjukkan_asal_angka_capaian(): void
    {
        $this->assertSame(
            '2 dari 100 = 2% masih di bawah batas maksimal 2%',
            TargetType::Minimize->explainWithFraction(2.0, 100.0, 2.0, 2.0),
        );
    }

    public function test_from_snapshot_jatuh_ke_maximize_saat_kosong_atau_tidak_dikenal(): void
    {
        $this->assertSame(TargetType::Minimize, TargetType::fromSnapshot(['target_type' => 'minimize']));
        $this->assertSame(TargetType::Maximize, TargetType::fromSnapshot([]));
        $this->assertSame(TargetType::Maximize, TargetType::fromSnapshot(['target_type' => 'ngawur']));
    }

    public function test_tidak_ada_em_dash_di_teks_ui(): void
    {
        foreach (TargetType::cases() as $case) {
            $this->assertStringNotContainsString('—', $case->getLabel());
            $this->assertStringNotContainsString('—', $case->directionLabel());
            $this->assertStringNotContainsString('—', $case->targetPhrase(2.0));
            $this->assertStringNotContainsString('—', $case->explain(2.0, 2.0));
        }
    }
}
