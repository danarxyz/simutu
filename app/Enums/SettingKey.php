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
    case WaMonthlyCap = 'wa_monthly_cap';
    case WaQuotaWarningThreshold = 'wa_quota_warning_threshold';
    case WaStaggerSeconds = 'wa_stagger_seconds';
    case WaCooldownHours = 'wa_cooldown_hours';
    case WaCancelWindowSeconds = 'wa_cancel_window_seconds';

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
            self::WaMonthlyCap => 800,
            self::WaQuotaWarningThreshold => 300,
            self::WaStaggerSeconds => 5,
            self::WaCooldownHours => 6,
            self::WaCancelWindowSeconds => 300,
        };
    }

    public function cacheKey(): string
    {
        return 'setting.'.$this->value;
    }
}
