<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PklAssessment extends Model
{
    /**
     * Daftar 5 Tujuan Pembelajaran (TP) resmi Raport PKL Kurikulum Merdeka.
     *
     * @var array<int, array{number: int, title: string, score_column: string, description_column: string}>
     */
    public const LEARNING_OBJECTIVES = [
        [
            'number' => 1,
            'title' => 'Menerapkan soft skills yang dibutuhkan dalam dunia kerja (tempat PKL)',
            'score_column' => 'discipline_score',
            'description_column' => 'tp1_description',
        ],
        [
            'number' => 2,
            'title' => 'Menerapkan norma, POS dan K3LH yang ada pada dunia kerja (tempat PKL)',
            'score_column' => 'teamwork_score',
            'description_column' => 'tp2_description',
        ],
        [
            'number' => 3,
            'title' => 'Menerapkan kompetensi teknis yang sudah dipelajari di sekolah pada dunia kerja (tempat PKL)',
            'score_column' => 'initiative_score',
            'description_column' => 'tp3_description',
        ],
        [
            'number' => 4,
            'title' => 'Menerapkan kompetensi teknis baru atau kompetensi teknis yang belum tuntas dipelajari konsentrasi keahlian',
            'score_column' => 'responsibility_score',
            'description_column' => 'tp4_description',
        ],
        [
            'number' => 5,
            'title' => 'Memahami alur bisnis dunia kerja tempat PKL',
            'score_column' => 'technical_score',
            'description_column' => 'tp5_description',
        ],
    ];

    protected $fillable = [
        'pkl_placement_id',
        'graded_by',
        'instructor_name',
        'discipline_score',
        'tp1_description',
        'teamwork_score',
        'tp2_description',
        'initiative_score',
        'tp3_description',
        'responsibility_score',
        'tp4_description',
        'technical_score',
        'tp5_description',
        'final_score',
        'predicate',
        'industry_notes',
        'assessed_at',
    ];

    protected $casts = [
        'discipline_score' => 'integer',
        'teamwork_score' => 'integer',
        'initiative_score' => 'integer',
        'responsibility_score' => 'integer',
        'technical_score' => 'integer',
        'final_score' => 'decimal:2',
        'assessed_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::saving(function (PklAssessment $assessment) {
            $scores = [
                (int) $assessment->discipline_score,
                (int) $assessment->teamwork_score,
                (int) $assessment->initiative_score,
                (int) $assessment->responsibility_score,
                (int) $assessment->technical_score,
            ];

            $avg = round(array_sum($scores) / count($scores), 2);
            $assessment->final_score = $avg;
            $assessment->predicate = self::resolvePredicate($avg);
            $assessment->assessed_at ??= now('Asia/Jakarta');
        });
    }

    /**
     * Daftar 4 tingkat konversi nilai & kesimpulan kompetensi Raport PKL.
     *
     * @var array<int, array{min: int, max: int, range: string, label: string, criteria: string, tone: string, badge_color: string}>
     */
    public const SCORE_RANGES = [
        [
            'min' => 91,
            'max' => 100,
            'range' => '91 - 100',
            'label' => 'Sangat Kompeten',
            'criteria' => 'Apabila memenuhi seluruh kriteria elemen kompetensi utama dan pendukung.',
            'tone' => 'emerald',
            'badge_color' => 'success',
        ],
        [
            'min' => 75,
            'max' => 90,
            'range' => '75 - 90',
            'label' => 'Kompeten',
            'criteria' => 'Apabila memenuhi seluruh kriteria elemen kompetensi utama dan sebagian besar kriteria elemen kompetensi pendukung.',
            'tone' => 'blue',
            'badge_color' => 'info',
        ],
        [
            'min' => 61,
            'max' => 74,
            'range' => '61 - 74',
            'label' => 'Cukup Kompeten',
            'criteria' => 'Apabila memenuhi seluruh kriteria elemen kompetensi utama dan sebagian kecil kriteria elemen kompetensi pendukung.',
            'tone' => 'amber',
            'badge_color' => 'warning',
        ],
        [
            'min' => 0,
            'max' => 60,
            'range' => '<61',
            'label' => 'Belum Kompeten',
            'criteria' => 'Apabila belum memenuhi sebagian kriteria elemen kompetensi utama.',
            'tone' => 'rose',
            'badge_color' => 'danger',
        ],
    ];

    public static function resolvePredicate(float $score): string
    {
        return match (true) {
            $score >= 91 => 'Sangat Kompeten',
            $score >= 75 => 'Kompeten',
            $score >= 61 => 'Cukup Kompeten',
            default => 'Belum Kompeten',
        };
    }

    public static function resolveScoreTone(float $score): string
    {
        return match (true) {
            $score >= 91 => 'emerald',
            $score >= 75 => 'blue',
            $score >= 61 => 'amber',
            default => 'rose',
        };
    }

    public static function resolveBadgeColor(?string $predicate): string
    {
        $normalized = strtolower(trim((string) $predicate));

        return match (true) {
            str_contains($normalized, 'sangat kompeten') => 'success',
            str_contains($normalized, 'cukup kompeten') => 'warning',
            str_contains($normalized, 'belum kompeten') => 'danger',
            str_contains($normalized, 'kompeten') => 'info',
            default => 'danger',
        };
    }

    /**
     * Menghasilkan deskripsi capaian otomatis per Tujuan Pembelajaran (TP 1-5)
     * yang selaras dengan rentang konversi nilai & kriteria kompetensi.
     */
    public static function resolveDefaultObjectiveDescription(int $objectiveNumber, float $score): string
    {
        $phrase = match ($objectiveNumber) {
            1 => 'menerapkan soft skills yang dibutuhkan di dunia kerja (tempat PKL)',
            2 => 'menerapkan norma, POS, dan K3LH yang berlaku di dunia kerja (tempat PKL)',
            3 => 'menerapkan kompetensi teknis yang sudah dipelajari di sekolah pada dunia kerja (tempat PKL)',
            4 => 'menerapkan kompetensi teknis baru atau yang belum tuntas dipelajari pada konsentrasi keahlian',
            5 => 'memahami alur bisnis dunia kerja tempat PKL',
            default => 'mencapai tujuan pembelajaran PKL',
        };

        return match (true) {
            $score >= 91 => "Peserta didik sangat kompeten dalam {$phrase} serta memenuhi seluruh kriteria elemen kompetensi utama dan pendukung.",
            $score >= 75 => "Peserta didik kompeten dalam {$phrase} dengan memenuhi seluruh kriteria elemen kompetensi utama dan sebagian besar kriteria elemen kompetensi pendukung.",
            $score >= 61 => "Peserta didik cukup kompeten dalam {$phrase} dengan memenuhi seluruh kriteria elemen kompetensi utama dan sebagian kecil kriteria elemen kompetensi pendukung.",
            default => "Peserta didik belum kompeten dalam {$phrase} karena belum memenuhi sebagian kriteria elemen kompetensi utama dan memerlukan bimbingan lebih lanjut.",
        };
    }

    /**
     * Memformat teks deskripsi Raport PKL secara aman (escaped) dengan menebalkan
     * frasa kesimpulan kompetensi (sangat kompeten, kompeten, cukup kompeten, belum kompeten).
     */
    public static function formatDescriptionHtml(string $description): string
    {
        $escaped = e($description);

        return (string) preg_replace(
            '/\b(sangat kompeten|cukup kompeten|belum kompeten|kompeten)\b/i',
            '<strong>$1</strong>',
            $escaped
        );
    }

    public static function resolveProgramKeahlian(?Major $major): string
    {
        if (! $major) {
            return '-';
        }

        $description = trim((string) ($major->description ?? ''));
        if ($description !== '') {
            $cleaned = preg_replace('/^Program\s+Keahlian\s+/i', '', $description);

            return trim((string) $cleaned) ?: $major->name;
        }

        return $major->name ?: '-';
    }

    public function getResolvedInstructorName(): string
    {
        $manual = trim((string) ($this->instructor_name ?? ''));
        if ($manual !== '') {
            return $manual;
        }

        return $this->placement?->dudi?->contact_person
            ?: ($this->grader?->full_name ?? '-');
    }

    public function placement(): BelongsTo
    {
        return $this->belongsTo(PklPlacement::class, 'pkl_placement_id');
    }

    public function grader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'graded_by')->withTrashed();
    }
}
