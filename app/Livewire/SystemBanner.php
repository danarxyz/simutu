<?php

namespace App\Livewire;

use App\Enums\SettingKey;
use App\Models\Setting;
use Livewire\Component;

class SystemBanner extends Component
{
    public bool $dismissed = false;

    public function mount(): void
    {
        $this->dismissed = session()->get('system_banner_dismissed', false);
    }

    public function dismiss(): void
    {
        $this->dismissed = true;
        session()->put('system_banner_dismissed', true);
    }

    public function render(): \Illuminate\View\View
    {
        $active  = Setting::get(SettingKey::SystemBannerActive);
        $message = Setting::get(SettingKey::SystemBannerMessage);
        $type    = Setting::get(SettingKey::SystemBannerType);

        return view('livewire.system-banner', [
            'active'  => $active && ! $this->dismissed && filled($message),
            'message' => $message,
            'type'    => $type,
        ]);
    }
}
