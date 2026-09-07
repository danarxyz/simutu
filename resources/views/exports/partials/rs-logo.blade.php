@php
    $logoPath = public_path('images/logo-prima.png');
    $logoDataUri = is_file($logoPath)
        ? 'data:image/png;base64,' . base64_encode(file_get_contents($logoPath))
        : null;
@endphp

@if($logoDataUri)
    <img src="{{ $logoDataUri }}" alt="Logo RS Prima Medika">
@endif
