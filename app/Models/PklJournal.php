<?php

namespace App\Models;

use App\Traits\HasMultiplePhotos;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Support\Facades\Storage;

class PklJournal extends Model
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
    public const STATUSES = [
        'Hadir' => 'Hadir PKL',
        'Sakit' => 'Sakit',
        'Izin' => 'Izin',
        'Libur' => 'Libur',
    ];

    public const WORK_MODES = [
        'WFO' => 'WFO (Work From Office)',
        'WFA' => 'WFA (Work From Anywhere)',
        'WFC' => 'WFC (Work From Cafe/Client)',
        'WFH' => 'WFH (Work From Home)',
    ];

    protected $fillable = [
        'student_id',
        'classroom_id',
        'academic_year_id',
        'academic_event_id',
        'dudi_id',
        'pkl_placement_id',
        'leave_request_id',
        'date',
        'status',
        'work_mode',
        'workplace_name',
        'activity_description',
        'activity_photo',
        'activity_photos',
        'notes',
        'submitted_at',
        'validation_status',
        'validated_by',
        'validated_at',
        'edited_at',
        'edit_logs',
    ];

    protected $casts = [
        'date' => 'date',
        'submitted_at' => 'datetime',
        'validated_at' => 'datetime',
        'edited_at' => 'datetime',
        'edit_logs' => 'array',
        'activity_photos' => 'array',
    ];

    protected static function booted(): void
    {
        static::saved(function (): void {
            User::clearPklMemoCache();
        });

        static::deleted(function (): void {
            User::clearPklMemoCache();
        });
    }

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

    public function dudi(): BelongsTo
    {
        return $this->belongsTo(Dudi::class);
    }

    public function placement(): BelongsTo
    {
        return $this->belongsTo(PklPlacement::class, 'pkl_placement_id');
    }

    public function leaveRequest(): BelongsTo
    {
        return $this->belongsTo(LeaveRequest::class, 'leave_request_id');
    }

    public function validator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'validated_by')->withTrashed();
    }

    public function isValidated(): bool
    {
        return $this->validation_status === 'approved';
    }

    public function appendEditLog(array $oldValues, array $newValues, ?int $editedBy = null): array
    {
        $trackedFields = ['status', 'work_mode', 'workplace_name', 'activity_description', 'notes', 'activity_photo', 'activity_photos'];
        $changes = [];

        foreach ($trackedFields as $field) {
            if (! array_key_exists($field, $newValues)) {
                continue;
            }

            $before = $oldValues[$field] ?? null;
            $after = $newValues[$field] ?? null;

            if ($before !== $after) {
                $changes[$field] = [
                    'before' => $before,
                    'after' => $after,
                ];
            }
        }

        $logs = is_array($this->edit_logs) ? $this->edit_logs : [];
        if (! empty($changes)) {
            $logs[] = [
                'edited_at' => now('Asia/Jakarta')->toIso8601String(),
                'edited_by' => $editedBy,
                'changes' => $changes,
            ];
        }

        return $logs;
    }

    public function getResolvedWorkplaceNameAttribute(): ?string
    {
        return $this->dudi?->name ?? $this->workplace_name;
    }

    public function getActivityPhotoUrlAttribute(): ?string
    {
        return $this->resolveActivityPhotoUrl();
    }

    public function resolveActivityPhotoUrl(?string $schemeAndHttpHost = null): ?string
    {
        if (! $this->activity_photo) {
            return null;
        }

        $normalized = str_replace('\\', '/', trim($this->activity_photo));

        if (str_starts_with($normalized, 'http://') || str_starts_with($normalized, 'https://')) {
            return $normalized;
        }

        $cleanRelative = ltrim($normalized, '/');
        if (str_starts_with($cleanRelative, 'storage/')) {
            $path = '/'.$cleanRelative;
        } else {
            /** @var FilesystemAdapter $disk */
            $disk = Storage::disk('public');
            $diskUrl = str_replace('\\', '/', $disk->url($cleanRelative));

            if (str_starts_with($diskUrl, 'http://') || str_starts_with($diskUrl, 'https://')) {
                $parsedPath = parse_url($diskUrl, PHP_URL_PATH);
                if ($schemeAndHttpHost && $parsedPath) {
                    return rtrim($schemeAndHttpHost, '/').'/'.ltrim($parsedPath, '/');
                }

                return $diskUrl;
            }

            $path = '/'.ltrim($diskUrl, '/');
        }

        $host = $schemeAndHttpHost;
        if (! $host && app()->bound('request') && ! app()->runningInConsole()) {
            $host = request()->getSchemeAndHttpHost();
        }

        if ($host) {
            return rtrim($host, '/').$path;
        }

        return url($path);
    }
}
