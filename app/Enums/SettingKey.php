<?php

namespace App\Enums;

enum SettingKey: string
{
    case GracePeriodDays = 'grace_period_days';
    case TriageOverdueExpiryMonths = 'triage_overdue_expiry_months';
    case SystemBannerActive = 'system_banner_active';
    case SystemBannerMessage = 'system_banner_message';
    case SystemBannerType = 'system_banner_type';
    case LaporanFormPrefix = 'laporan_form_prefix';
    case AdminWaNumber = 'admin_wa_number';
    case FiguraMutuBg = 'figura_mutu_bg';
    case FiguraMutuContentX = 'figura_mutu_content_x_mm';
    case FiguraMutuContentY = 'figura_mutu_content_y_mm';
    case FiguraMutuContentWidth = 'figura_mutu_content_width_mm';
    case FiguraMutuContentHeight = 'figura_mutu_content_height_mm';
    case FiguraMutuContentScale = 'figura_mutu_content_scale';
    case WaMonthlyCap = 'wa_monthly_cap';
    case WaDailyCap = 'wa_daily_cap';
    case WaDailyUserCap = 'wa_daily_user_cap';
    case WaQuotaWarningThreshold = 'wa_quota_warning_threshold';
    case WaStaggerSeconds = 'wa_stagger_seconds';
    case WaCooldownHours = 'wa_cooldown_hours';
    case WaCancelWindowSeconds = 'wa_cancel_window_seconds';
    case KaiwaApiKey = 'kaiwa_api_key';
    case KaiwaDeviceId = 'kaiwa_device_id';
    case WaWebhookSecret = 'wa_webhook_secret';
    case DiskUsageWarnPercent = 'disk_usage_warn_percent';
    case DiskUsageDangerPercent = 'disk_usage_danger_percent';
    case LogFileSizeAlertMb = 'log_file_size_alert_mb';
    case FailedJobAlertThreshold = 'failed_job_alert_threshold';
    case FailedJobAlertWindowMinutes = 'failed_job_alert_window_minutes';
    case MonitorAlertCooldownMinutes = 'monitor_alert_cooldown_minutes';
    case PushReminderEnabled = 'push_reminder_enabled';
    case PushReminderFirstHour = 'push_reminder_first_hour';
    case PushReminderSecondHour = 'push_reminder_second_hour';
    case PushMirrorWa = 'push_mirror_wa';
    case TrainingModeStartedAt = 'training_mode_started_at';
    case TrainingModeStartedBy = 'training_mode_started_by';
    case TrainingModeUnitIds = 'training_mode_unit_ids';
    case TrainingModeRestore = 'training_mode_restore';
    case TrainingModeBackupFile = 'training_mode_backup_file';

    public function default(): mixed
    {
        return match ($this) {
            self::GracePeriodDays => 5,
            self::TriageOverdueExpiryMonths => 6,
            self::SystemBannerActive => false,
            self::SystemBannerMessage => '',
            self::SystemBannerType => 'info',
            self::LaporanFormPrefix => '02',
            self::AdminWaNumber => '',
            self::FiguraMutuBg => null,
            self::FiguraMutuContentX => 12,
            self::FiguraMutuContentY => 6,
            self::FiguraMutuContentWidth => 186,
            self::FiguraMutuContentHeight => 279,
            self::FiguraMutuContentScale => 100,
            self::WaMonthlyCap => 800,
            self::WaDailyCap => 40,
            self::WaDailyUserCap => 2,
            self::WaQuotaWarningThreshold => 300,
            self::WaStaggerSeconds => 120,
            self::WaCooldownHours => 6,
            self::WaCancelWindowSeconds => 120,
            self::KaiwaApiKey => '',
            self::KaiwaDeviceId => '',
            self::WaWebhookSecret => '',
            self::DiskUsageWarnPercent => 80,
            self::DiskUsageDangerPercent => 90,
            self::LogFileSizeAlertMb => 1024,
            self::FailedJobAlertThreshold => 10,
            self::FailedJobAlertWindowMinutes => 15,
            self::MonitorAlertCooldownMinutes => 60,
            self::PushReminderEnabled => true,
            self::PushReminderFirstHour => 15,
            self::PushReminderSecondHour => 20,
            self::PushMirrorWa => true,
            self::TrainingModeStartedAt => '',
            self::TrainingModeStartedBy => '',
            self::TrainingModeUnitIds => '',
            self::TrainingModeRestore => '',
            self::TrainingModeBackupFile => '',
        };
    }

    public function cacheKey(): string
    {
        return 'setting.'.$this->value;
    }
}
