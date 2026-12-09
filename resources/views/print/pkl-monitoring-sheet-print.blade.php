<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Lembar Monitoring Pembimbing Sekolah - {{ $dudi->name }}</title>
    <style>
        * { box-sizing: border-box; }
        body {
            font-family: Arial, Helvetica, sans-serif;
            color: #111827;
            background: #f1f5f9;
            margin: 0;
            padding: 20px 16px 40px;
            font-size: 13px;
            line-height: 1.5;
        }
        .toolbar {
            max-width: 840px;
            margin: 0 auto 14px;
            display: flex;
            justify-content: flex-end;
            gap: 8px;
        }
        .btn-print {
            background: #1e3a8a;
            color: #ffffff;
            border: 1px solid #1e3a8a;
            padding: 10px 18px;
            min-height: 44px;
            border-radius: 6px;
            cursor: pointer;
            font-weight: 600;
            font-size: 13px;
        }
        .btn-print:hover {
            background: #172554;
        }
        .btn-print:focus-visible {
            outline: 2px solid #1e3a8a;
            outline-offset: 2px;
        }
        .sheet {
            max-width: 840px;
            margin: 0 auto;
            background: #ffffff;
            padding: 40px 44px;
            border: 1px solid #cbd5e1;
        }
        .doc-title {
            text-align: center;
            font-size: 16px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.3px;
            margin: 0 0 24px;
        }
        .meta-table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 18px;
        }
        .meta-table td {
            padding: 4px 2px;
            vertical-align: top;
        }
        .meta-label {
            width: 110px;
            font-weight: 600;
        }
        .meta-colon {
            width: 16px;
            text-align: center;
        }
        .meta-value {
            border-bottom: 1px dotted #475569;
        }
        .table-wrap {
            width: 100%;
            overflow-x: auto;
        }
        .monitoring-table {
            width: 100%;
            border-collapse: collapse;
        }
        .monitoring-table th,
        .monitoring-table td {
            border: 1px solid #111827;
            padding: 8px 10px;
            vertical-align: top;
        }
        .monitoring-table th {
            background: #f8fafc;
            text-align: center;
            font-weight: 700;
            color: #111827;
        }
        .monitoring-table tbody tr {
            height: 54px;
        }
        .text-center {
            text-align: center;
        }
        .stage-tag {
            display: inline-block;
            font-weight: 700;
            font-size: 12px;
            margin-bottom: 2px;
            color: #1e3a8a;
        }
        .notes-text {
            margin: 0;
            white-space: pre-line;
        }
        @media (max-width: 640px) {
            .sheet {
                padding: 20px 16px;
            }
        }
        @media print {
            body {
                background: #ffffff;
                padding: 0;
            }
            .toolbar {
                display: none;
            }
            .sheet {
                border: none;
                padding: 12px 16px;
                max-width: none;
            }
            .table-wrap {
                overflow: visible;
            }
        }
    </style>
</head>
<body>
    <header class="toolbar">
        <button type="button" class="btn-print" onclick="window.print()">Cetak / Simpan PDF</button>
    </header>

    <main class="sheet">
        <h1 class="doc-title">LEMBAR MONITORING PEMBIMBING SEKOLAH</h1>

        <table class="meta-table">
            <tr>
                <td class="meta-label">Tempat</td>
                <td class="meta-colon">:</td>
                <td class="meta-value">{{ $dudi->name }}@if($dudi->address) ({{ $dudi->address }})@endif</td>
            </tr>
            <tr>
                <td class="meta-label">Periode</td>
                <td class="meta-colon">:</td>
                <td class="meta-value">{{ $periodLabel }}</td>
            </tr>
        </table>

        <div class="table-wrap">
            <table class="monitoring-table">
                <thead>
                    <tr>
                        <th style="width: 7%;">No.</th>
                        <th style="width: 17%;">Tanggal</th>
                        <th style="width: 24%;">Nama Pembimbing</th>
                        <th style="width: 36%;">Keterangan</th>
                        <th style="width: 16%;">Tanda-tangan</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($reports as $index => $report)
                        <tr>
                            <td class="text-center">{{ $index + 1 }}</td>
                            <td class="text-center">{{ $report->date?->locale('id')->translatedFormat('d M Y') ?? '-' }}</td>
                            <td>{{ $report->teacher?->full_name ?? '-' }}</td>
                            <td>
                                <div class="stage-tag">[{{ $report->stage }}]</div>
                                <p class="notes-text">{{ $report->notes }}</p>
                            </td>
                            <td></td>
                        </tr>
                    @endforeach

                    @for ($i = $reports->count(); $i < $minRows; $i++)
                        <tr>
                            <td class="text-center"></td>
                            <td></td>
                            <td></td>
                            <td></td>
                            <td></td>
                        </tr>
                    @endfor
                </tbody>
            </table>
        </div>
    </main>
</body>
</html>
