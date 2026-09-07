<div class="space-y-3 text-sm">
    <p class="{{ $result['ok'] ? 'text-gray-600 dark:text-gray-300' : 'text-danger-600 dark:text-danger-400' }}">
        {{ $result['message'] }}
    </p>

    @if ($result['ok'] && ! empty($result['qr_code']))
        <img src="{{ $result['qr_code'] }}" alt="QR untuk menyambungkan WhatsApp" class="mx-auto h-64 w-64" />

        @if (! empty($result['expires_in']))
            <p class="text-center text-xs text-gray-500 dark:text-gray-400">
                QR berlaku sekitar {{ $result['expires_in'] }} detik. Kalau kedaluwarsa, tutup lalu buka lagi jendela ini.
            </p>
        @endif
    @endif
</div>
