<?php

namespace Tests\Unit\Services;

use App\Enums\WaEventType;
use App\Services\Wa\WaTemplateSafety;
use PHPUnit\Framework\TestCase;

class WaTemplateSafetyTest extends TestCase
{
    public function test_default_template_has_no_safety_warnings(): void
    {
        $warnings = WaTemplateSafety::warnings(WaEventType::ManualReminder->exampleBody());

        $this->assertSame([], $warnings);
    }

    public function test_spammy_template_returns_warnings(): void
    {
        $warnings = WaTemplateSafety::warnings(
            "URGENT!!! klik sekarang https://a.test https://b.test\n📋 Promo"
        );

        $messages = array_column($warnings, 'message');

        $this->assertNotEmpty($warnings);
        $this->assertTrue(collect($messages)->contains(fn (string $message) => str_contains($message, 'SIMUTU RS Prima Medika')));
        $this->assertTrue(collect($messages)->contains(fn (string $message) => str_contains($message, 'maksimal satu tautan')));
        $this->assertTrue(collect($messages)->contains(fn (string $message) => str_contains($message, 'Emoji')));
    }
}
