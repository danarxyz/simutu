<div class="space-y-3 text-sm">
    <p class="text-gray-600 dark:text-gray-300">{{ $result['message'] }}</p>

    <div>
        <div class="text-xs font-medium uppercase tracking-wide text-gray-500 dark:text-gray-400">Status pesan</div>
        <p class="mt-1 break-all font-mono text-gray-900 dark:text-gray-100">{{ $result['status_url'] }}</p>
    </div>

    <div>
        <div class="text-xs font-medium uppercase tracking-wide text-gray-500 dark:text-gray-400">Status perangkat</div>
        <p class="mt-1 break-all font-mono text-gray-900 dark:text-gray-100">{{ $result['device_url'] }}</p>
    </div>

    <p class="text-xs text-gray-500 dark:text-gray-400">
        Alamat ini memuat kunci rahasia. Jangan dibagikan di luar dashboard KaiwaAI.
    </p>
</div>
