@props([
    'name',
    'filled',
    'total',
    'status', // lengkap | sebagian | belum | kosong
])

@php
$colors = [
    'lengkap'  => ['bg' => 'bg-green-100', 'text' => 'text-green-800'],
    'sebagian' => ['bg' => 'bg-amber-100', 'text' => 'text-amber-800'],
    'belum'    => ['bg' => 'bg-red-100',   'text' => 'text-red-800'],
    'kosong'   => ['bg' => 'bg-gray-100',  'text' => 'text-gray-500'],
];
$c = $colors[$status] ?? $colors['kosong'];
@endphp

<div {{ $attributes->class([
    'rounded-md px-2 py-1.5 cursor-pointer motion-safe:transition motion-safe:duration-100',
    $c['bg'],
]) }}
     role="button"
     tabindex="0"
     aria-label="{{ $name }} — {{ $filled }} dari {{ $total }} indikator terisi">
    <p class="text-[9.5px] font-medium truncate {{ $c['text'] }}">{{ $name }}</p>
    <p class="text-[8.5px] mt-0.5 opacity-85 {{ $c['text'] }}">{{ $filled }}/{{ $total }} lengkap</p>
</div>
