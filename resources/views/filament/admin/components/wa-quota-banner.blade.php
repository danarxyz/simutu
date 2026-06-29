@if($show)
<div class="mb-4 rounded-lg px-4 py-3 flex items-start gap-3 {{ $critical ? 'bg-red-50 border border-red-200 dark:bg-red-950 dark:border-red-800' : 'bg-yellow-50 border border-yellow-200 dark:bg-yellow-950 dark:border-yellow-800' }}">
    <x-heroicon-o-exclamation-triangle class="mt-0.5 h-5 w-5 flex-shrink-0 {{ $critical ? 'text-red-500 dark:text-red-400' : 'text-yellow-500 dark:text-yellow-400' }}" />
    <div class="text-sm {{ $critical ? 'text-red-800 dark:text-red-200' : 'text-yellow-800 dark:text-yellow-200' }}">
        @if($critical)
            <span class="font-semibold">Pesan WhatsApp hampir habis bulan ini.</span>
            Sisa {{ $remaining }} dari {{ $cap }} pesan. Sistem akan tetap mengirim notifikasi penting, tapi beberapa pengingat otomatis mungkin ditunda.
        @else
            <span class="font-semibold">Pesan WhatsApp mulai menipis.</span>
            Sisa {{ $remaining }} dari {{ $cap }} pesan bulan ini. Pertimbangkan untuk menonaktifkan pengingat yang kurang krusial.
        @endif
    </div>
</div>
@endif
