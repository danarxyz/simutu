@props(['level'])

@if($level === 'segera')
    <span {{ $attributes->class(['text-[9px] font-medium text-danger']) }}>Segera</span>
@elseif($level === 'hari_ini')
    <span {{ $attributes->class(['text-[9px] font-medium text-warning-700']) }}>Hari ini</span>
@endif
