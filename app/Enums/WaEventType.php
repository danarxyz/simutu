<?php

namespace App\Enums;

enum WaEventType: string
{
    case GracePeriodReminder = 'grace_period_reminder';
    case SubmissionLocked    = 'submission_locked';
    case SubmissionOpened    = 'submission_opened';
    case ManualReminder      = 'manual_reminder';

    public function label(): string
    {
        return match($this) {
            self::GracePeriodReminder => 'Reminder Grace Period',
            self::SubmissionLocked    => 'Periode Dikunci',
            self::SubmissionOpened    => 'Periode Dibuka',
            self::ManualReminder      => 'Reminder Manual',
        };
    }

    public function availableVars(): array
    {
        return match($this) {
            self::GracePeriodReminder => ['unit_name', 'pic_name', 'deadline', 'month_year', 'incomplete_count'],
            self::SubmissionLocked    => ['unit_name', 'pic_name', 'month_year'],
            self::SubmissionOpened    => ['unit_name', 'pic_name', 'month_year'],
            self::ManualReminder      => ['unit_name', 'pic_name', 'deadline', 'month_year', 'incomplete_count'],
        };
    }
}
