<?php

namespace App\Models;

use App\Observers\AcademicYearObserver;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[ObservedBy(AcademicYearObserver::class)]
class AcademicYear extends Model
{
    protected $fillable = [
        'name',
        'start_date',
        'end_date',
        'is_active',
    ];

    protected $casts = [
        'start_date' => 'date',
        'end_date' => 'date',
        'is_active' => 'boolean',
    ];

    protected static bool $activeResolved = false;

    protected static ?self $activeMemo = null;

    protected static bool $activeIdResolved = false;

    protected static ?int $activeIdMemo = null;

    protected static function booted(): void
    {
        static::saved(function (): void {
            static::clearActiveCache();
            \App\Services\PklService::clearMemoCache();
        });

        static::deleted(function (): void {
            static::clearActiveCache();
            \App\Services\PklService::clearMemoCache();
        });
    }

    public static function clearActiveCache(): void
    {
        static::$activeResolved = false;
        static::$activeMemo = null;
        static::$activeIdResolved = false;
        static::$activeIdMemo = null;
    }

    public static function getActive(): ?self
    {
        if (! static::$activeResolved) {
            static::$activeMemo = static::where('is_active', true)->first();
            static::$activeResolved = true;
            if (static::$activeMemo) {
                static::$activeIdMemo = (int) static::$activeMemo->id;
                static::$activeIdResolved = true;
            }
        }

        return static::$activeMemo;
    }

    public static function getActiveId(): ?int
    {
        if (! static::$activeIdResolved) {
            $id = static::where('is_active', true)->value('id') ?? static::first()?->id;
            static::$activeIdMemo = $id !== null ? (int) $id : null;
            static::$activeIdResolved = true;
        }

        return static::$activeIdMemo;
    }

    public function schedules(): HasMany
    {
        return $this->hasMany(Schedule::class);
    }

    public function events(): HasMany
    {
        return $this->hasMany(AcademicEvent::class);
    }
}
