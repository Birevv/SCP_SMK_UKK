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

    public static function resolvePredicate(float $score): string
    {
        return match (true) {
            $score >= 90 => 'A (Sangat Baik)',
            $score >= 80 => 'B (Baik)',
            $score >= 70 => 'C (Cukup)',
            default => 'D (Kurang)',
        };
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
