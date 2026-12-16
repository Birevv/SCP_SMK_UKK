<?php

namespace App\Models;

use App\Traits\HasMultiplePhotos;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

class PklMonitoringReport extends Model
{
    use HasMultiplePhotos;

    protected function singlePhotoColumn(): string
    {
        return 'activity_photo';
    }

    protected function multiPhotoColumn(): string
    {
        return 'activity_photos';
    }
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
        'activity_photos',
        'submitted_at',
    ];

    protected $casts = [
        'date' => 'date',
        'submitted_at' => 'datetime',
        'activity_photos' => 'array',
    ];

    protected static function booted(): void
    {
        static::deleting(function (PklMonitoringReport $report): void {
            foreach ($report->getAllPhotoPaths() as $path) {
                if (Storage::disk('public')->exists($path)) {
                    Storage::disk('public')->delete($path);
                }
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
