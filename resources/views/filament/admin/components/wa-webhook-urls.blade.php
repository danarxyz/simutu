<div class="space-y-3 text-sm">
    <p class="text-gray-600 dark:text-gray-300">{{ $result['message'] }}</p>

    <div>
        <div class="text-xs font-medium uppercase tracking-wide text-gray-500 dark:text-gray-400">Webhook URL</div>
        <p class="mt-1 break-all font-mono text-gray-900 dark:text-gray-100">{{ $result['url'] }}</p>
    </div>

    <div class="rounded-md bg-gray-50 p-3 dark:bg-gray-800/50">
        <div class="text-xs font-medium text-gray-700 dark:text-gray-200">Event yang perlu dicentang</div>
        <ul class="mt-1 list-inside list-disc text-xs text-gray-600 dark:text-gray-300">
            <li>Message sent, delivered, read, failed</li>
            <li>Device connected, disconnected</li>
        </ul>
        <p class="mt-2 text-xs text-gray-500 dark:text-gray-400">
            <span class="font-medium">Message received</span> tidak diperlukan — SIMUTU hanya mengirim
            notifikasi, tidak memproses pesan masuk. Mencentangnya tidak merusak apa pun.
        </p>
    </div>

    <details class="text-xs text-gray-500 dark:text-gray-400">
        <summary class="cursor-pointer">Alamat lama (dua endpoint terpisah)</summary>
        <p class="mt-2 break-all font-mono">{{ $result['status_url'] }}</p>
        <p class="mt-1 break-all font-mono">{{ $result['device_url'] }}</p>
        <p class="mt-2">
            Masih dilayani supaya registrasi lama tidak putus, tapi tidak perlu dipakai lagi:
            dashboard KaiwaAI hanya menyediakan satu kolom Webhook URL per perangkat.
        </p>
    </details>

    <p class="text-xs text-gray-500 dark:text-gray-400">
        Alamat ini memuat kunci rahasia. Jangan dibagikan di luar dashboard KaiwaAI.
    </p>
</div>
