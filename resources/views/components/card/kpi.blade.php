@props([
    'label',
    'value',
    'sub'   => null,
    'icon'  => 'ti-chart-line',
    'hero'  => false,
])

<div {{ $attributes->class([
    'bg-white border border-default rounded-lg p-4',
    'border-t-2 border-t-brand' => $hero,
]) }}>
    <p class="text-[11px] text-secondary flex items-center gap-1 mb-1">
        <i class="ti {{ $icon }} text-xs" aria-hidden="true"></i>
        {{ $label }}
    </p>
    <p class="text-[20px] font-medium text-primary leading-tight">{{ $value }}</p>
    @if($sub)
        <p class="text-[9.5px] text-tertiary mt-1">{{ $sub }}</p>
    @endif
</div>
