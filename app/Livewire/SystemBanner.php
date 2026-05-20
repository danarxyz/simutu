<?php

namespace App\Livewire;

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
        $active  = Setting::where('key', 'system_banner_active')->value('value') === '1';
        $message = Setting::where('key', 'system_banner_message')->value('value') ?? '';
        $type    = Setting::where('key', 'system_banner_type')->value('value') ?? 'info';

        return view('livewire.system-banner', [
            'active'  => $active && ! $this->dismissed && filled($message),
            'message' => $message,
            'type'    => $type,
        ]);
    }
}
