@if($body && $eventType)
    <div class="rounded-lg bg-gray-50 border border-gray-200 px-4 py-3 text-sm text-gray-700 leading-relaxed whitespace-pre-wrap font-mono">
        {!! $preview !!}
    </div>
    <p class="mt-1 text-xs text-gray-400">Nilai <strong class="text-primary-700">berwarna</strong> = contoh nilai variabel.</p>
@else
    <p class="text-sm text-gray-400 italic">Preview akan muncul saat Anda mulai mengetik pesan.</p>
@endif
