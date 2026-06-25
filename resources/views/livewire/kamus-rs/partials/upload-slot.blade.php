@php $doc = $this->documents[$type] ?? null; @endphp
<div class="py-4 flex items-start gap-4">
    <div class="mt-0.5 shrink-0">
        @if ($doc)
            <x-filament::icon icon="heroicon-o-check-circle" class="h-5 w-5 text-success-500" />
        @else
            <x-filament::icon icon="heroicon-o-minus-circle" class="h-5 w-5 text-gray-300" />
        @endif
    </div>
    <div class="flex-1 min-w-0">
        <p class="text-sm font-medium text-gray-900">{{ $label }}</p>
        @if ($doc)
            <p class="mt-0.5 text-sm text-gray-500">
                {{ $doc->original_name }}
                @if ($doc->page_count) &middot; {{ $doc->page_count }} halaman @endif
                &middot; {{ number_format($doc->file_size / 1024 / 1024, 1) }} MB
                &middot; {{ $doc->uploaded_at?->format('d M Y, H:i') }}
            </p>
        @else
            <p class="mt-0.5 text-sm text-gray-400">Belum diunggah</p>
            <p class="text-xs text-gray-400">{{ $desc }}</p>
        @endif
        @error("upload_{$type}") <p class="mt-1 text-xs text-danger-600">{{ $message }}</p> @enderror
    </div>
    @unless ($this->isReadOnly)
    <div class="shrink-0 flex gap-2">
        @if ($doc)
            <x-filament::button color="gray" size="sm" tag="a" :href="route('admin.kamus-documents.preview', $doc)" target="_blank">Preview</x-filament::button>
            <label for="upload-{{ $type }}" class="cursor-pointer">
                <x-filament::button color="gray" size="sm" tag="span">Ganti File</x-filament::button>
            </label>
        @else
            <label for="upload-{{ $type }}" class="cursor-pointer">
                <x-filament::button color="primary" size="sm" tag="span">Upload PDF</x-filament::button>
            </label>
        @endif
        <input type="file" id="upload-{{ $type }}" wire:model="{{ $tmpProp }}" accept="application/pdf" class="hidden" />
    </div>
    @endunless
</div>
