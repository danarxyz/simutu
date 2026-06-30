{{-- Wrapper <tr> untuk baris yang tidak tercapai --}}
<tr {{ $attributes->class([
    'border-b border-subtle last:border-b-0',
    'bg-red-50 border-l-2 border-l-danger',
]) }}>
    {{ $slot }}
</tr>
