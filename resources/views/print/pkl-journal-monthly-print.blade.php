<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Jurnal PKL Bulanan — {{ $student->full_name }} ({{ $monthLabel }})</title>
    <style>
        * { box-sizing: border-box; }
        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            color: #111827;
            background: #f3f4f6;
            margin: 0;
            padding: 20px;
            font-size: 12.5px;
            line-height: 1.45;
        }
        .toolbar {
            max-width: 900px;
            margin: 0 auto 14px;
            display: flex;
            justify-content: flex-end;
            gap: 8px;
        }
        .btn {
            background: #1d4ed8;
            color: #fff;
            border: none;
            padding: 8px 16px;
            border-radius: 6px;
            cursor: pointer;
            font-weight: 600;
            font-size: 13px;
            text-decoration: none;
        }
        .btn-green { background: #059669; }
        .sheet {
            max-width: 900px;
            margin: 0 auto;
            background: #ffffff;
            padding: 32px 38px;
            border-radius: 8px;
            box-shadow: 0 4px 20px rgba(0,0,0,0.08);
        }
        .kop {
            text-align: center;
            border-bottom: 3px double #111827;
            padding-bottom: 10px;
            margin-bottom: 18px;
        }
        .kop h1 { margin: 0; font-size: 17px; }
        .kop p { margin: 2px 0 0; font-size: 12px; color: #374151; }
        .meta { width: 100%; border-collapse: collapse; margin-bottom: 14px; }
        .meta td { padding: 3px 6px; vertical-align: top; }
        .meta-lbl { width: 140px; font-weight: 600; color: #374151; }
        .recap-grid {
            display: flex;
            gap: 10px;
            margin-bottom: 16px;
            flex-wrap: wrap;
        }
        .recap-pill {
            border: 1px solid #d1d5db;
            border-radius: 6px;
            padding: 6px 12px;
            background: #f9fafb;
            font-size: 12px;
        }
        table.data { width: 100%; border-collapse: collapse; margin-bottom: 20px; }
        table.data th, table.data td {
            border: 1px solid #374151;
            padding: 6px 8px;
            vertical-align: top;
        }
        table.data th { background: #f3f4f6; text-align: left; font-weight: 700; }
        .text-center { text-align: center; }
        .signatures {
            display: flex;
            justify-content: space-between;
            margin-top: 28px;
            page-break-inside: avoid;
        }
        .sig-col { width: 42%; text-align: center; }
        .sig-space { height: 68px; }
        .sig-name { font-weight: 700; text-decoration: underline; }
        @media print {
            body { background: #fff; padding: 0; }
            .toolbar { display: none; }
            .sheet { box-shadow: none; padding: 0; max-width: none; }
        }
    </style>
</head>
<body>
    <div class="toolbar">
        <a class="btn btn-green" href="{{ route('pkl-journals.export-monthly-excel', ['student_id' => $student->id, 'month' => $month, 'year' => $year]) }}">
            Unduh Excel (.xlsx)
        </a>
        <button class="btn" onclick="window.print()">Cetak / Simpan PDF</button>
    </div>

    <div class="sheet">
        <div class="kop">
            <h1>JURNAL KEGIATAN PRAKTIK KERJA LAPANGAN (PKL)</h1>
            <p>SMK NEGERI 1 BANTUL — PERIODE BULAN {{ strtoupper($monthLabel) }}</p>
        </div>

        <table class="meta">
            <tr>
                <td class="meta-lbl">Nama Siswa</td>
                <td>: {{ $student->full_name }}</td>
                <td class="meta-lbl">Instansi / DUDI</td>
                <td>: {{ $placement?->dudi?->name ?? $journals->first()?->resolved_workplace_name ?? '-' }}</td>
            </tr>
            <tr>
                <td class="meta-lbl">NIS / Username</td>
                <td>: {{ $student->identity_number ?? $student->username }}</td>
                <td class="meta-lbl">Guru Pembimbing</td>
                <td>: {{ $placement?->supervisorTeacher?->full_name ?? '-' }}</td>
            </tr>
            <tr>
                <td class="meta-lbl">Kelas</td>
                <td>: {{ $student->classroom?->name ?? '-' }}</td>
                <td class="meta-lbl">Pembimbing Industri</td>
                <td>: {{ $placement?->dudi?->contact_person ?? '-' }}</td>
            </tr>
        </table>

        <div class="recap-grid">
            <div class="recap-pill"><strong>Hadir:</strong> {{ $summary['hadir'] }} hari</div>
            <div class="recap-pill"><strong>Sakit:</strong> {{ $summary['sakit'] }} hari</div>
            <div class="recap-pill"><strong>Izin:</strong> {{ $summary['izin'] }} hari</div>
            @if (! empty($summary['libur']))
                <div class="recap-pill"><strong>Libur:</strong> {{ $summary['libur'] }} hari</div>
            @endif
            <div class="recap-pill"><strong>Total Jurnal:</strong> {{ $summary['total'] }} hari</div>
            <div class="recap-pill"><strong>Mode Kerja:</strong> WFO ({{ $summary['wfo'] }}) • WFA ({{ $summary['wfa'] }}) • WFC ({{ $summary['wfc'] }}) • WFH ({{ $summary['wfh'] }})</div>
        </div>

        <table class="data">
            <thead>
                <tr>
                    <th class="text-center" style="width: 36px;">No</th>
                    <th style="width: 110px;">Tanggal</th>
                    <th class="text-center" style="width: 68px;">Status</th>
                    <th class="text-center" style="width: 68px;">Mode</th>
                    <th>Uraian Kegiatan / Pekerjaan</th>
                    <th style="width: 150px;">Catatan</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($journals as $idx => $journal)
                    <tr>
                        <td class="text-center">{{ $idx + 1 }}</td>
                        <td>{{ $journal->date?->locale('id')->translatedFormat('d M Y') }}</td>
                        <td class="text-center">{{ $journal->status }}</td>
                        <td class="text-center">{{ $journal->work_mode ?? '-' }}</td>
                        <td>{{ $journal->activity_description ?: '-' }}</td>
                        <td>{{ $journal->notes ?? '-' }}</td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="6" class="text-center" style="padding: 18px; color: #6b7280;">
                            Belum ada data jurnal PKL pada bulan {{ $monthLabel }}.
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>

        <div class="signatures">
            <div class="sig-col">
                <p>Mengetahui,<br>Guru Pembimbing Sekolah</p>
                <div class="sig-space"></div>
                <p class="sig-name">{{ $placement?->supervisorTeacher?->full_name ?? '........................................' }}</p>
            </div>
            <div class="sig-col">
                <p>Bantul, {{ now('Asia/Jakarta')->locale('id')->translatedFormat('d F Y') }}<br>Pembimbing Industri</p>
                <div class="sig-space"></div>
                <p class="sig-name">{{ $placement?->dudi?->contact_person ?? '........................................' }}</p>
                <p style="margin: 2px 0 0; font-size: 11.5px;">{{ $placement?->dudi?->name ?? '' }}</p>
            </div>
        </div>
    </div>
</body>
</html>
