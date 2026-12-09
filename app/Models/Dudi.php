<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Dudi extends Model
{
    protected $fillable = [
        'code',
        'name',
        'address',
        'phone',
        'contact_person',
        'industry_mentor_user_id',
        'is_active',
    ];

    protected $casts = [
        'is_active' => 'boolean',
    ];

    protected static function booted(): void
    {
        static::saved(function (): void {
            User::clearPklMemoCache();
        });

        // Sinkronkan otomatis nama DUDI ke workplace_name jurnal terkait saat nama master DUDI berubah (PKL-07)
        static::updated(function (Dudi $dudi) {
            if ($dudi->wasChanged('name')) {
                PklJournal::where('dudi_id', $dudi->id)->update([
                    'workplace_name' => $dudi->name,
                ]);
            }
        });

        // Hapus akun Pembimbing Industri yatim saat DUDI dihapus agar username bersih saat import ulang
        static::deleted(function (Dudi $dudi) {
            User::clearPklMemoCache();
            if (! $dudi->industry_mentor_user_id) {
                return;
            }

            $stillUsed = static::where('industry_mentor_user_id', $dudi->industry_mentor_user_id)
                ->where('id', '!=', $dudi->id)
                ->exists();

            if ($stillUsed) {
                return;
            }

            $mentor = User::withTrashed()->find($dudi->industry_mentor_user_id);
            if ($mentor && $mentor->isIndustryMentor() && ! $mentor->hasAcademicRecords()) {
                $mentor->forceDelete();
            }
        });
    }

    public function industryMentor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'industry_mentor_user_id')->withTrashed();
    }

    public function placements(): HasMany
    {
        return $this->hasMany(PklPlacement::class);
    }

    public function pklJournals(): HasMany
    {
        return $this->hasMany(PklJournal::class);
    }

    public function monitoringReports(): HasMany
    {
        return $this->hasMany(PklMonitoringReport::class, 'dudi_id');
    }
}
