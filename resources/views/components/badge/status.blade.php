@props(['status' => null])

@php
$map = [
    'Tercapai'       => ['bg-green-100 text-green-800', 'ti-check', 'Tercapai'],
    'Tidak Tercapai' => ['bg-red-100 text-red-800',     'ti-x',     'Tidak Tercapai'],
];
if (isset($map[$status])) {
    [$cls, $icon, $label] = $map[$status];
} else {
    $cls = 'bg-gray-100 text-gray-600'; $icon = 'ti-minus'; $label = 'Belum Ada Data';
}
@endphp

<span {{ $attributes->class(['inline-flex items-center gap-1 text-[9px] font-medium px-1.5 py-0.5 rounded-[3px]', $cls]) }}>
    <i class="ti {{ $icon }} text-[10px]" aria-hidden="true"></i>
    {{ $label }}
</span>
