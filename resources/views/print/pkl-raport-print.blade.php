<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Raport PKL - {{ $student?->full_name ?? 'Peserta Didik' }}</title>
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
            padding: 36px 44px;
            border: 1px solid #cbd5e1;
        }
        .kop {
            text-align: center;
            border-bottom: 3px double #111827;
            padding-bottom: 12px;
            margin-bottom: 20px;
        }
        .kop h1 {
            margin: 0;
            font-size: 18px;
            letter-spacing: 0.4px;
            text-transform: uppercase;
        }
        .kop p {
            margin: 3px 0 0;
            font-size: 12px;
            color: #1f2937;
        }
        .doc-title {
            text-align: center;
            font-size: 14px;
            font-weight: 700;
            text-transform: uppercase;
            margin: 0 0 18px;
            text-decoration: underline;
        }
        .meta-table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 18px;
        }
        .meta-table td {
            padding: 3px 4px;
            vertical-align: top;
        }
        .meta-label {
            width: 210px;
            color: #111827;
        }
        .meta-colon {
            width: 14px;
            text-align: center;
        }
        .date-inline {
            display: inline-flex;
            flex-wrap: wrap;
            gap: 24px;
        }
        .table-wrap {
            width: 100%;
            overflow-x: auto;
            margin-bottom: 18px;
        }
        .score-table {
            width: 100%;
            border-collapse: collapse;
        }
        .score-table th,
        .score-table td {
            border: 1px solid #111827;
            padding: 8px 10px;
            vertical-align: top;
        }
        .score-table th {
            background: #f8fafc;
            text-align: center;
            font-weight: 700;
            color: #111827;
        }
        .tp-cell {
            display: flex;
            gap: 8px;
            align-items: flex-start;
        }
        .tp-num {
            min-width: 18px;
            font-weight: 600;
        }
        .text-center {
            text-align: center;
        }
        .score-val {
            font-weight: 600;
            vertical-align: middle !important;
        }
        .summary-row td {
            background: #f8fafc;
            font-weight: 700;
        }
        .score-legend {
            margin: -6px 0 18px;
            font-size: 12px;
            page-break-inside: avoid;
        }
        .score-legend-table {
            width: 100%;
            border-collapse: collapse;
        }
        .score-legend-table th,
        .score-legend-table td {
            border: 1px solid #111827;
            padding: 6px 10px;
            vertical-align: top;
        }
        .score-legend-table th {
            background: #f8fafc;
            font-weight: 700;
            text-align: center;
        }
        .tp-predicate {
            display: block;
            font-size: 11px;
            font-weight: 700;
            color: #111827;
            margin-top: 2px;
        }
        .notes-section {
            margin-bottom: 20px;
            page-break-inside: avoid;
        }
        .notes-box {
            border: 1px solid #111827;
            padding: 10px 14px;
            min-height: 92px;
            background: #ffffff;
        }
        .notes-title {
            margin: 0 0 6px;
            font-weight: 600;
        }
        .notes-body {
            margin: 0;
            white-space: pre-line;
        }
        .notes-caption {
            margin: 6px 0 0;
            text-align: center;
            font-size: 12px;
            color: #1f2937;
        }
        .attendance-table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 24px;
        }
        .attendance-table th,
        .attendance-table td {
            border: 1px solid #111827;
            padding: 6px 10px;
        }
        .attendance-table th {
            background: #f8fafc;
            font-weight: 700;
        }
        .signatures {
            display: flex;
            justify-content: space-between;
            gap: 24px;
            margin-top: 28px;
            page-break-inside: avoid;
        }
        .sig-col {
            width: 45%;
            text-align: center;
        }
        .sig-col p {
            margin: 0;
        }
        .sig-space {
            height: 68px;
        }
        .sig-name {
            font-weight: 700;
            text-decoration: underline;
        }
        .sig-sub {
            margin-top: 2px !important;
            font-size: 12px;
            color: #1f2937;
        }
        @media (max-width: 640px) {
            .sheet {
                padding: 20px 16px;
            }
            .meta-label {
                width: 145px;
            }
            .signatures {
                flex-direction: column;
                align-items: center;
            }
            .sig-col {
                width: 100%;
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
                padding: 0;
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
        <div class="kop">
            <h1>SMK NEGERI 1 BANTUL</h1>
            <p>Jl. Parangtritis KM 11, Sabdodadi, Bantul, Daerah Istimewa Yogyakarta</p>
            <p>Daftar Nilai dan Laporan Hasil Belajar Praktik Kerja Lapangan (PKL)</p>
        </div>

        <h2 class="doc-title">Raport Praktik Kerja Lapangan (PKL)</h2>

        <table class="meta-table">
            <tr>
                <td class="meta-label">Nama Peserta Didik</td>
                <td class="meta-colon">:</td>
                <td>{{ $student?->full_name ?? '-' }}</td>
            </tr>
            <tr>
                <td class="meta-label">NISN</td>
                <td class="meta-colon">:</td>
                <td>{{ $student?->identity_number ?? $student?->username ?? '-' }}</td>
            </tr>
            <tr>
                <td class="meta-label">Kelas</td>
                <td class="meta-colon">:</td>
                <td>{{ $student?->classroom?->name ?? '-' }}</td>
            </tr>
            <tr>
                <td class="meta-label">Program Keahlian</td>
                <td class="meta-colon">:</td>
                <td>{{ $programKeahlian }}</td>
            </tr>
            <tr>
                <td class="meta-label">Konsentrasi Keahlian</td>
                <td class="meta-colon">:</td>
                <td>{{ $konsentrasiKeahlian }}</td>
            </tr>
            <tr>
                <td class="meta-label">Tempat PKL</td>
                <td class="meta-colon">:</td>
                <td>{{ $dudi?->name ?? '-' }}</td>
            </tr>
            <tr>
                <td class="meta-label">Tanggal PKL</td>
                <td class="meta-colon">:</td>
                <td>
                    <span class="date-inline">
                        <span>Mulai: {{ $pklStartDate ? $pklStartDate->locale('id')->translatedFormat('d F Y') : '-' }}</span>
                        <span>Selesai: {{ $pklEndDate ? $pklEndDate->locale('id')->translatedFormat('d F Y') : '-' }}</span>
                    </span>
                </td>
            </tr>
            <tr>
                <td class="meta-label">Nama Instruktur</td>
                <td class="meta-colon">:</td>
                <td>{{ $instructorName }}</td>
            </tr>
            <tr>
                <td class="meta-label">Nama Pembimbing</td>
                <td class="meta-colon">:</td>
                <td>{{ $placement?->supervisorTeacher?->full_name ?? '-' }}</td>
            </tr>
        </table>

        <div class="table-wrap">
            <table class="score-table">
                <thead>
                    <tr>
                        <th style="width: 48%;">Tujuan Pembelajaran</th>
                        <th style="width: 12%;">Skor</th>
                        <th style="width: 40%;">Deskripsi</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($learningObjectives as $objective)
                        <tr>
                            <td>
                                <div class="tp-cell">
                                    <span class="tp-num">{{ $objective['number'] }}.</span>
                                    <span>{{ $objective['title'] }}</span>
                                </div>
                            </td>
                            <td class="text-center score-val">
                                {{ $objective['score'] }}
                                <span class="tp-predicate">{{ $objective['predicate'] ?? \App\Models\PklAssessment::resolvePredicate((float) $objective['score']) }}</span>
                            </td>
                            <td>{!! \App\Models\PklAssessment::formatDescriptionHtml($objective['description'] !== '' ? $objective['description'] : \App\Models\PklAssessment::resolveDefaultObjectiveDescription($objective['number'], (float) $objective['score'])) !!}</td>
                        </tr>
                    @endforeach
                    <tr class="summary-row">
                        <td>Rata-Rata Nilai Akhir PKL</td>
                        <td class="text-center">{{ number_format((float) $assessment->final_score, 2) }}</td>
                        <td>Predikat: {{ \App\Models\PklAssessment::resolvePredicate((float) $assessment->final_score) }}</td>
                    </tr>
                </tbody>
            </table>
        </div>

        <section class="score-legend" aria-label="Konversi Nilai dan Kriteria Kompetensi PKL">
            <table class="score-legend-table">
                <thead>
                    <tr>
                        <th style="width: 22%;">Kesimpulan</th>
                        <th style="width: 62%;">Kriteria</th>
                        <th style="width: 16%;">Konversi Nilai</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($scoreRanges ?? \App\Models\PklAssessment::SCORE_RANGES as $item)
                        <tr>
                            <td style="font-weight: 700;">{{ $item['label'] }}</td>
                            <td>{{ $item['criteria'] }}</td>
                            <td class="text-center" style="font-weight: 600;">{{ $item['range'] }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </section>

        <section class="notes-section" aria-label="Catatan dari Pembimbing Dunia Kerja">
            <div class="notes-box">
                <p class="notes-title">Catatan:</p>
                <p class="notes-body">{{ $assessment->industry_notes ?: '-' }}</p>
            </div>
            <p class="notes-caption">Kolom Catatan dari Pembimbing Dunia Kerja</p>
        </section>

        <div class="table-wrap">
            <table class="attendance-table">
                <thead>
                    <tr>
                        <th colspan="5" style="text-align: left;">Rekapitulasi Kehadiran &amp; Ketidakhadiran PKL</th>
                    </tr>
                    <tr>
                        <th class="text-center">Hadir</th>
                        <th class="text-center">Sakit</th>
                        <th class="text-center">Izin</th>
                        <th class="text-center">Tanpa Keterangan</th>
                        <th class="text-center">Total Tercatat</th>
                    </tr>
                </thead>
                <tbody>
                    <tr>
                        <td class="text-center">{{ $attendanceSummary['hadir'] }} hari</td>
                        <td class="text-center">{{ $attendanceSummary['sakit'] }} hari</td>
                        <td class="text-center">{{ $attendanceSummary['izin'] }} hari</td>
                        <td class="text-center">{{ $attendanceSummary['alpa'] ?? 0 }} hari</td>
                        <td class="text-center" style="font-weight: 700;">{{ $attendanceSummary['total'] }} hari</td>
                    </tr>
                </tbody>
            </table>
        </div>

        <div class="signatures">
            <div class="sig-col">
                <p>Mengetahui,<br>Guru Pembimbing</p>
                <div class="sig-space"></div>
                <p class="sig-name">{{ $placement?->supervisorTeacher?->full_name ?? '........................................' }}</p>
            </div>
            <div class="sig-col">
                <p>Bantul, {{ ($assessment->assessed_at ?? now('Asia/Jakarta'))->locale('id')->translatedFormat('d F Y') }}<br>Instruktur / Pembimbing Dunia Kerja</p>
                <div class="sig-space"></div>
                <p class="sig-name">{{ $instructorName !== '-' ? $instructorName : '........................................' }}</p>
                @if ($dudi?->name)
                    <p class="sig-sub">{{ $dudi->name }}</p>
                @endif
            </div>
        </div>
    </main>
</body>
</html>
