<div class="ttd-row">

    <div class="ttd-block">
        <div class="ttd-role">Verifikasi :</div>
        <div class="ttd-title">Ka. Komite Mutu</div>
        <div class="ttd-space">
            @if(($signers['verifikasi'] ?? null)?->user?->signature_path)
                <img src="{{ storage_path('app/private/' . $signers['verifikasi']->user->signature_path) }}" alt="ttd">
            @endif
        </div>
        <div class="ttd-name">{{ $signers['verifikasi']?->user?->name ?? '________________________________' }}</div>
        <div class="ttd-date">Tanggal : {{ $signers['verifikasi']?->signed_at?->format('d/m/Y') ?? '' }}</div>
    </div>

    <div class="ttd-block">
        <div class="ttd-role">Mengetahui :</div>
        <div class="ttd-title">Kabid Yanmed</div>
        <div class="ttd-space">
            @if(($signers['mengetahui'] ?? null)?->user?->signature_path)
                <img src="{{ storage_path('app/private/' . $signers['mengetahui']->user->signature_path) }}" alt="ttd">
            @endif
        </div>
        <div class="ttd-name">{{ $signers['mengetahui']?->user?->name ?? '________________________________' }}</div>
        <div class="ttd-date">Tanggal : {{ $signers['mengetahui']?->signed_at?->format('d/m/Y') ?? '' }}</div>
    </div>

    <div class="ttd-block">
        <div class="ttd-role">Disusun Oleh :</div>
        <div class="ttd-title">Ka./Ko. Unit {{ $unitName ? strtoupper($unitName) : '' }}</div>
        <div class="ttd-space">
            @if(($signers['disusun_oleh'] ?? null)?->user?->signature_path)
                <img src="{{ storage_path('app/private/' . $signers['disusun_oleh']->user->signature_path) }}" alt="ttd">
            @endif
        </div>
        <div class="ttd-name">{{ $signers['disusun_oleh']?->user?->name ?? '________________________________' }}</div>
        <div class="ttd-date">Tanggal : {{ $signers['disusun_oleh']?->signed_at?->format('d/m/Y') ?? '' }}</div>
    </div>

</div>
