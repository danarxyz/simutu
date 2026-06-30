@props([
    'icon'    => 'ti-database-off',
    'title'   => 'Belum ada data',
    'desc'    => null,
    'colspan' => 1,
    'action'  => null, // ['href' => '...', 'label' => '...']
])

<tr>
    <td colspan="{{ $colspan }}" class="py-12 text-center">
        <div class="flex flex-col items-center gap-3">
            <i class="ti {{ $icon }} text-2xl text-tertiary" aria-hidden="true"></i>
            <div>
                <p class="text-sm font-medium text-primary">{{ $title }}</p>
                @if($desc)
                    <p class="text-xs text-secondary mt-1">{{ $desc }}</p>
                @endif
            </div>
            @if($action)
                <a href="{{ $action['href'] }}" class="btn-primary text-xs">
                    {{ $action['label'] }}
                </a>
            @endif
        </div>
    </td>
</tr>
