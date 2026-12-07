<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Support\Facades\Storage;

class PklJournal extends Model
{
    protected $fillable = [
        'student_id',
        'classroom_id',
        'academic_year_id',
        'academic_event_id',
        'date',
        'status',
        'workplace_name',
        'activity_description',
        'activity_photo',
        'notes',
        'submitted_at',
    ];

    protected $casts = [
        'date' => 'date',
        'submitted_at' => 'datetime',
    ];

    public function student(): BelongsTo
    {
        return $this->belongsTo(User::class, 'student_id')->withTrashed();
    }

    public function classroom(): BelongsTo
    {
        return $this->belongsTo(Classroom::class);
    }

    public function academicYear(): BelongsTo
    {
        return $this->belongsTo(AcademicYear::class);
    }

    public function academicEvent(): BelongsTo
    {
        return $this->belongsTo(AcademicEvent::class);
    }

    public function getActivityPhotoUrlAttribute(): ?string
    {
        if (! $this->activity_photo) {
            return null;
        }

        if (str_starts_with($this->activity_photo, 'http://') || str_starts_with($this->activity_photo, 'https://')) {
            return $this->activity_photo;
        }

        /** @var FilesystemAdapter $disk */
        $disk = Storage::disk('public');
        $url = $disk->url($this->activity_photo);

        return str_starts_with($url, 'http://') || str_starts_with($url, 'https://')
            ? $url
            : url($url);
    }
}
