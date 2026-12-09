<x-filament-panels::page>
    @if(session('export_started'))
        <div class="flex items-center gap-3 rounded-xl border border-primary-200 bg-primary-50 px-4 py-3 text-sm text-primary-800 dark:border-primary-700 dark:bg-primary-950 dark:text-primary-300">
            <svg class="h-4 w-4 shrink-0" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor">
                <path stroke-linecap="round" stroke-linejoin="round" d="M9 12.75 11.25 15 15 9.75M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z" />
            </svg>
            <span>Export berhasil dibuat dan sedang diproses. Lihat baris paling atas untuk status terkini.</span>
        </div>
    @endif

    @if($this->trackedProcessingIds !== [])
        <div class="flex items-center gap-3 rounded-xl border border-warning-200 bg-warning-50 px-4 py-3 text-sm text-warning-800 dark:border-warning-700 dark:bg-warning-950 dark:text-warning-300">
            <svg class="h-4 w-4 shrink-0 animate-spin" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
                <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z"></path>
            </svg>
            <span>Ada export yang sedang diproses. Halaman ini diperbarui otomatis setiap 5 detik.</span>
        </div>
    @endif

    {{-- Satu-satunya poller halaman ini; hilang sendiri begitu tidak ada export yang diproses. --}}
    @if($this->trackedProcessingIds !== [])
        <div wire:key="export-poller" wire:poll.5s="polling"></div>
    @endif

    {{ $this->table }}
</x-filament-panels::page>
