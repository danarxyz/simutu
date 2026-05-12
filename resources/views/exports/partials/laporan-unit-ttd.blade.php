@php
    $verifikasi  = $signers['verifikasi'] ?? null;
    $mengetahui  = $signers['mengetahui'] ?? null;
    $disusunOleh = $signers['disusun_oleh'] ?? null;
@endphp

<div class="ttd-row">

    <div class="ttd-block">
        <div class="ttd-role">Verifikasi :</div>
        <div class="ttd-title">{{ $verifikasi?->label_jabatan ?? 'Ka. Komite Mutu' }}</div>
        <div class="ttd-space">
            @if(!empty($verifikasi?->signature_data_uri))
                <img src="{{ $verifikasi->signature_data_uri }}" alt="ttd">
            @endif
        </div>
        <div class="ttd-name">{{ $verifikasi?->user?->name ?? '________________________________' }}</div>
        <div class="ttd-date">Tanggal : {{ $verifikasi?->signed_at?->format('d/m/Y') ?? '' }}</div>
    </div>

    <div class="ttd-block">
        <div class="ttd-role">Mengetahui :</div>
        <div class="ttd-title">{{ $mengetahui?->label_jabatan ?? 'Kabid Yanmed' }}</div>
        <div class="ttd-space">
            @if(!empty($mengetahui?->signature_data_uri))
                <img src="{{ $mengetahui->signature_data_uri }}" alt="ttd">
            @endif
        </div>
        <div class="ttd-name">{{ $mengetahui?->user?->name ?? '________________________________' }}</div>
        <div class="ttd-date">Tanggal : {{ $mengetahui?->signed_at?->format('d/m/Y') ?? '' }}</div>
    </div>

    <div class="ttd-block">
        <div class="ttd-role">Disusun Oleh :</div>
        <div class="ttd-title">{{ $disusunOleh?->label_jabatan ?? ('Ka./Ko. Unit ' . strtoupper($unitName ?? '')) }}</div>
        <div class="ttd-space">
            @if(!empty($disusunOleh?->signature_data_uri))
                <img src="{{ $disusunOleh->signature_data_uri }}" alt="ttd">
            @endif
        </div>
        <div class="ttd-name">{{ $disusunOleh?->user?->name ?? '________________________________' }}</div>
        <div class="ttd-date">Tanggal : {{ $disusunOleh?->signed_at?->format('d/m/Y') ?? '' }}</div>
    </div>

</div>
