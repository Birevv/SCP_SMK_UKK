<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class PklPlacement extends Model
{
    protected $fillable = [
        'student_id',
        'dudi_id',
        'supervisor_teacher_id',
        'academic_year_id',
        'start_date',
        'end_date',
        'status',
        'notes',
    ];

    protected $casts = [
        'start_date' => 'date',
        'end_date' => 'date',
    ];

    protected static function booted(): void
    {
        static::saved(function (): void {
            User::clearPklMemoCache();
        });

        static::deleted(function (): void {
            User::clearPklMemoCache();
        });

        // Jika penempatan berubah DUDI, sinkronkan jurnal yang terhubung ke penempatan ini
        static::updated(function (PklPlacement $placement) {
            if ($placement->wasChanged('dudi_id') && $placement->dudi_id) {
                $dudiName = $placement->dudi()->value('name');
                PklJournal::where('pkl_placement_id', $placement->id)->update([
                    'dudi_id' => $placement->dudi_id,
                    'workplace_name' => $dudiName,
                ]);
            }
        });
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(User::class, 'student_id')->withTrashed();
    }

    public function dudi(): BelongsTo
    {
        return $this->belongsTo(Dudi::class);
    }

    public function supervisorTeacher(): BelongsTo
    {
        return $this->belongsTo(User::class, 'supervisor_teacher_id')->withTrashed();
    }

    public function academicYear(): BelongsTo
    {
        return $this->belongsTo(AcademicYear::class);
    }

    public function journals(): HasMany
    {
        return $this->hasMany(PklJournal::class);
    }

    public function assessment(): HasOne
    {
        return $this->hasOne(PklAssessment::class, 'pkl_placement_id');
    }
}
