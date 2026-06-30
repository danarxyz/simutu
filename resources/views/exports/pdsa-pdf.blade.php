<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Dokumen PDSA</title>
    <style>
        body {
            font-family: Arial, sans-serif;
            font-size: 12pt;
            color: #000;
            margin: 0;
            padding: 0;
        }
        .page-break {
            page-break-after: always;
        }
        .header {
            text-align: center;
            margin-bottom: 20px;
            border-bottom: 2px solid #000;
            padding-bottom: 10px;
        }
        .header h1 {
            margin: 0;
            font-size: 16pt;
            text-transform: uppercase;
        }
        .header h2 {
            margin: 5px 0 0 0;
            font-size: 14pt;
            font-weight: normal;
        }
        table.meta {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 20px;
        }
        table.meta th, table.meta td {
            text-align: left;
            padding: 5px;
            vertical-align: top;
        }
        table.meta th {
            width: 25%;
            font-weight: bold;
        }
        table.content {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 30px;
        }
        table.content th, table.content td {
            border: 1px solid #000;
            padding: 10px;
            text-align: left;
            vertical-align: top;
        }
        table.content th {
            background-color: #f0f0f0;
            width: 15%;
            text-align: center;
        }
        .signatures {
            width: 100%;
            margin-top: 50px;
        }
        .signatures td {
            width: 50%;
            text-align: center;
            vertical-align: bottom;
            padding-top: 50px;
        }
        .signatures .name {
            font-weight: bold;
            text-decoration: underline;
        }
        .watermark {
            color: #666;
            font-size: 10pt;
            text-align: right;
            margin-top: 20px;
        }
        /* Handle newlines in description */
        .text-pre {
            white-space: pre-wrap;
        }
    </style>
</head>
<body>
    @foreach($records as $index => $record)
        <div class="header">
            <h1>DOKUMEN SIKLUS PDSA (PLAN-DO-STUDY-ACT)</h1>
            <h2>PENINGKATAN MUTU DAN KESELAMATAN PASIEN (PMKP)</h2>
        </div>

        <table class="meta">
            <tr>
                <th>Unit / Instalasi</th>
                <td>: {{ $record->mapping->unit->name ?? '-' }}</td>
            </tr>
            <tr>
                <th>Periode Penilaian</th>
                <td>: Triwulan {{ $record->trigger_quarter }} Tahun {{ $record->trigger_year_start }}</td>
            </tr>
            <tr>
                <th>Judul Indikator</th>
                <td>: {{ $record->mapping->bookIndicator->indicator->judul_indikator ?? '-' }}</td>
            </tr>
        </table>

        <table class="content">
            <tr>
                <th>PLAN<br><small>(Rencana)</small></th>
                <td class="text-pre">{{ $record->plan ?? '-' }}</td>
            </tr>
            <tr>
                <th>DO<br><small>(Pelaksanaan)</small></th>
                <td class="text-pre">{{ $record->do_description ?? '-' }}</td>
            </tr>
            <tr>
                <th>STUDY<br><small>(Pembelajaran)</small></th>
                <td class="text-pre">{{ $record->study ?? '-' }}</td>
            </tr>
            <tr>
                <th>ACT<br><small>(Tindak Lanjut)</small></th>
                <td class="text-pre">{{ $record->action_taken ?? '-' }}</td>
            </tr>
        </table>

        <table class="signatures">
            <tr>
                <td>
                    Mengetahui,<br>
                    Kepala Unit / Kepala Ruangan
                    <br><br><br><br><br>
                    <div class="name">( ........................................ )</div>
                </td>
                <td>
                    Disetujui Oleh,<br>
                    Ketua Komite Mutu
                    <br><br><br><br><br>
                    @if($signer)
                        <div class="name">{{ $signer->name }}</div>
                        @if($signer->nip ?? null)
                            <div>NIP. {{ $signer->nip }}</div>
                        @endif
                    @else
                        <div class="name">( ........................................ )</div>
                    @endif
                </td>
            </tr>
        </table>

        <div class="watermark">
            Dicetak otomatis dari Sistem SIMUTU pada {{ $generatedAt }}
        </div>

        @if(!$loop->last)
            <div class="page-break"></div>
        @endif
    @endforeach
</body>
</html>