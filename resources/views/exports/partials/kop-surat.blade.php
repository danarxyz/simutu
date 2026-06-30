@php
    $logoPath = public_path('images/logors.png');
    $kopLogoUri = is_file($logoPath)
        ? 'data:image/png;base64,' . base64_encode(file_get_contents($logoPath))
        : null;
@endphp

<div style="display:table; width:100%; border-bottom:2.5px solid #000; padding-bottom:8px; margin-bottom:16px;">
    <div style="display:table-cell; width:72px; vertical-align:middle;">
        @if($kopLogoUri)
            <img src="{{ $kopLogoUri }}" alt="Logo RS Prima Medika" style="width:64px; height:64px; object-fit:contain;">
        @endif
    </div>
    <div style="display:table-cell; vertical-align:middle; padding-left:12px;">
        <div style="font-size:15px; font-weight:bold; text-transform:uppercase; letter-spacing:0.5px; line-height:1.2;">
            Prima Medika Hospital
        </div>
        <div style="font-size:10.5px; font-weight:bold; font-style:italic; margin-top:3px;">
            "care with quality and hospitality"
        </div>
    </div>
</div>
