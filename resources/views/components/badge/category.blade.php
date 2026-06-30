@props(['type'])

@php
$classes = match($type) {
    'INM'      => 'bg-red-100 text-red-800',
    'IMP-RS'   => 'bg-amber-100 text-amber-800',
    'IMP-Unit' => 'bg-blue-100 text-blue-800',
    'IM-Unit'  => 'bg-gray-100 text-gray-700',
    default    => 'bg-gray-100 text-gray-700',
};
@endphp

<span {{ $attributes->class(['inline-flex items-center text-[9px] font-medium px-1.5 py-0.5 rounded-[3px]', $classes]) }}>
    {{ $type }}
</span>
