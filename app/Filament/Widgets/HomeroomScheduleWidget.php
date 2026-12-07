<?php

namespace App\Filament\Widgets;

use App\Models\AcademicYear;
use App\Models\ClassLevel;
use App\Models\Classroom;
use App\Models\Journal;
use App\Models\Schedule;
use App\Models\SchoolSession;
use App\Models\SystemConfiguration;
use App\Models\User;
use App\Services\AcademicCalendarService;
use App\Support\PermissionHelper;
use Carbon\Carbon;
use Filament\Facades\Filament;
use Filament\Widgets\Widget;
use Illuminate\Support\Facades\Auth;

class HomeroomScheduleWidget extends Widget
{
    protected string $view = 'filament.widgets.homeroom-schedule-widget';

    protected int|string|array $columnSpan = 'full';

    protected static ?int $sort = 3;

    public ?string $selectedGrade = 'ALL';

    public ?int $selectedClassroomId = null;

    public ?string $selectedDay = null;

    public static function canView(): bool
    {
        /** @var User|null $user */
        $user = Auth::user() ?? Filament::auth()?->user();
        if (! $user) {
            return false;
        }

        $isHomeroomOrBk = $user->hasAnyRole(['Wali Kelas', 'Guru BK'])
            || in_array($user->role?->name, ['Wali Kelas', 'Guru BK']);

        if (! $isHomeroomOrBk) {
            return false;
        }

        if (PermissionHelper::exists('View:HomeroomScheduleWidget')) {
            return $user->can('View:HomeroomScheduleWidget');
        }

        return true;
    }

    public function mount(): void
    {
        /** @var User|null $user */
        $user = Auth::user();
        $firstClass = $user?->classrooms()->first();
        if ($firstClass) {
            $this->selectedClassroomId = $firstClass->id;
            $this->selectedGrade = $firstClass->classLevel?->name ?? 'ALL';
        }

        $dayIndex = Carbon::now()->dayOfWeekIso;
        $this->selectedDay = match ($dayIndex) {
            1 => 'Senin',
            2 => 'Selasa',
            3 => 'Rabu',
            4 => 'Kamis',
            5 => 'Jumat',
            default => 'Senin',
        };
    }

    public function setGrade(string $grade): void
    {
        $this->selectedGrade = $grade;
        $this->selectedClassroomId = null;
    }

    public function setClassroom(?int $classroomId): void
    {
        $this->selectedClassroomId = $classroomId;
    }

    protected function getViewData(): array
    {
        /** @var User|null $user */
        $user = Auth::user();
        if (! $user) {
            return [
                'schedules' => collect(),
                'grades' => collect(),
                'classrooms' => collect(),
                'activeCycle' => 'Putaran 1',
            ];
        }

        $config = SystemConfiguration::current();
        $today = Carbon::today();
        $now = Carbon::now();
        $currentDayIso = $now->dayOfWeekIso;

        $selectedDayName = $this->selectedDay ?? match ($currentDayIso) {
            1 => 'Senin',
            2 => 'Selasa',
            3 => 'Rabu',
            4 => 'Kamis',
            5 => 'Jumat',
            default => 'Senin',
        };

        $targetDayIndex = match ($selectedDayName) {
            'Senin' => 1,
            'Selasa' => 2,
            'Rabu' => 3,
            'Kamis' => 4,
            'Jumat' => 5,
            default => 1,
        };

        // Jika hari ini akhir pekan (Sabtu/Minggu), wali kelas melihat jadwal minggu depan yang akan datang
        if ($currentDayIso >= 6) {
            $weekStart = $today->copy()->startOfWeek()->addWeek();
        } else {
            $weekStart = $today->copy()->startOfWeek();
        }

        $targetDate = $weekStart->copy()->addDays($targetDayIndex - 1)->startOfDay();

        $isSuperAdminOrWaka = $user->hasRole('Super Admin')
            || $user->role?->name === 'Super Admin'
            || $user->hasRole('Waka Kurikulum')
            || $user->role?->name === 'Waka Kurikulum';

        $isBk = $user->hasRole('Guru BK') || $user->role?->name === 'Guru BK';

        // Get accessible classrooms
        $userClassrooms = $user->classrooms;
        if ($userClassrooms->isEmpty() && $user->classroom_id && $user->classroom) {
            $userClassrooms = collect([$user->classroom]);
        }

        if (! $isSuperAdminOrWaka) {
            if ($userClassrooms->isNotEmpty()) {
                $allGrades = ClassLevel::whereHas('classrooms', fn ($q) => $q->whereIn('id', $userClassrooms->pluck('id')))->orderBy('level')->get();
                $availableClassroomsQuery = Classroom::whereIn('id', $userClassrooms->pluck('id'));
            } else {
                $allGrades = collect();
                $availableClassroomsQuery = Classroom::whereRaw('1 = 0');
            }
        } else {
            $allGrades = ClassLevel::orderBy('level')->get();
            $availableClassroomsQuery = Classroom::query();
        }

        $activeAcademicYearId = AcademicYear::getActiveId();

        if ($this->selectedGrade && $this->selectedGrade !== 'ALL') {
            $availableClassroomsQuery->forGrade($this->selectedGrade);
        }

        $availableClassrooms = $availableClassroomsQuery->orderBy('name')->get();

        if ($availableClassrooms->isNotEmpty() && ! $availableClassrooms->contains('id', $this->selectedClassroomId)) {
            $this->selectedClassroomId = $availableClassrooms->first()->id;
        } elseif ($availableClassrooms->isEmpty()) {
            $this->selectedClassroomId = null;
        }

        $query = Schedule::with(['subject', 'classroom.classLevel', 'classroom.major', 'teacher', 'room'])
            ->where('cycle_type', $config->active_cycle)
            ->where('day_of_week', $selectedDayName);

        if ($activeAcademicYearId) {
            $query->where('academic_year_id', $activeAcademicYearId);
        }

        if (! $isSuperAdminOrWaka) {
            if ($userClassrooms->isEmpty()) {
                $query->whereRaw('1 = 0');
            } elseif ($this->selectedClassroomId && $userClassrooms->contains('id', $this->selectedClassroomId)) {
                $query->where('classroom_id', $this->selectedClassroomId);
            } else {
                $query->whereIn('classroom_id', $userClassrooms->pluck('id'));
            }
        } else {
            if ($this->selectedClassroomId) {
                $query->where('classroom_id', $this->selectedClassroomId);
            } elseif ($this->selectedGrade && $this->selectedGrade !== 'ALL') {
                $query->forGrade($this->selectedGrade);
            }
        }

        $rawSchedules = $query->orderBy('start_time')->get();
        $scheduleIds = $rawSchedules->pluck('id')->filter()->all();

        $filledScheduleIds = ! empty($scheduleIds)
            ? Journal::whereIn('schedule_id', $scheduleIds)
                ->whereDate('date', $targetDate)
                ->pluck('id', 'schedule_id')
                ->toArray()
            : [];

        $daySessions = SchoolSession::getSessionsForDay($selectedDayName);
        $calendarService = app(AcademicCalendarService::class);
        $targetDateStr = $targetDate->toDateString();
        $exclusionsMap = $calendarService->buildExclusionsLookupMap($targetDateStr, $targetDateStr, $activeAcademicYearId);

        $schedules = $rawSchedules->map(function (Schedule $schedule) use ($now, $targetDate, $targetDateStr, $filledScheduleIds, $daySessions, $user, $calendarService, $exclusionsMap) {
            $journalId = $filledScheduleIds[$schedule->id] ?? null;
            $hasJournal = $journalId !== null;

            $startSession = $schedule->start_session ? ($daySessions[$schedule->start_session] ?? null) : null;
            $endSession = $schedule->end_session ? ($daySessions[$schedule->end_session] ?? null) : null;

            $startTimeStr = $startSession ? $startSession['start'] : substr((string) $schedule->start_time, 0, 5);
            $endTimeStr = $endSession ? $endSession['end'] : substr((string) $schedule->end_time, 0, 5);

            $gradeName = $schedule->classroom?->classLevel?->name;
            $kbmDisabledReason = $calendarService->getKbmDisabledReason($targetDateStr, $gradeName, $exclusionsMap);
            $isKbmDisabled = $kbmDisabledReason !== null;

            $scheduleStartDateTime = Carbon::parse($targetDate->toDateString().' '.$startTimeStr);
            $scheduleEndDateTime = Carbon::parse($targetDate->toDateString().' '.$endTimeStr);
            $isFuture = $targetDate->isFuture();
            $isToday = $targetDate->isToday();

            $isCurrent = ! $isKbmDisabled && $isToday && $now->between($scheduleStartDateTime, $scheduleEndDateTime);
            $isUserTeacher = $user && ($schedule->teacher_id === $user->id);

            // Jika hari sekarang < hari jadwal atau masih dalam batas tenggat 1 hari -> Belum diisi
            // Jika kelas sedang PKL / Non-KBM -> Bebas Jurnal
            // Jika jadwal sudah terlewat > 1 hari dan tidak mengisi -> Tidak Mengisi Jurnal
            if ($hasJournal) {
                $status = 'filled';
                $statusLabel = 'Sudah diisi';
                $isExpired = false;
            } elseif ($isKbmDisabled) {
                $status = $kbmDisabledReason['category'] === 'pkl' ? 'pkl' : 'kbm_disabled';
                $statusLabel = $kbmDisabledReason['badge_label'];
                $isExpired = false;
            } elseif ($isFuture || ($isToday && $now->lessThanOrEqualTo($scheduleEndDateTime->copy()->addDay()))) {
                $status = 'unfilled';
                $statusLabel = 'Belum diisi';
                $isExpired = false;
            } else {
                $status = 'not_filled';
                $statusLabel = 'Tidak mengisi jurnal';
                $isExpired = true;
            }

            return [
                'id' => $schedule->id,
                'start_time' => $startTimeStr,
                'end_time' => $endTimeStr,
                'start_session' => $schedule->start_session,
                'end_session' => $schedule->end_session,
                'session_label' => $schedule->start_session && $schedule->end_session
                    ? ($schedule->start_session === $schedule->end_session ? "Jam ke - {$schedule->start_session}" : "Jam ke {$schedule->start_session} - {$schedule->end_session}")
                    : null,
                'subject_name' => $schedule->subject?->name ?? '-',
                'classroom_name' => $schedule->classroom?->name ?? '-',
                'teacher_name' => $schedule->teacher?->full_name ?? '-',
                'room_name' => $schedule->room?->name ?? '-',
                'has_journal' => $hasJournal,
                'is_expired' => $isExpired,
                'is_overdue' => $isExpired,
                'is_kbm_disabled' => $isKbmDisabled,
                'kbm_disabled_reason' => $kbmDisabledReason,
                'is_current' => $isCurrent,
                'is_user_teacher' => $isUserTeacher,
                'status' => $status,
                'status_label' => $statusLabel,
            ];
        });

        return [
            'schedules' => $schedules,
            'grades' => $allGrades,
            'availableClassrooms' => $availableClassrooms,
            'activeCycle' => $config->active_cycle,
            'totalCount' => $schedules->count(),
            'filledCount' => $schedules->where('has_journal', true)->count(),
            'unfilledCount' => $schedules->where('has_journal', false)->where('is_expired', false)->where('is_kbm_disabled', false)->count(),
            'notFilledCount' => $schedules->where('is_expired', true)->count(),
        ];
    }
}
