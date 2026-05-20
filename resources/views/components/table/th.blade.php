@props(['align' => 'left'])

<th {{ $attributes->class([
    'py-2 px-3 text-[11px] font-medium text-tertiary uppercase tracking-[0.04em] whitespace-nowrap',
    'text-left'  => $align === 'left',
    'text-right' => $align === 'right',
    'text-center'=> $align === 'center',
]) }}>
    {{ $slot }}
</th>
