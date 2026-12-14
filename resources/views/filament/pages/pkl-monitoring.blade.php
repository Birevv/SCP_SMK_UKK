<x-filament-panels::page>
    <style>
        .scp-pct-info {
            background: #eff6ff;
            color: #1e40af;
            border: 1px solid #bfdbfe;
        }
        .dark .scp-pct-info {
            background: rgba(30, 64, 175, 0.28);
            color: #bfdbfe;
            border-color: rgba(96, 165, 250, 0.35);
        }
        .scp-pct-warning {
            background: #fffbeb;
            color: #92400e;
            border: 1px solid #fde68a;
        }
        .dark .scp-pct-warning {
            background: rgba(146, 64, 14, 0.28);
            color: #fde68a;
            border-color: rgba(251, 191, 36, 0.35);
        }
    </style>
    @php
        $monitoring = $this->monitoringData;
        $stats = $monitoring['stats'];
        $rows = $monitoring['rows'];
        $dateLabel = $monitoring['date_label'];
    @endphp

    <div class="space-y-6" wire:poll.15s>
        {{-- 1. Filter Bar (Native Filament Form 4 Kolom) --}}
        <x-filament::section>
            <form wire:submit.prevent="$refresh" class="space-y-3">
                {{ $this->form }}
            </form>
        </x-filament::section>

        {{-- 2. KPI Summary Cards (Konsisten dengan Design System SCP) --}}
        <div class="scp-kpi-grid">
            <div class="scp-kpi-card">
                <div class="scp-kpi-header">
                    <span class="scp-kpi-title">Total Siswa Bimbingan</span>
                    <div class="scp-kpi-icon scp-kpi-icon-blue">
                        <x-filament::icon icon="heroicon-m-user-group" class="h-4 w-4" />
                    </div>
                </div>
                <div>
                    <div class="scp-kpi-val">
                        {{ $stats['total'] }} <span style="font-size: 0.8125rem; font-weight: 500; color: #64748b;">siswa</span>
                    </div>
                    <div class="scp-kpi-sub">
                        <span>Penempatan PKL aktif</span>
                    </div>
                </div>
            </div>

            <div class="scp-kpi-card">
                <div class="scp-kpi-header">
                    <span class="scp-kpi-title">Sudah Isi Jurnal</span>
                    <div class="scp-kpi-icon scp-kpi-icon-emerald">
                        <x-filament::icon icon="heroicon-m-check-circle" class="h-4 w-4" />
                    </div>
                </div>
                <div>
                    <div class="scp-kpi-val scp-text-emerald">
                        {{ $stats['filled'] }} <span style="font-size: 0.8125rem; font-weight: 500; color: #64748b;">siswa</span>
                    </div>
                    <div class="scp-kpi-sub">
                        <span>{{ $dateLabel }}</span>
                    </div>
                </div>
            </div>

            <div class="scp-kpi-card">
                <div class="scp-kpi-header">
                    <span class="scp-kpi-title">Belum Isi Jurnal</span>
                    <div class="scp-kpi-icon scp-kpi-icon-rose">
                        <x-filament::icon icon="heroicon-m-clock" class="h-4 w-4" />
                    </div>
                </div>
                <div>
                    <div class="scp-kpi-val {{ $stats['unfilled'] > 0 ? 'scp-text-rose' : '' }}">
                        {{ $stats['unfilled'] }} <span style="font-size: 0.8125rem; font-weight: 500; color: #64748b;">siswa</span>
                    </div>
                    <div class="scp-kpi-sub">
                        <span>Menunggu pengisian harian</span>
                    </div>
                </div>
            </div>

            <div class="scp-kpi-card">
                <div class="scp-kpi-header">
                    <span class="scp-kpi-title">Persentase Pengisian</span>
                    <div class="scp-kpi-icon scp-kpi-icon-purple">
                        <x-filament::icon icon="heroicon-m-chart-bar" class="h-4 w-4" />
                    </div>
                </div>
                <div>
                    <div class="scp-kpi-val {{ $stats['percentage'] >= 75 ? 'scp-text-emerald' : 'scp-text-amber' }}">
                        {{ $stats['percentage'] }}%
                    </div>
                    <div class="scp-kpi-sub">
                        <span>Kepatuhan jurnal harian</span>
                    </div>
                </div>
            </div>
        </div>

        {{-- 3. Tabel Monitoring Siswa PKL --}}
        @if (count($rows) > 0)
            <x-filament::section>
                {{-- Desktop / Tablet Table --}}
                <div class="hidden sm:block scp-report-table-box">
                    <table class="scp-report-table" style="width: 100%;">
                        <thead>
                            <tr>
                                <th style="width: 44px; text-align: center;">No</th>
                                <th>Siswa</th>
                                <th>Kelas</th>
                                <th>DUDI / Industri</th>
                                <th>Guru Pembimbing</th>
                                <th style="text-align: center;">Status Hari Ini</th>
                                <th style="text-align: center;">Mode Kerja</th>
                                <th style="text-align: center;">Total Jurnal</th>
                                <th style="text-align: right;">Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($rows as $index => $row)
                                <tr>
                                    <td style="text-align: center; color: #94a3b8; font-weight: 500;">{{ $index + 1 }}</td>
                                    <td style="font-weight: 600;">{{ $row['student_name'] }}</td>
                                    <td>{{ $row['classroom_name'] }}</td>
                                    <td>{{ $row['dudi_name'] }}</td>
                                    <td>{{ $row['supervisor_name'] }}</td>
                                    <td style="text-align: center; white-space: nowrap;">
                                        @php
                                            $badgeClass = match ($row['status_tone'] ?? ($row['has_filled'] ? 'success' : 'danger')) {
                                                'success' => 'scp-pct-success',
                                                'warning' => 'scp-pct-warning',
                                                'info' => 'scp-pct-info',
                                                default => 'scp-pct-danger',
                                            };
                                        @endphp
                                        <span class="scp-pct-badge {{ $badgeClass }}">
                                            {{ $row['status'] }}
                                        </span>
                                    </td>
                                    <td style="text-align: center; white-space: nowrap;">
                                        @if ($row['work_mode'])
                                            <span style="display: inline-block; padding: 2px 8px; border-radius: 6px; font-size: 0.75rem; font-weight: 600; background: rgba(59,130,246,0.12); color: #2563eb;">
                                                {{ $row['work_mode'] }}
                                            </span>
                                        @else
                                            <span style="color: #94a3b8;">-</span>
                                        @endif
                                    </td>
                                    <td style="text-align: center; font-weight: 600;">{{ $row['total_filled'] }}</td>
                                    <td style="text-align: right; white-space: nowrap;">
                                        @if ($row['journal_url'])
                                            <x-filament::button
                                                tag="a"
                                                href="{{ $row['journal_url'] }}"
                                                size="xs"
                                                color="primary"
                                                icon="heroicon-m-eye"
                                            >
                                                Detail
                                            </x-filament::button>
                                        @else
                                            <span style="color: #94a3b8; font-size: 0.75rem;">-</span>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                {{-- Mobile Card View --}}
                <div class="block sm:hidden space-y-2.5">
                    @foreach ($rows as $index => $row)
                        <div class="scp-mobile-card">
                            <div class="flex items-center justify-between gap-2">
                                <div class="flex items-center gap-2">
                                    <span class="text-xs font-bold text-gray-400">#{{ $index + 1 }}</span>
                                    <span class="font-semibold text-xs text-gray-900 dark:text-white">{{ $row['student_name'] }}</span>
                                </div>
                                @php
                                    $mobileBadgeClass = match ($row['status_tone'] ?? ($row['has_filled'] ? 'success' : 'danger')) {
                                        'success' => 'scp-pct-success',
                                        'warning' => 'scp-pct-warning',
                                        'info' => 'scp-pct-info',
                                        default => 'scp-pct-danger',
                                    };
                                @endphp
                                <span class="scp-pct-badge {{ $mobileBadgeClass }}">
                                    {{ $row['status'] }}
                                </span>
                            </div>
                            <div class="text-xs text-gray-500 mt-1">
                                {{ $row['classroom_name'] }} • {{ $row['dudi_name'] }}
                            </div>
                            <div class="flex items-center justify-between mt-2 pt-2 border-t border-gray-100 dark:border-gray-800">
                                <span class="text-xs text-gray-500">
                                    Mode: <strong>{{ $row['work_mode'] ?? '-' }}</strong> • Total: <strong>{{ $row['total_filled'] }}</strong> jurnal
                                </span>
                                @if ($row['journal_url'])
                                    <x-filament::button
                                        tag="a"
                                        href="{{ $row['journal_url'] }}"
                                        size="xs"
                                        color="primary"
                                    >
                                        Detail
                                    </x-filament::button>
                                @endif
                            </div>
                        </div>
                    @endforeach
                </div>
            </x-filament::section>
        @else
            <x-filament::section>
                <div class="text-center py-8 text-gray-500 dark:text-gray-400 text-sm">
                    <x-filament::icon icon="heroicon-o-clipboard-document-list" class="mx-auto h-10 w-10 text-gray-400 mb-2" />
                    <p class="font-medium text-gray-700 dark:text-gray-200">Belum ada data penempatan siswa PKL yang cocok dengan filter ini.</p>
                    <p class="text-xs text-gray-400 mt-1">Tambahkan atau import data penempatan PKL di menu <strong>Penempatan PKL</strong> terlebih dahulu.</p>
                </div>
            </x-filament::section>
        @endif
    </div>
</x-filament-panels::page>
