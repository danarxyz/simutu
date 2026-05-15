@if($eventType)
    <div class="divide-y divide-gray-100">
        {!! $html !!}
    </div>
@else
    <p class="text-sm text-gray-400 italic">Pilih Jenis Event untuk melihat variabel yang tersedia.</p>
@endif
