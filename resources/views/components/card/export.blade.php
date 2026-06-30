@props([
    'title',
    'date',
    'signed' => false,
    'icon'   => 'ti-file-text',
])

<div {{ $attributes->class(['bg-white border border-default rounded-lg p-4']) }}>
    <div class="flex items-start justify-between gap-3">
        <div class="flex items-center gap-3 min-w-0">
            <div class="w-8 h-8 rounded bg-brand-50 flex items-center justify-center flex-shrink-0">
                <i class="ti {{ $icon }} text-brand text-sm" aria-hidden="true"></i>
            </div>
            <div class="min-w-0">
                <p class="text-sm font-medium text-primary truncate">{{ $title }}</p>
                <p class="text-xs text-secondary mt-0.5">{{ $date }}</p>
            </div>
        </div>
        <div class="w-2 h-2 rounded-full flex-shrink-0 mt-1.5 {{ $signed ? 'bg-success' : 'bg-gray-300' }}"
             aria-label="Status: {{ $signed ? 'sudah ditandatangani' : 'belum ditandatangani' }}"></div>
    </div>
</div>
