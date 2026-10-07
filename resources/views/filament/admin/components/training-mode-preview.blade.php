<div class="space-y-4 text-sm">
    @if ($preview['total'] === 0)
        <p class="text-gray-500 dark:text-gray-400">
            Tidak ada data baru dari unit peserta sejak sesi dimulai. Tidak ada yang akan dihapus.
        </p>
    @else
        <div>
            <p class="font-medium text-gray-950 dark:text-white">Data berikut akan dihapus:</p>
            <table class="mt-2 w-full">
                <tbody class="divide-y divide-gray-200 dark:divide-gray-700">
                    @foreach ($preview['rows'] as $jenis => $jumlah)
                        <tr>
                            <td class="py-1.5 text-gray-600 dark:text-gray-300">{{ $jenis }}</td>
                            <td class="py-1.5 text-right font-medium tabular-nums text-gray-950 dark:text-white">{{ number_format($jumlah, 0, ',', '.') }}</td>
                        </tr>
                    @endforeach
                    <tr>
                        <td class="py-1.5 font-medium text-gray-950 dark:text-white">Total</td>
                        <td class="py-1.5 text-right font-semibold tabular-nums text-gray-950 dark:text-white">{{ number_format($preview['total'], 0, ',', '.') }}</td>
                    </tr>
                </tbody>
            </table>
        </div>
    @endif

    @if ($preview['outsiders'] !== [])
        {{-- Data nyata dari unit yang tidak ikut latihan. Tidak dihapus, tetapi
             harus terlihat: ini tanda pengumuman tidak sampai ke semua unit. --}}
        <div class="rounded-lg bg-danger-50 p-4 text-danger-800 dark:bg-danger-400/10 dark:text-danger-300">
            <p class="font-medium">Unit di luar peserta juga mengisi data selama sesi:</p>
            <ul class="mt-2 space-y-1">
                @foreach ($preview['outsiders'] as $row)
                    <li class="tabular-nums">{{ $row['unit'] }} ({{ number_format($row['jumlah'], 0, ',', '.') }} input)</li>
                @endforeach
            </ul>
            <p class="mt-2">
                Data ini kemungkinan sungguhan dan TIDAK akan dihapus. Periksa dulu sebelum
                menyimpulkan sesi latihan bersih.
            </p>
        </div>
    @endif

    <div class="rounded-lg bg-gray-50 p-4 text-gray-600 dark:bg-gray-800 dark:text-gray-300">
        <p class="font-medium text-gray-950 dark:text-white">Yang tidak ikut terhapus:</p>
        <ul class="mt-2 list-inside list-disc space-y-1">
            <li>WhatsApp dan notifikasi yang sudah terkirim, serta kuota yang terpakai</li>
            <li>Perubahan peserta pada data yang sudah ada sebelum sesi dimulai</li>
            <li>Berkas PDF/Excel hasil ekspor di penyimpanan</li>
        </ul>
        <p class="mt-2">Pulihkan dari backup bila salah satu di atas penting.</p>
    </div>
</div>
