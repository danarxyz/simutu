@php
    $guidanceService = app(\App\Services\Wa\WaFailureGuidanceService::class);
    $guidance = $record->error_message ? $guidanceService->guidance($record->error_message, $record) : null;
@endphp

<div class="space-y-4 text-sm">
    {{-- Waktu --}}
    <div class="grid grid-cols-2 gap-4">
        <div>
            <p class="text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wide">Waktu Dibuat</p>
            <p class="mt-1 text-gray-900 dark:text-gray-100">{{ $record->created_at->format('d/m/Y H:i:s') }}</p>
        </div>
        <div>
            @if($record->sent_at)
                <p class="text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wide">Waktu Terkirim</p>
                <p class="mt-1 text-gray-900 dark:text-gray-100">{{ $record->sent_at->format('d/m/Y H:i:s') }}</p>
            @elseif($record->scheduled_send_at && in_array($record->status, ['pending', 'queued']))
                <p class="text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wide">Perkiraan Kirim</p>
                <p class="mt-1 text-gray-900 dark:text-gray-100">
                    {{ $record->scheduled_send_at->format('d/m/Y H:i:s') }}
                    <span class="text-gray-500 dark:text-gray-400">({{ $record->scheduled_send_at->isFuture() ? $record->scheduled_send_at->diffForHumans() : 'sedang diproses' }})</span>
                </p>
            @else
                <p class="text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wide">Waktu Terkirim</p>
                <p class="mt-1 text-gray-900 dark:text-gray-100">-</p>
            @endif
        </div>
    </div>

    {{-- Status & Jenis --}}
    <div class="grid grid-cols-2 gap-4">
        <div>
            <p class="text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wide">Status</p>
            <p class="mt-1 text-gray-900 dark:text-gray-100">
                {{ $guidanceService->statusLabel($record) }}
                @if($record->is_test)
                    <span class="ml-1 rounded px-1.5 py-0.5 text-xs bg-gray-100 text-gray-600 dark:bg-gray-700 dark:text-gray-300">Uji Coba</span>
                @endif
                @if($record->forced_send)
                    <span class="ml-1 rounded px-1.5 py-0.5 text-xs bg-orange-100 text-orange-700 dark:bg-orange-900 dark:text-orange-300">Paksa Kirim</span>
                @endif
            </p>
        </div>
        <div>
            <p class="text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wide">Jenis Notifikasi</p>
            <p class="mt-1 text-gray-900 dark:text-gray-100">
                @if($record->rule?->template?->event_type)
                    {{ $record->rule->template->event_type instanceof \App\Enums\WaEventType
                        ? $record->rule->template->event_type->label()
                        : \App\Enums\WaEventType::tryFrom($record->rule->template->event_type)?->label() ?? $record->rule->template->event_type }}
                @else
                    Direct
                @endif
            </p>
        </div>
    </div>

    {{-- Penerima & Unit --}}
    <div class="grid grid-cols-2 gap-4">
        <div>
            <p class="text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wide">Penerima</p>
            <p class="mt-1 text-gray-900 dark:text-gray-100">{{ $record->recipient_name ?? '-' }}</p>
            <p class="font-mono text-xs text-gray-500 dark:text-gray-400">{{ $record->recipient_phone ?? '-' }}</p>
        </div>
        <div>
            <p class="text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wide">Unit</p>
            <p class="mt-1 text-gray-900 dark:text-gray-100">{{ $record->unit?->name ?? '-' }}</p>
        </div>
    </div>

    {{-- Rule & Template --}}
    @if($record->rule)
    <div class="grid grid-cols-2 gap-4">
        <div>
            <p class="text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wide">Aturan Notifikasi</p>
            <p class="mt-1 text-gray-900 dark:text-gray-100">{{ $record->rule->template?->name ?? '-' }}</p>
        </div>
        <div>
            <p class="text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wide">ID Aturan</p>
            <p class="mt-1 font-mono text-gray-900 dark:text-gray-100">#{{ $record->wa_notification_rule_id }}</p>
        </div>
    </div>
    @endif

    {{-- Sumber --}}
    <div>
        <p class="text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wide">Sumber Pengiriman</p>
        <p class="mt-1 text-gray-900 dark:text-gray-100">{{ $guidanceService->sourceLabel($record) }}</p>
    </div>

    {{-- Retry info --}}
    @if($record->retried_from_log_id)
    <div>
        <p class="text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wide">Dikirim Ulang dari Log</p>
        <p class="mt-1 font-mono text-gray-900 dark:text-gray-100">#{{ $record->retried_from_log_id }}</p>
    </div>
    @endif

    {{-- Fonnte ID & last update --}}
    <div class="grid grid-cols-2 gap-4">
        <div>
            <p class="text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wide">ID Fonnte</p>
            <p class="mt-1 font-mono text-gray-900 dark:text-gray-100">{{ $record->fonnte_message_id ?? '-' }}</p>
        </div>
        <div>
            <p class="text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wide">Status Diperbarui</p>
            <p class="mt-1 text-gray-900 dark:text-gray-100">{{ $record->updated_at->format('d/m/Y H:i:s') }}</p>
        </div>
    </div>

    {{-- Guidance --}}
    @if($guidance)
    <div class="rounded-lg border border-warning-200 bg-warning-50 p-3 dark:border-warning-800 dark:bg-warning-950/30">
        <p class="text-xs font-medium text-warning-700 dark:text-warning-300 uppercase tracking-wide">Panduan Perbaikan</p>
        <div class="mt-2 space-y-1 text-gray-800 dark:text-gray-100">
            <p><span class="font-medium">Apa:</span> WA gagal dikirim ke {{ $record->recipient_name ?? 'penerima' }}.</p>
            <p><span class="font-medium">Kenapa:</span> {{ $guidance['message'] }}</p>
            <p><span class="font-medium">Dampak:</span> {{ $guidance['impact'] }}</p>
            <p><span class="font-medium">Risiko:</span> {{ $guidance['safety_note'] }}</p>
            <p><span class="font-medium">Aksi:</span> {{ $guidance['recommended_action'] }}</p>
        </div>
        <p class="mt-2 text-xs font-mono text-gray-500 dark:text-gray-400">Detail teknis: {{ $record->error_message }}</p>
    </div>
    @endif

    {{-- Isi Pesan --}}
    <div>
        <p class="text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wide">Isi Pesan</p>
        @if($record->message_sent)
            <pre class="mt-2 whitespace-pre-wrap rounded-lg border border-gray-200 bg-gray-50 p-3 font-sans text-gray-900 leading-relaxed dark:border-gray-700 dark:bg-gray-800 dark:text-gray-100">{{ $record->message_sent }}</pre>
        @else
            <p class="mt-1 text-gray-400 dark:text-gray-500 italic">Isi pesan tidak tersimpan.</p>
        @endif
    </div>
</div>
