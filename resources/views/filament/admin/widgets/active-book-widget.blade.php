<x-filament-widgets::widget>
    @if ($book)
        <div class="overflow-hidden rounded-xl border-l-4 border-l-success-500 bg-white ring-1 ring-gray-950/5">
            <div class="flex flex-col gap-6 p-6 sm:flex-row sm:items-center sm:justify-between">

                {{-- Info utama --}}
                <div class="flex items-center gap-5">
                    <div class="flex h-14 w-14 flex-shrink-0 items-center justify-center rounded-full bg-success-50">
                        <x-filament::icon
                            icon="heroicon-o-book-open"
                            class="h-7 w-7 text-success-600"
                        />
                    </div>

                    <div>
                        <div class="mb-1 flex items-center gap-2">
                            <span class="inline-flex items-center gap-1.5 rounded-full bg-success-50 px-2.5 py-0.5 text-xs font-semibold text-success-700">
                                <span class="h-1.5 w-1.5 rounded-full bg-success-500"></span>
                                BUKU AKTIF
                            </span>
                        </div>
                        <div class="text-5xl font-extrabold tabular-nums leading-none tracking-tight text-gray-950">
                            {{ $book->year }}
                        </div>
                        <div class="mt-1.5 text-sm text-gray-500">
                            {{ $book->title }}
                        </div>
                    </div>
                </div>

                {{-- Metrics --}}
                <div class="flex flex-wrap items-center gap-x-8 gap-y-3 sm:justify-end">
                    <div class="text-center">
                        <div class="text-2xl font-bold text-gray-950">
                            {{ $book->book_indicators_count }}
                        </div>
                        <div class="text-xs text-gray-500">Indikator</div>
                    </div>

                    <div class="text-center">
                        <div class="text-sm font-semibold text-gray-950">
                            {{ $book->updated_at->translatedFormat('d M Y') }}
                        </div>
                        <div class="text-xs text-gray-500">Terakhir diperbarui</div>
                    </div>

                    <a
                        href="{{ $editUrl }}"
                        class="inline-flex items-center gap-2 rounded-lg border border-success-300 bg-success-50 px-4 py-2.5 text-sm font-semibold text-success-700 transition hover:bg-success-100"
                    >
                        <x-filament::icon icon="heroicon-m-arrow-top-right-on-square" class="h-4 w-4" />
                        Buka Buku
                    </a>
                </div>

            </div>
        </div>
    @else
        <div class="flex items-center gap-3 rounded-xl bg-warning-50 px-5 py-4 ring-1 ring-warning-200">
            <x-filament::icon icon="heroicon-o-exclamation-triangle" class="h-5 w-5 flex-shrink-0 text-warning-500" />
            <p class="text-sm text-warning-800">
                Belum ada buku aktif. Aktifkan salah satu buku agar operator dapat mengisi data.
            </p>
        </div>
    @endif
</x-filament-widgets::widget>
