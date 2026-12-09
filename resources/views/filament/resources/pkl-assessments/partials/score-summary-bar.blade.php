@php
    $scores = [
        (int) ($get('discipline_score') ?? 0),
        (int) ($get('teamwork_score') ?? 0),
        (int) ($get('initiative_score') ?? 0),
        (int) ($get('responsibility_score') ?? 0),
        (int) ($get('technical_score') ?? 0),
    ];

    $avg = round(array_sum($scores) / count($scores), 2);
    $predicate = \App\Models\PklAssessment::resolvePredicate($avg);
    $percent = max(0, min(100, $avg));
    $tone = \App\Models\PklAssessment::resolveScoreTone($avg);
@endphp

<style>
    .raport-score-bar {
        display: flex;
        align-items: center;
        justify-content: space-between;
        flex-wrap: wrap;
        gap: 16px;
        padding: 16px 20px;
        border-radius: 12px;
        border: 1px solid #e2e8f0;
        background: #f8fafc;
        margin-top: 8px;
    }
    .dark .raport-score-bar {
        background: rgba(30, 41, 59, 0.55);
        border-color: rgba(148, 163, 184, 0.2);
    }
    .raport-score-metrics {
        display: flex;
        align-items: center;
        gap: 24px;
        flex-wrap: wrap;
    }
    .raport-score-block {
        display: flex;
        flex-direction: column;
        gap: 2px;
    }
    .raport-score-label {
        font-size: 0.75rem;
        font-weight: 500;
        color: #64748b;
    }
    .dark .raport-score-label {
        color: #94a3b8;
    }
    .raport-score-number {
        font-size: 1.5rem;
        font-weight: 700;
        font-variant-numeric: tabular-nums;
        color: #0f172a;
        line-height: 1.2;
    }
    .dark .raport-score-number {
        color: #f8fafc;
    }
    .raport-score-badge {
        display: inline-flex;
        align-items: center;
        padding: 4px 12px;
        border-radius: 8px;
        font-size: 0.875rem;
        font-weight: 700;
        border: 1px solid transparent;
    }
    .raport-tone-emerald {
        background: #ecfdf5;
        color: #065f46;
        border-color: #a7f3d0;
    }
    .dark .raport-tone-emerald {
        background: rgba(6, 95, 70, 0.35);
        color: #a7f3d0;
        border-color: rgba(52, 211, 153, 0.35);
    }
    .raport-tone-blue {
        background: #eff6ff;
        color: #1e40af;
        border-color: #bfdbfe;
    }
    .dark .raport-tone-blue {
        background: rgba(30, 64, 175, 0.35);
        color: #bfdbfe;
        border-color: rgba(96, 165, 250, 0.35);
    }
    .raport-tone-amber {
        background: #fffbeb;
        color: #92400e;
        border-color: #fde68a;
    }
    .dark .raport-tone-amber {
        background: rgba(146, 64, 14, 0.35);
        color: #fde68a;
        border-color: rgba(251, 191, 36, 0.35);
    }
    .raport-tone-orange {
        background: #fff7ed;
        color: #9a3412;
        border-color: #fed7aa;
    }
    .dark .raport-tone-orange {
        background: rgba(154, 52, 18, 0.35);
        color: #fed7aa;
        border-color: rgba(251, 146, 60, 0.35);
    }
    .raport-tone-rose {
        background: #fef2f2;
        color: #991b1b;
        border-color: #fecaca;
    }
    .dark .raport-tone-rose {
        background: rgba(153, 27, 27, 0.35);
        color: #fecaca;
        border-color: rgba(248, 113, 113, 0.35);
    }
    .raport-progress-wrap {
        min-width: 180px;
        flex: 1;
        max-width: 280px;
    }
    .raport-progress-track {
        height: 8px;
        border-radius: 9999px;
        background: #e2e8f0;
        overflow: hidden;
        margin-top: 6px;
    }
    .dark .raport-progress-track {
        background: rgba(148, 163, 184, 0.22);
    }
    .raport-progress-fill {
        height: 100%;
        border-radius: 9999px;
        background: #1e3a8a;
    }
    .dark .raport-progress-fill {
        background: #60a5fa;
    }
</style>

<div class="raport-score-bar">
    <div class="raport-score-metrics">
        <div class="raport-score-block">
            <span class="raport-score-label">Rata-Rata Nilai Akhir</span>
            <span class="raport-score-number">{{ number_format($avg, 2) }}</span>
        </div>

        <div class="raport-score-block">
            <span class="raport-score-label">Predikat</span>
            <span class="raport-score-badge raport-tone-{{ $tone }}">{{ $predicate }}</span>
        </div>
    </div>

    <div class="raport-progress-wrap">
        <span class="raport-score-label">Capaian Skor ({{ number_format($percent, 0) }} / 100)</span>
        <div class="raport-progress-track" role="progressbar" aria-valuenow="{{ (int) round($percent) }}" aria-valuemin="0" aria-valuemax="100">
            <div class="raport-progress-fill" style="width: {{ $percent }}%;"></div>
        </div>
    </div>
</div>
