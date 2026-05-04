<div class="p-4 bg-white rounded-lg shadow-md border border-gray-200">
    <h2 class="text-xl font-semibold mb-4">Input Data Harian</h2>
    
    @if (session()->has('message'))
        <div class="p-3 mb-4 text-sm text-green-700 bg-green-100 rounded-lg">
            {{ session('message') }}
        </div>
    @endif

    @if (session()->has('error'))
        <div class="p-3 mb-4 text-sm text-red-700 bg-red-100 rounded-lg">
            {{ session('error') }}
        </div>
    @endif

    @if ($is_locked)
        <div class="p-3 mb-4 text-sm text-yellow-700 bg-yellow-100 rounded-lg flex flex-col md:flex-row items-center justify-between">
            <span class="font-medium">Periode ini sudah terkunci</span>
            <button class="mt-2 md:mt-0 bg-yellow-600 hover:bg-yellow-700 text-white font-bold py-1 px-3 rounded text-xs">
                Ajukan Revisi Data
            </button>
        </div>
        <div class="text-sm mt-2 text-center">
            <a href="https://wa.me/{{ \App\Models\Setting::where('key', 'admin_wa_number')->value('value') ?? '' }}" target="_blank" class="text-blue-600 hover:underline">
                Hubungi Admin via WhatsApp
            </a>
        </div>
    @else
        <form wire:submit.prevent="save">
            <div class="grid grid-cols-1 gap-4 mb-4">
                <div>
                    <label for="input_date" class="block text-sm font-medium text-gray-700 mb-1">Tanggal (Backfill diizinkan)</label>
                    <input type="date" id="input_date" wire:model.live="input_date" wire:change="loadData" class="w-full rounded-md border-gray-300 shadow-sm focus:border-blue-500 focus:ring-blue-500 sm:text-sm" max="{{ now()->format('Y-m-d') }}">
                </div>
            </div>

            <div class="mb-4">
                <label class="inline-flex items-center gap-2 cursor-pointer select-none">
                    <input type="checkbox" wire:model.live="noPatient" class="rounded border-gray-300 text-blue-600 focus:ring-blue-500">
                    <span class="text-sm text-gray-700">Tidak ada pasien hari ini</span>
                </label>
            </div>

            <div wire:show="!noPatient" class="grid grid-cols-1 md:grid-cols-2 gap-4 mb-6">
                <div>
                    <label for="numerator_value" class="block text-sm font-medium text-gray-700 mb-1">Pembilang (Numerator)</label>
                    <input type="number" id="numerator_value" wire:model="numerator_value" step="0.01" min="0" class="w-full rounded-md border-gray-300 shadow-sm focus:border-blue-500 focus:ring-blue-500 sm:text-sm">
                    @error('numerator_value') <span class="text-red-500 text-xs mt-1 block">{{ $message }}</span> @enderror
                </div>

                <div>
                    <label for="denominator_value" class="block text-sm font-medium text-gray-700 mb-1">Penyebut (Denominator)</label>
                    <input type="number" id="denominator_value" wire:model="denominator_value" step="0.01" min="0" class="w-full rounded-md border-gray-300 shadow-sm focus:border-blue-500 focus:ring-blue-500 sm:text-sm">
                    @error('denominator_value') <span class="text-red-500 text-xs mt-1 block">{{ $message }}</span> @enderror
                </div>
            </div>
            <div wire:show="noPatient" class="mb-6"></div>

            <div class="flex justify-end">
                <button type="submit" class="inline-flex items-center px-4 py-2 border border-transparent text-sm font-medium rounded-md shadow-sm text-white bg-blue-600 hover:bg-blue-700">
                    <span wire:loading.remove wire:target="save">Simpan Data</span>
                    <span wire:loading wire:target="save">Menyimpan...</span>
                </button>
            </div>
        </form>
    @endif
</div>
