<div class="space-y-4 text-sm">
    {{-- Waktu --}}
    <div class="grid grid-cols-2 gap-4">
        <div>
            <p class="text-xs font-medium text-gray-500 uppercase tracking-wide">Waktu Dibuat</p>
            <p class="mt-1 text-gray-900">{{ $record->created_at->format('d/m/Y H:i:s') }}</p>
        </div>
        <div>
            <p class="text-xs font-medium text-gray-500 uppercase tracking-wide">Waktu Terkirim</p>
            <p class="mt-1 text-gray-900">{{ $record->sent_at?->format('d/m/Y H:i:s') ?? '-' }}</p>
        </div>
    </div>

    {{-- Status & Jenis --}}
    <div class="grid grid-cols-2 gap-4">
        <div>
            <p class="text-xs font-medium text-gray-500 uppercase tracking-wide">Status</p>
            <p class="mt-1 text-gray-900">
                {{ match($record->status) {
                    'sent'      => 'Terkirim',
                    'failed'    => 'Gagal',
                    'pending'   => 'Akan Dikirim',
                    'queued'    => 'Di Antrian WA',
                    'retrying'  => 'Dikirim Ulang',
                    'cancelled' => 'Dibatalkan',
                    default     => $record->status,
                } }}
                @if($record->is_test)
                    <span class="ml-1 rounded px-1.5 py-0.5 text-xs bg-gray-100 text-gray-600">Uji Coba</span>
                @endif
                @if($record->forced_send)
                    <span class="ml-1 rounded px-1.5 py-0.5 text-xs bg-orange-100 text-orange-700">Paksa Kirim</span>
                @endif
            </p>
        </div>
        <div>
            <p class="text-xs font-medium text-gray-500 uppercase tracking-wide">Jenis Notifikasi</p>
            <p class="mt-1 text-gray-900">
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
            <p class="text-xs font-medium text-gray-500 uppercase tracking-wide">Penerima</p>
            <p class="mt-1 text-gray-900">{{ $record->recipient_name ?? '-' }}</p>
            <p class="font-mono text-xs text-gray-500">{{ $record->recipient_phone ?? '-' }}</p>
        </div>
        <div>
            <p class="text-xs font-medium text-gray-500 uppercase tracking-wide">Unit</p>
            <p class="mt-1 text-gray-900">{{ $record->unit?->name ?? '-' }}</p>
        </div>
    </div>

    {{-- Rule & Template --}}
    @if($record->rule)
    <div class="grid grid-cols-2 gap-4">
        <div>
            <p class="text-xs font-medium text-gray-500 uppercase tracking-wide">Aturan Notifikasi</p>
            <p class="mt-1 text-gray-900">{{ $record->rule->template?->name ?? '-' }}</p>
        </div>
        <div>
            <p class="text-xs font-medium text-gray-500 uppercase tracking-wide">ID Aturan</p>
            <p class="mt-1 font-mono text-gray-900">#{{ $record->wa_notification_rule_id }}</p>
        </div>
    </div>
    @endif

    {{-- Retry info --}}
    @if($record->retried_from_log_id)
    <div>
        <p class="text-xs font-medium text-gray-500 uppercase tracking-wide">Dikirim Ulang dari Log</p>
        <p class="mt-1 font-mono text-gray-900">#{{ $record->retried_from_log_id }}</p>
    </div>
    @endif

    {{-- Fonnte ID & last update --}}
    <div class="grid grid-cols-2 gap-4">
        <div>
            <p class="text-xs font-medium text-gray-500 uppercase tracking-wide">ID Fonnte</p>
            <p class="mt-1 font-mono text-gray-900">{{ $record->fonnte_message_id ?? '-' }}</p>
        </div>
        <div>
            <p class="text-xs font-medium text-gray-500 uppercase tracking-wide">Status Diperbarui</p>
            <p class="mt-1 text-gray-900">{{ $record->updated_at->format('d/m/Y H:i:s') }}</p>
        </div>
    </div>

    {{-- Error --}}
    @if($record->error_message)
    <div>
        <p class="text-xs font-medium text-red-500 uppercase tracking-wide">Keterangan Error</p>
        <p class="mt-1 text-red-700">{{ $record->error_message }}</p>
    </div>
    @endif

    {{-- Isi Pesan --}}
    <div>
        <p class="text-xs font-medium text-gray-500 uppercase tracking-wide">Isi Pesan</p>
        @if($record->message_sent)
            <pre class="mt-2 whitespace-pre-wrap rounded-lg border border-gray-200 bg-gray-50 p-3 font-sans text-gray-900 leading-relaxed">{{ $record->message_sent }}</pre>
        @else
            <p class="mt-1 text-gray-400 italic">Isi pesan tidak tersimpan.</p>
        @endif
    </div>
</div>
