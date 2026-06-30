<?php

namespace Tests\Unit\Enums;

use App\Enums\WaEventType;
use PHPUnit\Framework\TestCase;

class WaEventTypeTest extends TestCase
{
    public function test_mode_returns_correct_mode_for_each_case(): void
    {
        $this->assertEquals('scheduled', WaEventType::GracePeriodReminder->mode());
        $this->assertEquals('manual', WaEventType::ManualReminder->mode());
        $this->assertEquals('automatic', WaEventType::SubmissionLocked->mode());
        $this->assertEquals('automatic', WaEventType::SubmissionOpened->mode());
        $this->assertEquals('automatic', WaEventType::PeriodReopened->mode());
        $this->assertEquals('automatic', WaEventType::AdminDataEdited->mode());
        $this->assertEquals('automatic', WaEventType::RevisionRequestSubmitted->mode());
        $this->assertEquals('automatic', WaEventType::ValidationRequested->mode());
        $this->assertEquals('automatic', WaEventType::ValidationApproved->mode());
        $this->assertEquals('automatic', WaEventType::ValidationRejected->mode());
        $this->assertEquals('automatic', WaEventType::PdsaGenerated->mode());
        $this->assertEquals('automatic', WaEventType::PdsaSubmitted->mode());
        $this->assertEquals('automatic', WaEventType::PdsaApproved->mode());
        $this->assertEquals('automatic', WaEventType::PdsaReturned->mode());
        $this->assertEquals('automatic', WaEventType::AtlGenerated->mode());
        $this->assertEquals('automatic', WaEventType::AtlSubmitted->mode());
        $this->assertEquals('automatic', WaEventType::AtlApproved->mode());
        $this->assertEquals('automatic', WaEventType::AtlReturned->mode());
    }
}
