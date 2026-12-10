<div class="space-y-4 text-sm">
    @if (! $preview['enabled'])
        <p class="text-gray-500 dark:text-gray-400">SSO Sistem SDM belum aktif.</p>
    @elseif ($preview['matched'] === [] && $preview['ambiguous'] === [] && $preview['taken'] === [] && $preview['not_found'] === [])
        <p class="text-gray-500 dark:text-gray-400">Tidak ada akun dengan NIP yang belum tertaut. Tidak ada yang perlu dicocokkan.</p>
    @else
        @if ($preview['matched'] !== [])
            <div>
                <p class="font-medium text-gray-950 dark:text-white">Akan ditautkan ({{ count($preview['matched']) }}):</p>
                <table class="mt-2 w-full">
                    <tbody class="divide-y divide-gray-200 dark:divide-gray-700">
                        @foreach ($preview['matched'] as $row)
                            <tr>
                                <td class="py-1.5 text-gray-600 dark:text-gray-300">{{ $row['name'] }}</td>
                                <td class="py-1.5 text-right tabular-nums text-gray-500 dark:text-gray-400">{{ $row['nip'] }}</td>
                                <td class="py-1.5 pl-3 text-right text-gray-950 dark:text-white">{{ $row['employee_label'] }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif

        @if ($preview['ambiguous'] !== [])
            <div class="rounded-lg bg-warning-50 p-4 text-warning-800 dark:bg-warning-400/10 dark:text-warning-300">
                <p class="font-medium">Ambigu, perlu ditautkan manual ({{ count($preview['ambiguous']) }}):</p>
                <ul class="mt-2 space-y-1">
                    @foreach ($preview['ambiguous'] as $row)
                        <li>{{ $row['name'] }} (NIP {{ $row['nip'] }}), {{ $row['count'] }} pegawai SDM punya NIP yang sama</li>
                    @endforeach
                </ul>
            </div>
        @endif

        @if ($preview['taken'] !== [])
            <div class="rounded-lg bg-gray-50 p-4 text-gray-600 dark:bg-gray-800 dark:text-gray-300">
                <p class="font-medium text-gray-950 dark:text-white">Pegawai SDM-nya sudah tertaut ke akun lain ({{ count($preview['taken']) }}):</p>
                <ul class="mt-2 space-y-1">
                    @foreach ($preview['taken'] as $row)
                        <li>{{ $row['name'] }} (NIP {{ $row['nip'] }})</li>
                    @endforeach
                </ul>
            </div>
        @endif

        @if ($preview['not_found'] !== [])
            <div class="rounded-lg bg-gray-50 p-4 text-gray-600 dark:bg-gray-800 dark:text-gray-300">
                <p class="font-medium text-gray-950 dark:text-white">Tidak ditemukan di SDM ({{ count($preview['not_found']) }}):</p>
                <ul class="mt-2 space-y-1">
                    @foreach ($preview['not_found'] as $row)
                        <li>{{ $row['name'] }} (NIP {{ $row['nip'] }})</li>
                    @endforeach
                </ul>
            </div>
        @endif
    @endif
</div>
