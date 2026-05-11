<div class="ttd-row">

    @php $sig = $signers['verifikasi'] ?? null; @endphp
    <div class="ttd-block">
        <div class="ttd-role">Verifikasi :</div>
        <div class="ttd-title">Ka. Komite Mutu</div>
        <div class="ttd-space">
            @if(!empty($sig->signature_data_uri))
                <img src="{{ $sig->signature_data_uri }}" alt="ttd">
            @endif
        </div>
        <div class="ttd-name">{{ $sig?->user?->name ?? '________________________________' }}</div>
        <div class="ttd-date">Tanggal : {{ $sig?->signed_at?->format('d/m/Y') ?? '' }}</div>
    </div>

    @php $sig = $signers['mengetahui'] ?? null; @endphp
    <div class="ttd-block">
        <div class="ttd-role">Mengetahui :</div>
        <div class="ttd-title">Kabid Yanmed</div>
        <div class="ttd-space">
            @if(!empty($sig->signature_data_uri))
                <img src="{{ $sig->signature_data_uri }}" alt="ttd">
            @endif
        </div>
        <div class="ttd-name">{{ $sig?->user?->name ?? '________________________________' }}</div>
        <div class="ttd-date">Tanggal : {{ $sig?->signed_at?->format('d/m/Y') ?? '' }}</div>
    </div>

    @php $sig = $signers['disusun_oleh'] ?? null; @endphp
    <div class="ttd-block">
        <div class="ttd-role">Disusun Oleh :</div>
        <div class="ttd-title">Ka./Ko. Unit {{ $unitName ? strtoupper($unitName) : '' }}</div>
        <div class="ttd-space">
            @if(!empty($sig->signature_data_uri))
                <img src="{{ $sig->signature_data_uri }}" alt="ttd">
            @endif
        </div>
        <div class="ttd-name">{{ $sig?->user?->name ?? '________________________________' }}</div>
        <div class="ttd-date">Tanggal : {{ $sig?->signed_at?->format('d/m/Y') ?? '' }}</div>
    </div>

</div>
