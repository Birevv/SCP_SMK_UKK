@php
    $ranges = \App\Models\PklAssessment::SCORE_RANGES;
@endphp

<style>
    .raport-range-wrap {
        width: 100%;
        overflow-x: auto;
        border: 1px solid #e2e8f0;
        border-radius: 10px;
        background: #ffffff;
    }
    .dark .raport-range-wrap {
        background: rgba(15, 23, 42, 0.55);
        border-color: rgba(148, 163, 184, 0.22);
    }
    .raport-range-table {
        width: 100%;
        border-collapse: collapse;
        font-size: 0.8125rem;
        line-height: 1.45;
        color: #111827;
    }
    .dark .raport-range-table {
        color: #f1f5f9;
    }
    .raport-range-table th,
    .raport-range-table td {
        padding: 10px 14px;
        border-bottom: 1px solid #e2e8f0;
        border-right: 1px solid #e2e8f0;
        vertical-align: top;
        text-align: left;
    }
    .dark .raport-range-table th,
    .dark .raport-range-table td {
        border-color: rgba(148, 163, 184, 0.2);
    }
    .raport-range-table th:last-child,
    .raport-range-table td:last-child {
        border-right: none;
    }
    .raport-range-table tbody tr:last-child td {
        border-bottom: none;
    }
    .raport-range-table thead th {
        background: #f8fafc;
        font-weight: 700;
        color: #0f172a;
        text-align: center;
    }
    .dark .raport-range-table thead th {
        background: rgba(30, 41, 59, 0.7);
        color: #f8fafc;
    }
    .raport-range-conclusion {
        font-weight: 600;
        color: #0f172a;
        white-space: nowrap;
        width: 19%;
    }
    .dark .raport-range-conclusion {
        color: #f8fafc;
    }
    .raport-range-criteria {
        color: #334155;
    }
    .dark .raport-range-criteria {
        color: #cbd5e1;
    }
    .raport-range-score {
        font-weight: 700;
        font-variant-numeric: tabular-nums;
        text-align: center !important;
        white-space: nowrap;
        width: 16%;
        color: #0f172a;
    }
    .dark .raport-range-score {
        color: #f8fafc;
    }
</style>

<div class="raport-range-wrap" role="region" aria-label="Panduan Konversi Nilai dan Kriteria Kompetensi PKL">
    <table class="raport-range-table">
        <thead>
            <tr>
                <th>Kesimpulan</th>
                <th>Kriteria</th>
                <th>Konversi Nilai</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($ranges as $item)
                <tr>
                    <td class="raport-range-conclusion">{{ $item['label'] }}</td>
                    <td class="raport-range-criteria">{{ $item['criteria'] }}</td>
                    <td class="raport-range-score">{{ $item['range'] }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
</div>
