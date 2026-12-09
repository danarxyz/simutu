{{--
    Membuang indentasi dari potongan HTML besar (tabel laporan). Di tabel
    puluhan baris, indentasi Blade lebih dari separuh ukuran respons.
    Baris baru dipertahankan, jadi tampilan sama. Jangan dipakai di sekitar
    <pre>, <textarea>, atau elemen ber-white-space: pre.
--}}
{!! preg_replace('/\n[ \t\r\n]+/', "\n", (string) $slot) ?? $slot !!}
