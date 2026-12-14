<x-filament-widgets::widget>
    <style>
        .dudi-widget-header {
            display: flex;
            align-items: center;
            justify-content: space-between;
            flex-wrap: wrap;
            gap: 12px;
            margin-bottom: 16px;
        }
        .dudi-widget-title {
            font-size: 1rem;
            font-weight: 700;
            color: #0f172a;
            margin: 0;
        }
        .dark .dudi-widget-title {
            color: #f8fafc;
        }
        .dudi-widget-sub {
            font-size: 0.8125rem;
            color: #64748b;
            margin: 2px 0 0;
        }
        .dark .dudi-widget-sub {
            color: #94a3b8;
        }
        .dudi-widget-actions {
            display: flex;
            flex-wrap: wrap;
            gap: 8px;
        }
        .dudi-btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 6px;
            min-height: 40px;
            padding: 8px 14px;
            border-radius: 8px;
            font-size: 0.8125rem;
            font-weight: 600;
            text-decoration: none;
            transition: background-color 0.15s ease;
        }
        .dudi-btn-primary {
            background: #1e3a8a;
            color: #ffffff;
            border: 1px solid #1e3a8a;
        }
        .dudi-btn-primary:hover {
            background: #172554;
        }
        .dudi-btn-secondary {
            background: #ffffff;
            color: #1e293b;
            border: 1px solid #cbd5e1;
        }
        .dudi-btn-secondary:hover {
            background: #f8fafc;
        }
        .dark .dudi-btn-secondary {
            background: rgba(30, 41, 59, 0.7);
            color: #f1f5f9;
            border-color: rgba(148, 163, 184, 0.3);
        }
        .dark .dudi-btn-secondary:hover {
            background: rgba(30, 41, 59, 0.95);
        }
        .dudi-table-wrap {
            overflow-x: auto;
            border: 1px solid #e2e8f0;
            border-radius: 10px;
        }
        .dark .dudi-table-wrap {
            border-color: rgba(148, 163, 184, 0.2);
        }
        .dudi-table {
            width: 100%;
            border-collapse: collapse;
            font-size: 0.875rem;
        }
        .dudi-table th {
            text-align: left;
            padding: 10px 14px;
            font-size: 0.75rem;
            font-weight: 600;
            color: #475569;
            background: #f8fafc;
            border-bottom: 1px solid #e2e8f0;
            white-space: nowrap;
        }
        .dark .dudi-table th {
            background: rgba(30, 41, 59, 0.65);
            color: #cbd5e1;
            border-bottom-color: rgba(148, 163, 184, 0.2);
        }
        .dudi-table td {
            padding: 12px 14px;
            border-bottom: 1px solid #f1f5f9;
            color: #0f172a;
            vertical-align: middle;
        }
        .dark .dudi-table td {
            border-bottom-color: rgba(148, 163, 184, 0.12);
            color: #f1f5f9;
        }
        .dudi-table tbody tr:last-child td {
            border-bottom: none;
        }
        .dudi-badge {
            display: inline-flex;
            align-items: center;
            padding: 3px 9px;
            border-radius: 6px;
            font-size: 0.75rem;
            font-weight: 600;
            white-space: nowrap;
        }
        .dudi-badge-success { background: #ecfdf5; color: #065f46; }
        .dudi-badge-warning { background: #fffbeb; color: #92400e; }
        .dudi-badge-info { background: #eff6ff; color: #1e40af; }
        .dudi-badge-gray { background: #f1f5f9; color: #475569; }
        .dark .dudi-badge-success { background: rgba(6, 95, 70, 0.35); color: #a7f3d0; }
        .dark .dudi-badge-warning { background: rgba(146, 64, 14, 0.35); color: #fde68a; }
        .dark .dudi-badge-info { background: rgba(30, 64, 175, 0.35); color: #bfdbfe; }
        .dark .dudi-badge-gray { background: rgba(51, 65, 85, 0.55); color: #cbd5e1; }
        .dudi-empty {
            padding: 24px;
            text-align: center;
            color: #64748b;
            font-size: 0.875rem;
            border: 1px dashed #cbd5e1;
            border-radius: 10px;
        }
        .dark .dudi-empty {
            color: #94a3b8;
            border-color: rgba(148, 163, 184, 0.25);
        }
    </style>

    <x-filament::section>
        <div wire:poll.15s>
        <div class="dudi-widget-header">
            <div>
                <h2 class="dudi-widget-title">
                    Daftar Peserta Didik PKL
                    @if ($dudis->count() === 1)
                        ({{ $dudis->first()->name }})
                    @endif
                </h2>
                <p class="dudi-widget-sub">
                    Pantau kehadiran jurnal harian dan status penilaian Raport PKL peserta didik di instansi Anda.
                </p>
            </div>

            <div class="dudi-widget-actions">
                <a href="{{ $journalsUrl }}" class="dudi-btn dudi-btn-secondary">
                    Validasi Jurnal PKL
                </a>
                <a href="{{ $raportCreateUrl }}" class="dudi-btn dudi-btn-primary">
                    Input Raport PKL
                </a>
            </div>
        </div>

        @if (count($rows) > 0)
            <div class="dudi-table-wrap">
                <table class="dudi-table">
                    <thead>
                        <tr>
                            <th>Peserta Didik</th>
                            <th>Kelas</th>
                            <th>Guru Pembimbing</th>
                            <th>Periode PKL</th>
                            <th>Jurnal Hari Ini</th>
                            <th>Raport PKL</th>
                            <th style="text-align: right;">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($rows as $row)
                            <tr>
                                <td>
                                    <div style="font-weight: 600;">{{ $row['student_name'] }}</div>
                                    <div style="font-size: 0.75rem; color: #64748b;">NISN: {{ $row['nisn'] }}</div>
                                </td>
                                <td>
                                    <span class="dudi-badge dudi-badge-info">{{ $row['classroom_name'] }}</span>
                                </td>
                                <td>{{ $row['supervisor_name'] }}</td>
                                <td style="white-space: nowrap;">{{ $row['period_text'] }}</td>
                                <td>
                                    @php
                                        $journalBadgeClass = match ($row['today_status']) {
                                            'Hadir', 'PKL Selesai' => 'dudi-badge-success',
                                            'Sakit', 'Izin', 'Opsional' => 'dudi-badge-warning',
                                            'Belum Dimulai', 'Libur' => 'dudi-badge-info',
                                            default => 'dudi-badge-gray',
                                        };
                                    @endphp
                                    <span class="dudi-badge {{ $journalBadgeClass }}">{{ $row['today_status'] }}</span>
                                </td>
                                <td>
                                    @if ($row['assessment_id'])
                                        <span class="dudi-badge dudi-badge-success">
                                            {{ number_format((float) $row['final_score'], 1) }} ({{ $row['predicate'] }})
                                        </span>
                                    @else
                                        <span class="dudi-badge dudi-badge-gray">Belum Dinilai</span>
                                    @endif
                                </td>
                                <td style="text-align: right; white-space: nowrap;">
                                    @if ($row['print_url'])
                                        <a href="{{ $row['print_url'] }}" target="_blank" rel="noopener" class="dudi-btn dudi-btn-secondary" style="min-height: 34px; padding: 5px 10px;">
                                            Cetak Raport
                                        </a>
                                    @else
                                        <a href="{{ $row['grade_url'] ?? $raportCreateUrl }}" class="dudi-btn dudi-btn-secondary" style="min-height: 34px; padding: 5px 10px;">
                                            Nilai
                                        </a>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @else
            <div class="dudi-empty">
                Belum ada peserta didik yang ditempatkan di instansi DUDI Anda.
            </div>
        @endif
        </div>
    </x-filament::section>
</x-filament-widgets::widget>
