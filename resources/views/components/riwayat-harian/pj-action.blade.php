@props([
    'iv' => null,
    'mid' => null,
    'periodValidationStatus' => null,
])

@php
    $noteText = $iv ? trim(strip_tags($iv['note'] ?? '')) : '';
@endphp

@if(in_array($periodValidationStatus, ['approved', 'rejected']))
    @if($iv && $iv['status'] === 'approved')
        <div class="flex flex-col items-center gap-0.5">
            <span class="inline-flex items-center gap-1 text-xs font-semibold text-emerald-700 dark:text-emerald-400">
                <x-heroicon-s-check-circle class="w-3.5 h-3.5 shrink-0" />
                Valid
            </span>
            <span class="text-[10px] text-gray-400 dark:text-gray-500">{{ $iv['validated_at'] }}</span>
            @if($noteText)
                <span class="text-[10px] text-gray-400 dark:text-gray-500 max-w-[140px] truncate italic"
                      x-tooltip="{
                          content: @js($noteText),
                          theme: $store.theme,
                      }">
                    {{ \Illuminate\Support\Str::limit($noteText, 35) }}
                </span>
            @endif
        </div>
    @elseif($iv && $iv['status'] === 'rejected')
        <div class="flex flex-col items-center gap-0.5">
            <span class="inline-flex items-center gap-1 text-xs font-semibold text-danger-600 dark:text-danger-400">
                <x-heroicon-s-x-circle class="w-3.5 h-3.5 shrink-0" />
                Tidak Valid
            </span>
            <span class="text-[10px] text-gray-400 dark:text-gray-500">{{ $iv['validated_at'] }}</span>
            @if($noteText)
                <span class="text-[10px] text-danger-400/70 dark:text-danger-500/60 max-w-[140px] truncate italic"
                      x-tooltip="{
                          content: @js($noteText),
                          theme: $store.theme,
                      }">
                    {{ \Illuminate\Support\Str::limit($noteText, 35) }}
                </span>
            @endif
        </div>
    @else
        <span class="text-gray-300 dark:text-gray-700 text-xs">-</span>
    @endif

@else
    {{-- Normal pending: show action buttons --}}
    @if($iv && $iv['status'] === 'approved')
        <button
            x-data="{ pending: false }"
            x-on:click="pending = true; $wire.mountAction('validateIndicator', { mapping_id: {{ $mid }} }).finally(() => pending = false)"
            :disabled="pending"
            :class="pending ? 'opacity-60 cursor-wait' : 'hover:bg-success-50 dark:hover:bg-success-500/10'"
            class="inline-flex items-center gap-1.5 rounded-lg bg-white dark:bg-white/5 border border-success-300 dark:border-success-500/40 px-2.5 py-1.5 text-xs font-semibold text-success-700 dark:text-success-400 shadow-sm transition">
            <x-heroicon-s-check-circle x-show="!pending" class="w-3.5 h-3.5 shrink-0" />
            <svg x-show="pending" class="w-3.5 h-3.5 shrink-0 animate-spin" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"/><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 22 6.477 22 12h-4z"/></svg>
            <span x-text="pending ? 'Memuat...' : 'Valid'"></span>
        </button>
    @elseif($iv && $iv['status'] === 'rejected')
        <button
            x-data="{ pending: false }"
            x-on:click="pending = true; $wire.mountAction('validateIndicator', { mapping_id: {{ $mid }} }).finally(() => pending = false)"
            :disabled="pending"
            :class="pending ? 'opacity-60 cursor-wait' : 'hover:bg-danger-50 dark:hover:bg-danger-500/10'"
            class="inline-flex items-center gap-1.5 rounded-lg bg-white dark:bg-white/5 border border-danger-300 dark:border-danger-500/40 px-2.5 py-1.5 text-xs font-semibold text-danger-700 dark:text-danger-400 shadow-sm transition">
            <x-heroicon-s-x-circle x-show="!pending" class="w-3.5 h-3.5 shrink-0" />
            <svg x-show="pending" class="w-3.5 h-3.5 shrink-0 animate-spin" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"/><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 22 6.477 22 12h-4z"/></svg>
            <span x-text="pending ? 'Memuat...' : 'Tidak Valid'"></span>
        </button>
    @elseif($periodValidationStatus === 'pending')
        <button
            x-data="{ pending: false }"
            x-on:click="pending = true; $wire.mountAction('validateIndicator', { mapping_id: {{ $mid }} }).finally(() => pending = false)"
            :disabled="pending"
            :class="pending ? 'opacity-60 cursor-wait' : 'hover:bg-gray-50 dark:hover:bg-white/10'"
            class="inline-flex items-center gap-1.5 rounded-lg bg-white dark:bg-white/5 border border-gray-200 dark:border-white/10 px-2.5 py-1.5 text-xs font-semibold text-gray-600 dark:text-gray-400 transition shadow-sm">
            <x-heroicon-o-clipboard-document-check x-show="!pending" class="w-3.5 h-3.5 shrink-0" />
            <svg x-show="pending" class="w-3.5 h-3.5 shrink-0 animate-spin" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"/><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 22 6.477 22 12h-4z"/></svg>
            <span x-text="pending ? 'Memuat...' : 'Validasi'"></span>
        </button>
    @else
        <span class="text-gray-300 dark:text-gray-700 text-xs">-</span>
    @endif
@endif
