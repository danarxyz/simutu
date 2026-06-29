<x-filament-widgets::widget>
    @if ($rows->isNotEmpty())
        <div class="rounded-xl bg-white p-4 ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10">
            <div class="mb-3 flex items-center gap-2 text-sm font-medium text-danger-700 dark:text-danger-400">
                <x-filament::icon icon="heroicon-o-user-minus" class="h-5 w-5" />
                <span>Nomor penerima yang perlu dicek (30 hari terakhir)</span>
            </div>
            <table class="w-full text-sm">
                <thead class="text-xs text-gray-500 dark:text-gray-400">
                    <tr class="text-left">
                        <th class="pb-2 pr-4">Penerima</th>
                        <th class="pb-2 pr-4">Nomor</th>
                        <th class="pb-2 pr-4">Masalah</th>
                        <th class="pb-2 pr-4">Aksi Aman</th>
                        <th class="pb-2 pr-4 text-right">Gagal</th>
                        <th class="pb-2 text-right">Terakhir</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100 dark:divide-white/10">
                    @foreach ($rows as $r)
                        @php($guidance = app(\App\Services\Wa\WaFailureGuidanceService::class)->guidance($r->error_message))
                        <tr>
                            <td class="py-2 pr-4">{{ $r->recipient_name ?? '—' }}</td>
                            <td class="py-2 pr-4 font-mono text-xs">{{ $r->recipient_phone }}</td>
                            <td class="py-2 pr-4">
                                <div class="font-medium text-gray-800 dark:text-gray-100">{{ $guidance['message'] }}</div>
                                <div class="text-xs text-gray-500 dark:text-gray-400">{{ $guidance['safety_note'] }}</div>
                            </td>
                            <td class="py-2 pr-4 text-sm text-gray-700 dark:text-gray-200">{{ $guidance['recommended_action'] }}</td>
                            <td class="py-2 pr-4 text-right font-semibold text-danger-600 dark:text-danger-400">{{ $r->failures }}</td>
                            <td class="py-2 text-right text-gray-500">{{ \Carbon\Carbon::parse($r->last_failed)->diffForHumans() }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
</x-filament-widgets::widget>
