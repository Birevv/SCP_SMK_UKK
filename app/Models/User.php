<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Filament\Models\Contracts\FilamentUser;
use Filament\Models\Contracts\HasAvatar;
use Filament\Models\Contracts\HasName;
use Filament\Panel;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\QueryException;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\HasApiTokens;
use Spatie\Permission\Traits\HasRoles;

#[Fillable(['role_id', 'classroom_id', 'full_name', 'username', 'email', 'password', 'identity_number', 'phone', 'profile_photo', 'status', 'graduation_year', 'graduated_at', 'alumni_notes'])]
#[Hidden(['password', 'remember_token'])]
/**
 * @mixin HasRoles
 */
class User extends Authenticatable implements FilamentUser, HasAvatar, HasName
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, HasRoles, Notifiable, SoftDeletes;

    protected static function booted(): void
    {
        static::saved(function (User $user) {
            if ($user->role_id && $user->role) {
                $roleName = $user->role->name;
                if (! $user->hasRole($roleName)) {
                    if (\Spatie\Permission\Models\Role::where('name', $roleName)->where('guard_name', 'web')->exists()) {
                        $user->assignRole($roleName);
                    }
                }
            }
        });

        static::forceDeleting(function (User $user) {
            if ($reason = $user->getAcademicRecordsRestrictionReason()) {
                throw new QueryException(
                    'mysql',
                    "DELETE FROM users WHERE id = {$user->id}",
                    [],
                    new \Exception("SQLSTATE[23000]: Integrity constraint violation: 1451 Cannot delete or update a parent row: a foreign key constraint fails. {$reason}")
                );
            }
        });

        static::deleted(function (User $user) {
            if ($user->isForceDeleting() === false) {
                DB::table('sessions')->where('user_id', $user->id)->delete();
                $user->tokens()->delete();
            }
        });

        static::restored(function (User $user) {
            if ($user->status !== 'Aktif') {
                $user->updateQuietly(['status' => 'Aktif']);
            }
        });
    }

    public function hasAcademicRecords(): bool
    {
        return Journal::where('teacher_id', $this->id)->exists()
            || Attendance::where('student_id', $this->id)->exists()
            || Schedule::where('teacher_id', $this->id)->exists();
    }

    public function getAcademicRecordsRestrictionReason(): ?string
    {
        if (Journal::where('teacher_id', $this->id)->exists()) {
            return "Pengguna '{$this->full_name}' memiliki riwayat jurnal mengajar aktif.";
        }

        if (Attendance::where('student_id', $this->id)->exists()) {
            return "Siswa '{$this->full_name}' memiliki riwayat data presensi kehadiran.";
        }

        if (Schedule::where('teacher_id', $this->id)->exists()) {
            return "Guru '{$this->full_name}' masih terdaftar dalam jadwal KBM aktif.";
        }

        return null;
    }

    public function canAccessPanel(Panel $panel): bool
    {
        if ($this->status !== 'Aktif') {
            return false;
        }

        return $this->role_id !== null || $this->roles()->exists();
    }

    public function getFilamentName(): string
    {
        return $this->full_name;
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'graduated_at' => 'date',
        ];
    }

    public function scopeStudents(Builder $query): Builder
    {
        return $query->whereHas('role', fn ($q) => $q->where('name', 'Siswa'));
    }

    public function scopeAlumni(Builder $query): Builder
    {
        return $query->where('status', 'Lulus');
    }

    public function isAlumni(): bool
    {
        return $this->status === 'Lulus';
    }

    public function getFilamentAvatarUrl(): ?string
    {
        return $this->profile_photo_url;
    }

    public function getAvatarUrlAttribute(): ?string
    {
        return $this->profile_photo_url;
    }

    public function getProfilePhotoUrlAttribute(): ?string
    {
        if (! $this->profile_photo) {
            return null;
        }

        if (str_starts_with($this->profile_photo, 'http://') || str_starts_with($this->profile_photo, 'https://')) {
            return $this->profile_photo;
        }

        /** @var FilesystemAdapter $disk */
        $disk = Storage::disk('public');
        $url = $disk->url($this->profile_photo);

        return str_starts_with($url, 'http://') || str_starts_with($url, 'https://')
            ? $url
            : url($url);
    }

    public function classroom(): BelongsTo
    {
        return $this->belongsTo(Classroom::class, 'classroom_id');
    }

    public function getClassroomAttribute(): ?Classroom
    {
        if (array_key_exists('resolved_classroom', $this->relations)) {
            return $this->relations['resolved_classroom'];
        }

        // 1. Direct belongsTo classroom relation if loaded and exists
        if ($this->classroom_id && $this->relationLoaded('classroom') && $this->getRelation('classroom')) {
            $classroom = $this->getRelation('classroom');
            $this->setRelation('resolved_classroom', $classroom);

            return $classroom;
        }

        // 2. Active classrooms (belongsToMany) if already eager-loaded
        if ($this->relationLoaded('activeClassrooms') && $this->activeClassrooms->isNotEmpty()) {
            $classroom = $this->activeClassrooms->sortByDesc('pivot.id')->first();
            $this->setRelation('resolved_classroom', $classroom);

            return $classroom;
        }

        // 3. Classrooms (belongsToMany) if already eager-loaded
        if ($this->relationLoaded('classrooms')) {
            $classroom = $this->classrooms->where('pivot.status', 'Aktif')->sortByDesc('pivot.id')->first()
                ?? $this->classrooms->sortByDesc('pivot.id')->first();

            $this->setRelation('resolved_classroom', $classroom);

            return $classroom;
        }

        // 4. Fallback: query database once and memoize on this instance
        $classroom = ($this->classroom_id ? $this->getRelationshipFromMethod('classroom') : null)
            ?? $this->classrooms()->wherePivot('status', 'Aktif')->latest('user_class.id')->first()
            ?? $this->classrooms()->latest('user_class.id')->first();

        $this->setRelation('resolved_classroom', $classroom);

        return $classroom;
    }

    public function classrooms(): BelongsToMany
    {
        return $this->belongsToMany(Classroom::class, 'user_class')
            ->withPivot(['academic_year_id', 'status'])
            ->withTimestamps();
    }

    public function activeClassrooms(): BelongsToMany
    {
        return $this->belongsToMany(Classroom::class, 'user_class')
            ->withPivot(['academic_year_id', 'status'])
            ->wherePivot('status', 'Aktif')
            ->withTimestamps();
    }

    public function role(): BelongsTo
    {
        return $this->belongsTo(Role::class, 'role_id');
    }

    public function schedules(): HasMany
    {
        return $this->hasMany(Schedule::class, 'teacher_id');
    }

    public function journals(): HasMany
    {
        return $this->hasMany(Journal::class, 'teacher_id');
    }

    public function pklJournals(): HasMany
    {
        return $this->hasMany(PklJournal::class, 'student_id');
    }

    public function attendances(): HasMany
    {
        return $this->hasMany(Attendance::class, 'student_id');
    }

    public function getAssignmentAttribute(): string
    {
        $roleName = $this->role?->name;

        // Siswa
        if ($this->hasRole('Siswa') || $roleName === 'Siswa') {
            $classroom = $this->classrooms->first();

            return $classroom?->name ?? 'Siswa';
        }

        // Guru BK
        if ($this->hasRole('Guru BK') || $roleName === 'Guru BK') {
            $classes = $this->classrooms->pluck('name');
            if ($classes->isNotEmpty()) {
                return 'Guru BK (' . $classes->join(', ') . ')';
            }
            return 'Guru BK';
        }

        $assignments = [];

        // Check Wali Kelas
        $classroom = $this->classrooms->first();
        $isWali = $this->hasRole('Wali Kelas') || $roleName === 'Wali Kelas' || ($classroom && ($this->hasRole('Guru') || $roleName === 'Guru'));
        if ($isWali && $classroom) {
            $assignments[] = "Wali Kelas {$classroom->name}";
        } elseif ($this->hasRole('Wali Kelas') || $roleName === 'Wali Kelas') {
            $assignments[] = 'Wali Kelas';
        }

        // Check Guru Mata Pelajaran
        $subjects = Schedule::where('teacher_id', $this->id)
            ->with('subject')
            ->get()
            ->pluck('subject.name')
            ->filter()
            ->unique()
            ->values();

        if ($subjects->isNotEmpty()) {
            $assignments[] = 'Guru '.$subjects->join(', ');
        } elseif (($this->hasRole('Guru') || $roleName === 'Guru') && empty($assignments)) {
            $assignments[] = 'Guru Mata Pelajaran';
        }

        if (count($assignments) >= 2) {
            return "'{$assignments[0]}' dan '{$assignments[1]}'";
        }

        if (count($assignments) === 1) {
            return $assignments[0];
        }

        // Fallbacks
        if ($this->hasRole('Waka Kurikulum') || $roleName === 'Waka Kurikulum') {
            return 'Waka Kurikulum';
        }
        if ($this->hasRole('Super Admin') || $roleName === 'Super Admin') {
            return 'Super Admin';
        }
        if ($this->isIndustryMentor()) {
            return 'Pembimbing Industri';
        }

        return $roleName ?: 'Pengguna';
    }

    public function pklPlacements(): HasMany
    {
        return $this->hasMany(PklPlacement::class, 'student_id');
    }

    public function activePklPlacement(): HasOne
    {
        return $this->hasOne(PklPlacement::class, 'student_id')
            ->where('status', 'Aktif')
            ->latestOfMany();
    }

    public function supervisedPklPlacements(): HasMany
    {
        return $this->hasMany(PklPlacement::class, 'supervisor_teacher_id');
    }

    public function pklMonitoringReports(): HasMany
    {
        return $this->hasMany(PklMonitoringReport::class, 'teacher_id');
    }

    /** @var array<int, bool> */
    protected static array $pklSupervisorMemo = [];

    /** @var array<int, array{placement_ids: array<int, int>, student_ids: array<int, int>, dudi_ids: array<int, int>, classroom_ids: array<int, int>}> */
    protected static array $supervisedPklSummaryMemo = [];

    /** @var array<int, bool> */
    protected static array $hasActivePklDudiMemo = [];

    /** @var array<int, array<int, int>> */
    protected static array $managedDudiIdsMemo = [];

    /** @var array<int, bool> */
    protected static array $hasPklPlacementMemo = [];

    /** @var array<int, bool> */
    protected static array $hasPklJournalsMemo = [];

    /** @var array<int, array<int, int>> */
    protected static array $pivotClassroomIdsMemo = [];

    public static function clearPklMemoCache(): void
    {
        static::$pklSupervisorMemo = [];
        static::$supervisedPklSummaryMemo = [];
        static::$hasActivePklDudiMemo = [];
        static::$managedDudiIdsMemo = [];
        static::$hasPklPlacementMemo = [];
        static::$hasPklJournalsMemo = [];
        static::$pivotClassroomIdsMemo = [];
    }

    /**
     * Mengembalikan daftar ID kelas dari tabel pivot user_class (di-memoize per request).
     *
     * @return array<int, int>
     */
    public function getPivotClassroomIds(): array
    {
        if ($this->relationLoaded('classrooms')) {
            return $this->classrooms->pluck('id')->map(fn ($id) => (int) $id)->all();
        }

        if (! array_key_exists($this->id, static::$pivotClassroomIdsMemo)) {
            static::$pivotClassroomIdsMemo[$this->id] = $this->classrooms()
                ->pluck('classrooms.id')
                ->map(fn ($id) => (int) $id)
                ->all();
        }

        return static::$pivotClassroomIdsMemo[$this->id];
    }

    public function hasPklPlacement(): bool
    {
        if (! array_key_exists($this->id, static::$hasPklPlacementMemo)) {
            static::$hasPklPlacementMemo[$this->id] = $this->pklPlacements()->exists();
        }

        return static::$hasPklPlacementMemo[$this->id];
    }

    public function hasPklJournals(): bool
    {
        if (! array_key_exists($this->id, static::$hasPklJournalsMemo)) {
            static::$hasPklJournalsMemo[$this->id] = $this->pklJournals()->exists();
        }

        return static::$hasPklJournalsMemo[$this->id];
    }

    public function managedDudis(): HasMany
    {
        return $this->hasMany(Dudi::class, 'industry_mentor_user_id');
    }

    /**
     * Mengembalikan daftar ID DUDI yang dikelola Pembimbing Industri (di-memoize per request).
     *
     * @return array<int, int>
     */
    public function getManagedDudiIds(): array
    {
        if (! $this->isIndustryMentor()) {
            return [];
        }

        if (! array_key_exists($this->id, static::$managedDudiIdsMemo)) {
            static::$managedDudiIdsMemo[$this->id] = $this->managedDudis()
                ->pluck('id')
                ->map(fn ($id) => (int) $id)
                ->all();
        }

        return static::$managedDudiIdsMemo[$this->id];
    }

    public function isIndustryMentor(): bool
    {
        return $this->hasRole('Pembimbing Industri') || $this->role?->name === 'Pembimbing Industri';
    }

    /**
     * Ringkasan penempatan PKL non-dibatalkan yang diampu guru pembimbing (di-memoize per request, 0 model hydration).
     *
     * @return array{placement_ids: array<int, int>, student_ids: array<int, int>, dudi_ids: array<int, int>, classroom_ids: array<int, int>}
     */
    public function getSupervisedPklSummary(): array
    {
        if ($this->isIndustryMentor() || $this->hasRole('Siswa') || $this->role?->name === 'Siswa') {
            return [
                'placement_ids' => [],
                'student_ids' => [],
                'dudi_ids' => [],
                'classroom_ids' => [],
            ];
        }

        if (! array_key_exists($this->id, static::$supervisedPklSummaryMemo)) {
            $rows = PklPlacement::query()
                ->toBase()
                ->leftJoin('users', 'users.id', '=', 'pkl_placements.student_id')
                ->where('pkl_placements.supervisor_teacher_id', $this->id)
                ->where('pkl_placements.status', '!=', 'Dibatalkan')
                ->get([
                    'pkl_placements.id',
                    'pkl_placements.student_id',
                    'pkl_placements.dudi_id',
                    'users.classroom_id',
                ]);

            $placementIds = [];
            $studentIds = [];
            $dudiIds = [];
            $classroomIds = [];

            foreach ($rows as $row) {
                if ($row->id !== null) {
                    $placementIds[(int) $row->id] = (int) $row->id;
                }
                if ($row->student_id !== null) {
                    $studentIds[(int) $row->student_id] = (int) $row->student_id;
                }
                if ($row->dudi_id !== null) {
                    $dudiIds[(int) $row->dudi_id] = (int) $row->dudi_id;
                }
                if ($row->classroom_id !== null) {
                    $classroomIds[(int) $row->classroom_id] = (int) $row->classroom_id;
                }
            }

            static::$supervisedPklSummaryMemo[$this->id] = [
                'placement_ids' => array_values($placementIds),
                'student_ids' => array_values($studentIds),
                'dudi_ids' => array_values($dudiIds),
                'classroom_ids' => array_values($classroomIds),
            ];
            static::$pklSupervisorMemo[$this->id] = ! empty($placementIds);
        }

        return static::$supervisedPklSummaryMemo[$this->id];
    }

    public function hasActivePklPlacementWithDudi(): bool
    {
        if (! ($this->hasRole('Siswa') || $this->role?->name === 'Siswa')) {
            return false;
        }

        if (! array_key_exists($this->id, static::$hasActivePklDudiMemo)) {
            static::$hasActivePklDudiMemo[$this->id] = PklPlacement::query()
                ->where('student_id', $this->id)
                ->where('status', 'Aktif')
                ->whereNotNull('dudi_id')
                ->exists();
        }

        return static::$hasActivePklDudiMemo[$this->id];
    }

    public function isPklSupervisor(): bool
    {
        if ($this->isIndustryMentor() || $this->hasRole('Siswa') || $this->role?->name === 'Siswa') {
            return false;
        }

        if (! array_key_exists($this->id, static::$pklSupervisorMemo)) {
            $summary = $this->getSupervisedPklSummary();
            static::$pklSupervisorMemo[$this->id] = ! empty($summary['placement_ids']);
        }

        return static::$pklSupervisorMemo[$this->id];
    }
}
