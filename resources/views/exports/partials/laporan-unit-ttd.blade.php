@php
    // Urutan kotak dari kiri: Mengetahui, Verifikator, Disetujui oleh, Disusun oleh.
    // Keempatnya selalu dicetak, termasuk ketika penanda tangannya belum ditunjuk:
    // kotak kosong masih bisa ditandatangani di atas kertas, sedangkan kotak yang
    // hilang membuat laporan tidak sah tanpa sebab yang terlihat.
    $kotak = [
        ['slot' => 'mengetahui', 'peran' => 'Mengetahui', 'jabatan' => 'Direktur'],
        ['slot' => 'verifikasi', 'peran' => 'Verifikator', 'jabatan' => 'Ketua Komite Mutu'],
        ['slot' => 'disetujui', 'peran' => 'Disetujui oleh', 'jabatan' => 'Atasan Langsung'],
        ['slot' => 'disusun_oleh', 'peran' => 'Disusun oleh', 'jabatan' => 'Ka./Ko. Unit '.strtoupper($unitName ?? '')],
    ];
@endphp

<div class="ttd-row">
    @foreach ($kotak as $k)
        @php $signer = $signers[$k['slot']] ?? null; @endphp
        <div class="ttd-block">
            <div class="ttd-role">{{ $k['peran'] }} :</div>
            <div class="ttd-title">{{ $signer?->label_jabatan ?: $k['jabatan'] }}</div>
            <div class="ttd-space">
                @if (! empty($signer?->signature_data_uri))
                    <img src="{{ $signer->signature_data_uri }}" alt="ttd">
                @endif
            </div>
            <div class="ttd-name">{{ $signer?->user?->name ?? '________________________________' }}</div>
        </div>
    @endforeach
</div>
