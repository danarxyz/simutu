<x-filament-widgets::widget>
    <div wire:poll.15s>
        <div class="mb-3 flex flex-wrap items-center justify-between gap-2 rounded-xl bg-white p-3 ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10">
            <div>
                <div class="text-sm font-medium text-gray-950 dark:text-white">Kontrol WhatsApp</div>
                <div class="text-xs text-gray-500 dark:text-gray-400">Gunakan setelah ganti nomor, ganti token, atau saat status pengiriman terlihat tidak sesuai.</div>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                {{ $this->refreshConnectionAction }}
                {{ $this->clearStatusAction }}
                {{ $this->registerWebhookAction }}
            </div>
        </div>

        @if ($hasWork)
            <div class="divide-y divide-gray-100 rounded-xl bg-white ring-1 ring-gray-950/5 dark:divide-white/10 dark:bg-gray-900 dark:ring-white/10">

                @if ($heldCount)
                    <div class="flex flex-wrap items-center justify-between gap-3 p-3">
                        <div class="flex items-center gap-2 text-sm">
                            <x-filament::icon icon="heroicon-o-pause-circle" class="h-5 w-5 text-warning-500" />
                            <span>{{ $heldCount }} pesan ditahan sementara</span>
                            @unless ($deviceAlive)
                                <span class="text-xs font-medium text-danger-600 dark:text-danger-400">— nomor pengirim belum siap</span>
                            @endunless
                        </div>
                        <div class="flex items-center gap-2">
                            {{ $this->releaseHeldAction }}
                            {{ $this->cancelHeldAction }}
                        </div>
                    </div>
                @endif

                @if ($stuckCount)
                    <div class="flex flex-wrap items-center justify-between gap-3 p-3">
                        <div class="flex items-center gap-2 text-sm">
                            <x-filament::icon icon="heroicon-o-exclamation-triangle" class="h-5 w-5 text-danger-500" />
                            <span>{{ $stuckCount }} pesan belum bergerak lebih dari 15 menit</span>
                        </div>
                        {{ $this->requeueStuckAction }}
                    </div>
                @endif

                @if ($retryableCount || $permanentCount)
                    <div class="flex flex-wrap items-center justify-between gap-3 p-3">
                        <div class="flex items-center gap-2 text-sm">
                            <x-filament::icon icon="heroicon-o-arrow-path" class="h-5 w-5 text-gray-400" />
                            <span>
                                {{ $retryableCount }} gagal karena koneksi
                                @if ($permanentCount)
                                    · <span class="text-danger-600 dark:text-danger-400">{{ $permanentCount }} nomor tidak valid</span>
                                @endif
                            </span>
                        </div>
                        @if ($retryableCount)
                            {{ $this->retryFailedAction }}
                        @endif
                    </div>
                @endif

            </div>
        @else
            <p class="px-1 text-xs text-gray-400 dark:text-gray-500">Tidak ada tindakan tertunda.</p>
        @endif
        <x-filament-actions::modals />
    </div>
</x-filament-widgets::widget>
