@php $doc = $this->documents[$type] ?? null; @endphp
{{-- A file rejected by nginx (413) or dropped by PHP never reaches the
     component, so no server-side error is ever set and the upload just stops.
     These browser events are the only signal that it happened. --}}
<div
    x-data="{ uploadError: '' }"
    x-on:livewire-upload-start="uploadError = ''"
    x-on:livewire-upload-finish="uploadError = ''"
    x-on:livewire-upload-error="uploadError = 'Berkas ditolak sebelum sampai ke aplikasi. Penyebab paling sering adalah ukurannya melebihi batas unggah server, atau koneksi terputus di tengah unggahan. Pastikan berkas di bawah 10 MB lalu coba lagi.'"
    class="py-4 flex items-start gap-4"
>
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
            <p class="mt-1 text-xs text-gray-400">Gunakan PDF ukuran A4. Format letter atau lainnya akan membuat ukuran halaman tidak seragam di PDF final.</p>
        @endif

        <p wire:loading wire:target="{{ $tmpProp }}" class="mt-1 text-sm text-primary-600 flex items-center gap-1">
            <svg class="animate-spin h-3 w-3 inline" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
                <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z"></path>
            </svg>
            Mengunggah dan memvalidasi PDF...
        </p>

        @error("upload_{$type}")
        <div class="mt-2 rounded-md bg-danger-50 border border-danger-200 px-3 py-2">
            <p class="text-sm text-danger-700">{{ $message }}</p>
        </div>
        @enderror

        <div x-cloak x-show="uploadError" class="mt-2 rounded-md bg-danger-50 border border-danger-200 px-3 py-2">
            <p class="text-sm text-danger-700" x-text="uploadError"></p>
        </div>
    </div>
    @unless ($this->isReadOnly)
    <div class="shrink-0 flex gap-2" wire:loading.remove wire:target="{{ $tmpProp }}">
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
