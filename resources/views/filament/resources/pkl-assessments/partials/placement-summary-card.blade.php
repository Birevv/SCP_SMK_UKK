@php
    $placementId = $get('pkl_placement_id');
    $placement = \App\Filament\Resources\PklAssessments\PklAssessmentResource::resolvePlacementForForm($placementId);
    $student = $placement?->student;
    $major = $student?->classroom?->major;
    $dudi = $placement?->dudi;
    $supervisor = $placement?->supervisorTeacher;

    $pklService = app(\App\Services\PklService::class);
    $period = $placement
        ? $pklService->resolvePklPeriodForPlacement($placement)
        : ['start_date' => null, 'end_date' => null];

    $attendanceSummary = $placement
        ? $pklService->resolveAttendanceSummaryForPlacement($placement, $period['start_date'], $period['end_date'], $student)
        : null;

    $startLabel = $period['start_date']
        ? $period['start_date']->locale('id')->translatedFormat('d M Y')
        : '-';
    $endLabel = $period['end_date']
        ? $period['end_date']->locale('id')->translatedFormat('d M Y')
        : '-';
@endphp

<style>
    .raport-id-card {
        background: #ffffff;
        border: 1px solid #e2e8f0;
        border-radius: 12px;
        overflow: hidden;
    }
    .dark .raport-id-card {
        background: rgba(15, 23, 42, 0.55);
        border-color: rgba(148, 163, 184, 0.2);
    }
    .raport-id-header {
        display: flex;
        align-items: center;
        justify-content: space-between;
        flex-wrap: wrap;
        gap: 14px;
        padding: 16px 20px;
        border-bottom: 1px solid #e2e8f0;
        background: #f8fafc;
    }
    .dark .raport-id-header {
        background: rgba(30, 41, 59, 0.65);
        border-bottom-color: rgba(148, 163, 184, 0.18);
    }
    .raport-id-student {
        min-width: 0;
    }
    .raport-id-name {
        font-size: 1rem;
        font-weight: 700;
        color: #0f172a;
        line-height: 1.3;
        margin: 0;
    }
    .dark .raport-id-name {
        color: #f8fafc;
    }
    .raport-id-sub {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        gap: 8px;
        margin-top: 4px;
        font-size: 0.8125rem;
        color: #475569;
    }
    .dark .raport-id-sub {
        color: #cbd5e1;
    }
    .raport-id-chip {
        display: inline-flex;
        align-items: center;
        padding: 2px 8px;
        border-radius: 6px;
        background: #ffffff;
        border: 1px solid #cbd5e1;
        color: #1e293b;
        font-size: 0.75rem;
        font-weight: 600;
    }
    .dark .raport-id-chip {
        background: rgba(15, 23, 42, 0.7);
        border-color: rgba(148, 163, 184, 0.25);
        color: #e2e8f0;
    }
    .raport-id-dudi {
        display: flex;
        flex-direction: column;
        align-items: flex-end;
        gap: 3px;
        text-align: right;
    }
    .raport-id-dudi-label {
        font-size: 0.7rem;
        font-weight: 600;
        text-transform: uppercase;
        letter-spacing: 0.04em;
        color: #64748b;
    }
    .dark .raport-id-dudi-label {
        color: #94a3b8;
    }
    .raport-id-dudi-name {
        font-size: 0.9375rem;
        font-weight: 700;
        color: #1e3a8a;
    }
    .dark .raport-id-dudi-name {
        color: #93c5fd;
    }
    .raport-id-grid {
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 16px 24px;
        padding: 16px 20px;
    }
    .raport-id-item {
        display: flex;
        flex-direction: column;
        gap: 3px;
        min-width: 0;
    }
    .raport-id-label {
        font-size: 0.75rem;
        font-weight: 500;
        color: #64748b;
    }
    .dark .raport-id-label {
        color: #94a3b8;
    }
    .raport-id-value {
        font-size: 0.875rem;
        font-weight: 600;
        color: #0f172a;
        word-break: break-word;
    }
    .dark .raport-id-value {
        color: #f1f5f9;
    }
    .raport-id-empty {
        padding: 16px 20px;
        border: 1px dashed #cbd5e1;
        border-radius: 10px;
        background: #f8fafc;
        color: #475569;
        font-size: 0.875rem;
    }
    .dark .raport-id-empty {
        background: rgba(15, 23, 42, 0.4);
        border-color: rgba(148, 163, 184, 0.25);
        color: #cbd5e1;
    }
    @media (max-width: 640px) {
        .raport-id-grid {
            grid-template-columns: 1fr;
        }
        .raport-id-dudi {
            align-items: flex-start;
            text-align: left;
        }
    }
</style>

@if ($placement)
    <div class="raport-id-card">
        <div class="raport-id-header">
            <div class="raport-id-student">
                <p class="raport-id-name">{{ $student?->full_name ?? '-' }}</p>
                <div class="raport-id-sub">
                    <span class="raport-id-chip">{{ $student?->classroom?->name ?? 'Tanpa Kelas' }}</span>
                    <span>NISN: <strong>{{ $student?->identity_number ?? '-' }}</strong></span>
                </div>
            </div>

            <div class="raport-id-dudi">
                <span class="raport-id-dudi-label">Tempat PKL</span>
                <span class="raport-id-dudi-name">{{ $dudi?->name ?? '-' }}</span>
            </div>
        </div>

        <div class="raport-id-grid">
            <div class="raport-id-item">
                <span class="raport-id-label">Program Keahlian</span>
                <span class="raport-id-value">{{ \App\Models\PklAssessment::resolveProgramKeahlian($major) }}</span>
            </div>

            <div class="raport-id-item">
                <span class="raport-id-label">Konsentrasi Keahlian</span>
                <span class="raport-id-value">{{ $major?->name ?? '-' }}</span>
            </div>

            <div class="raport-id-item">
                <span class="raport-id-label">Tanggal PKL</span>
                <span class="raport-id-value">Mulai: {{ $startLabel }} | Selesai: {{ $endLabel }}</span>
            </div>

            <div class="raport-id-item">
                <span class="raport-id-label">Nama Pembimbing</span>
                <span class="raport-id-value">{{ $supervisor?->full_name ?? '-' }}</span>
            </div>

            @if ($attendanceSummary)
                <div class="raport-id-item" style="grid-column: 1 / -1; padding-top: 10px; border-top: 1px solid rgba(148, 163, 184, 0.25);">
                    <span class="raport-id-label">Rekap Kehadiran PKL (Tersinkron Jurnal &amp; Surat Izin Disetujui)</span>
                    <div class="raport-id-sub" style="margin-top: 4px;">
                        <span class="raport-id-chip">Hadir: {{ $attendanceSummary['hadir'] }} hari</span>
                        <span class="raport-id-chip">Sakit: {{ $attendanceSummary['sakit'] }} hari</span>
                        <span class="raport-id-chip">Izin: {{ $attendanceSummary['izin'] }} hari</span>
                        <span class="raport-id-chip">Tanpa Keterangan: {{ $attendanceSummary['alpa'] }} hari</span>
                        @if (($attendanceSummary['pending_leaves'] ?? 0) > 0)
                            <span class="raport-id-chip">{{ $attendanceSummary['pending_leaves'] }} surat izin menunggu persetujuan</span>
                        @endif
                    </div>
                </div>
            @endif
        </div>
    </div>
@else
    <div class="raport-id-empty">
        Pilih <strong>Siswa &amp; Penempatan PKL</strong> di atas untuk memuat biodata peserta didik, konsentrasi keahlian, tempat PKL, tanggal PKL, dan nama pembimbing secara otomatis.
    </div>
@endif
