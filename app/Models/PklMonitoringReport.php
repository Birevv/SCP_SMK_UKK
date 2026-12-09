<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

class PklMonitoringReport extends Model
{
    public const STAGES = [
        'Penyerahan' => 'Penyerahan',
        'Monitoring 1' => 'Monitoring 1',
        'Monitoring 2' => 'Monitoring 2',
        'Monitoring 3' => 'Monitoring 3',
        'Penarikan PKL' => 'Penarikan PKL',
    ];

    protected $fillable = [
        'teacher_id',
        'dudi_id',
        'academic_year_id',
        'date',
        'stage',
        'notes',
        'activity_photo',
        'submitted_at',
    ];

    protected $casts = [
        'date' => 'date',
        'submitted_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::deleting(function (PklMonitoringReport $report): void {
            if ($report->activity_photo && Storage::disk('public')->exists($report->activity_photo)) {
                Storage::disk('public')->delete($report->activity_photo);
            }
        });
    }

    public function teacher(): BelongsTo
    {
        return $this->belongsTo(User::class, 'teacher_id')->withTrashed();
    }

    public function dudi(): BelongsTo
    {
        return $this->belongsTo(Dudi::class, 'dudi_id');
    }

    public function academicYear(): BelongsTo
    {
        return $this->belongsTo(AcademicYear::class, 'academic_year_id');
    }
}
