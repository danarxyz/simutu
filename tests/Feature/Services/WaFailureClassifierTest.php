<?php

namespace Tests\Feature\Services;

use App\Services\Wa\WaFailureClassifier;
use Tests\TestCase;

class WaFailureClassifierTest extends TestCase
{
    public function test_permanent_errors_are_not_retryable(): void
    {
        $this->assertFalse(WaFailureClassifier::isRetryable('invalid'));
        $this->assertFalse(WaFailureClassifier::isRetryable('target invalid'));
        $this->assertFalse(WaFailureClassifier::isRetryable('no_phone_number'));
        $this->assertFalse(WaFailureClassifier::isRetryable('no_pic'));
        $this->assertFalse(WaFailureClassifier::isRetryable('not_registered_wa'));
        $this->assertFalse(WaFailureClassifier::isRetryable('token invalid'));
    }

    public function test_transient_errors_are_retryable(): void
    {
        $this->assertTrue(WaFailureClassifier::isRetryable('connection_error: timeout'));
        $this->assertTrue(WaFailureClassifier::isRetryable('request invalid on disconnected device'));
        $this->assertTrue(WaFailureClassifier::isRetryable('rate_limit_exceed'));
        $this->assertTrue(WaFailureClassifier::isRetryable('daily_quota_exceeded'));
        $this->assertTrue(WaFailureClassifier::isRetryable('timeout'));
    }

    public function test_null_and_unknown_are_not_retryable(): void
    {
        $this->assertFalse(WaFailureClassifier::isRetryable(null));
        $this->assertFalse(WaFailureClassifier::isRetryable('some_unknown_reason'));
    }

    public function test_device_errors_should_trip_breaker(): void
    {
        $this->assertTrue(WaFailureClassifier::shouldTripBreaker('connection_error: refused'));
        $this->assertTrue(WaFailureClassifier::shouldTripBreaker('request invalid on disconnected device'));
        $this->assertFalse(WaFailureClassifier::shouldTripBreaker('invalid'));
        $this->assertFalse(WaFailureClassifier::shouldTripBreaker('no_phone_number'));
    }
}
