<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Laporan Indikator Mutu RS</title>
<style>
    * { margin: 0; padding: 0; box-sizing: border-box; }
    body { font-family: 'Times New Roman', Times, serif; font-size: 10px; color: #1f2937; }

    .header { background: #1e3a5f; color: white; padding: 12px 16px; margin-bottom: 16px; }
    .header h1 { font-size: 14px; font-weight: bold; }
    .header p { font-size: 10px; opacity: 0.85; margin-top: 2px; }

    .meta { display: flex; gap: 24px; margin-bottom: 12px; font-size: 10px; }
    .meta-item { display: flex; flex-direction: column; }
    .meta-label { font-weight: bold; color: #6b7280; font-size: 9px; text-transform: uppercase; }
    .meta-value { color: #111827; margin-top: 1px; }

    table { width: 100%; border-collapse: collapse; margin-bottom: 16px; }
    th { background: #1e3a5f; color: white; padding: 6px 8px; text-align: left; font-size: 9px; font-weight: bold; }
    td { padding: 5px 8px; border-bottom: 1px solid #e5e7eb; font-size: 9px; }
    tr.rs-row { background: #f0f4ff; font-weight: bold; }
    tr.unit-row td:first-child { padding-left: 20px; color: #6b7280; }
    tr:nth-child(even) { background: #f9fafb; }
    tr.rs-row { background: #eff6ff !important; }

    .status-achieved { background: #d1fae5; color: #065f46; padding: 2px 6px; border-radius: 9999px; font-size: 8px; font-weight: bold; }
    .status-not-achieved { background: #fee2e2; color: #991b1b; padding: 2px 6px; border-radius: 9999px; font-size: 8px; font-weight: bold; }
    .null-val { color: #9ca3af; }

    .footer { margin-top: 24px; display: flex; justify-content: space-between; align-items: flex-end; }
    .footer-info { font-size: 8px; color: #9ca3af; }

    .signature-block { text-align: center; min-width: 160px; }
    .signature-block p { font-size: 9px; margin-bottom: 4px; }
    .signature-img { position: relative; height: 60px; display: flex; align-items: center; justify-content: center; }
    .signature-img img { max-height: 60px; max-width: 140px; mix-blend-mode: multiply; }
    .signature-name { font-weight: bold; font-size: 9px; border-top: 1px solid #374151; padding-top: 4px; margin-top: 4px; }
</style>
</head>
<body>

<div class="header">
    <h1>LAPORAN INDIKATOR MUTU RUMAH SAKIT</h1>
    <p>RS Prima Medika — SIMUTU</p>
</div>

<div class="meta">
    <div class="meta-item">
        <span class="meta-label">Periode</span>
        <span class="meta-value">{{ $periodeLabel }}</span>
    </div>
    <div class="meta-item">
        <span class="meta-label">Digenerate</span>
        <span class="meta-value">{{ $generatedAt }}</span>
    </div>
</div>

<table>
    <thead>
        <tr>
            <th style="width:60px">Kode</th>
            <th>Judul Indikator</th>
            <th style="width:60px">Target</th>
            @foreach($columns as $col)
            <th style="width:42px; text-align:center">{{ $col }}</th>
            @endforeach
            <th style="width:60px; text-align:center">Akumulasi</th>
            <th style="width:72px; text-align:center">Status</th>
        </tr>
    </thead>
    <tbody>
        @foreach($tableData as $row)
        @php
            $allMonths = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Ags', 'Sep', 'Okt', 'Nov', 'Des'];
        @endphp
        <tr class="rs-row">
            <td>{{ $row['kode'] }}</td>
            <td>{{ $row['judul'] }}</td>
            <td>{{ $row['target_label'] }}</td>
            @foreach($columns as $col)
            @php
                $mIdx = array_search($col, $allMonths) + 1;
                $val = $row['data_bulanan'][$mIdx]['capaian_persen'] ?? null;
            @endphp
            <td style="text-align:center">
                @if($val !== null)
                    {{ $row['data_bulanan'][$mIdx]['capaian_label'] ?? rtrim(rtrim(number_format($val, 2, '.', ''), '0'), '.').($row['satuan_suffix'] ?? '%') }}
                @else
                    <span class="null-val">-</span>
                @endif
            </td>
            @endforeach
            <td style="text-align:center">
                @if($row['akumulasi_capaian'] !== null)
                    {{ $row['akumulasi_label'] ?? rtrim(rtrim(number_format($row['akumulasi_capaian'], 2, '.', ''), '0'), '.').($row['satuan_suffix'] ?? '%') }}
                @else
                    <span class="null-val">-</span>
                @endif
            </td>
            <td style="text-align:center">
                @if($row['akumulasi_status'] === 'Tercapai')
                    <span class="status-achieved">Tercapai</span>
                @elseif($row['akumulasi_status'] === 'Tidak Tercapai')
                    <span class="status-not-achieved">Tidak Tercapai</span>
                @else
                    <span class="null-val">-</span>
                @endif
            </td>
        </tr>
        @foreach($row['units'] ?? [] as $unit)
        <tr class="unit-row">
            <td></td>
            <td>└ {{ $unit['unit_name'] }}</td>
            <td></td>
            @foreach($columns as $col)
            @php
                $mIdx = array_search($col, $allMonths) + 1;
                $uVal = $unit['data_bulanan'][$mIdx]['capaian_persen'] ?? null;
            @endphp
            <td style="text-align:center">
                @if($uVal !== null)
                    {{ $unit['data_bulanan'][$mIdx]['capaian_label'] ?? rtrim(rtrim(number_format($uVal, 2, '.', ''), '0'), '.').($unit['satuan_suffix'] ?? '%') }}
                @else
                    <span class="null-val">-</span>
                @endif
            </td>
            @endforeach
            <td style="text-align:center">
                @if($unit['akumulasi_capaian'] !== null)
                    {{ $unit['akumulasi_label'] ?? rtrim(rtrim(number_format($unit['akumulasi_capaian'], 2, '.', ''), '0'), '.').($unit['satuan_suffix'] ?? '%') }}
                @else
                    <span class="null-val">-</span>
                @endif
            </td>
            <td style="text-align:center">
                @if($unit['akumulasi_status'] === 'Tercapai')
                    <span class="status-achieved">Tercapai</span>
                @elseif($unit['akumulasi_status'] === 'Tidak Tercapai')
                    <span class="status-not-achieved">Tidak Tercapai</span>
                @else
                    <span class="null-val">-</span>
                @endif
            </td>
        </tr>
        @endforeach
        @endforeach
    </tbody>
</table>

<div class="footer">
    <div class="footer-info">
        <p>Digenerate oleh SIMUTU — Sistem Indikator Mutu RS Prima Medika</p>
        <p>{{ $generatedAt }}</p>
    </div>

    @php $verifikasi = $signers['verifikasi'] ?? null; $mengetahui = $signers['mengetahui'] ?? null; @endphp
    <div class="signature-block">
        <p>{{ $verifikasi?->label_jabatan ?? 'Ka. Komite Mutu' }},</p>
        <div class="signature-img">
            @if(!empty($verifikasi?->signature_data_uri))
            <img src="{{ $verifikasi->signature_data_uri }}" alt="ttd">
            @endif
        </div>
        <div class="signature-name">{{ $verifikasi?->user?->name ?? '____________________' }}</div>
        <p style="font-size:8px;margin-top:2px;">{{ $verifikasi?->signed_at?->format('d/m/Y') ?? '' }}</p>
    </div>
    <div class="signature-block">
        <p>{{ $mengetahui?->label_jabatan ?? 'Kabid Yanmed' }},</p>
        <div class="signature-img">
            @if(!empty($mengetahui?->signature_data_uri))
            <img src="{{ $mengetahui->signature_data_uri }}" alt="ttd">
            @endif
        </div>
        <div class="signature-name">{{ $mengetahui?->user?->name ?? '____________________' }}</div>
        <p style="font-size:8px;margin-top:2px;">{{ $mengetahui?->signed_at?->format('d/m/Y') ?? '' }}</p>
    </div>
</div>

</body>
</html>
