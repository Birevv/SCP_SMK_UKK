<?php

namespace App\Models;

use App\Observers\JournalObserver;
use App\Traits\HasMultiplePhotos;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[ObservedBy(JournalObserver::class)]
class Journal extends Model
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

    protected $fillable = [
        'schedule_id',
        'teacher_id',
        'date',
        'teaching_material',
        'activity_photo',
        'activity_photos',
        'notes',
    ];

    protected $casts = [
        'date' => 'date',
        'activity_photos' => 'array',
    ];

    public function schedule(): BelongsTo
    {
        return $this->belongsTo(Schedule::class);
    }

    public function teacher(): BelongsTo
    {
        return $this->belongsTo(User::class, 'teacher_id')->withTrashed();
    }

    public function attendances(): HasMany
    {
        return $this->hasMany(Attendance::class);
    }
}
