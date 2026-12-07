<?php

namespace App\Filament\Widgets;

use App\Models\AcademicYear;
use App\Models\ClassLevel;
use App\Models\Classroom;
use App\Models\Journal;
use App\Models\Major;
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

class WakaScheduleWidget extends Widget
{
    protected string $view = 'filament.widgets.waka-schedule-widget';

    protected int|string|array $columnSpan = 'full';

    protected static ?int $sort = 3;

    public ?string $selectedMajor = 'ALL';

    public ?string $selectedGrade = 'ALL';

    public ?string $selectedClassroom = 'ALL';

    public ?int $selectedAcademicYearId = null;

    public ?string $selectedDate = null;

    public ?string $selectedDay = null;

    public ?string $selectedCycle = null;

    public ?string $selectedStatus = 'ALL';

    public int $page = 1;

    public int $perPage = 25;

    public static function canView(): bool
    {
        /** @var User|null $user */
        $user = Auth::user() ?? Filament::auth()?->user();
        if (! $user) {
            return false;
        }

        if ($user->hasRole('Super Admin') || $user->role?->name === 'Super Admin') {
            return true;
        }

        if (PermissionHelper::exists('View:WakaScheduleWidget')) {
            return $user->can('View:WakaScheduleWidget');
        }

        return $user->hasRole('Waka Kurikulum') || $user->role?->name === 'Waka Kurikulum';
    }

    public function mount(): void
    {
        $config = SystemConfiguration::current();
        $this->selectedCycle = $config->active_cycle ?? 'Putaran 1';

        $activeYear = AcademicYear::getActive() ?? AcademicYear::first();
        $this->selectedAcademicYearId = $activeYear?->id;

        $today = Carbon::today();
        if ($activeYear && $activeYear->start_date && $activeYear->end_date) {
            if ($today->betweenIncluded($activeYear->start_date, $activeYear->end_date)) {
                $this->selectedDate = $today->toDateString();
            } else {
                $this->selectedDate = $activeYear->start_date->toDateString();
            }
        } else {
            $this->selectedDate = $today->toDateString();
        }

        $dayIndex = Carbon::parse($this->selectedDate)->dayOfWeekIso;
        if ($dayIndex >= 6) {
            $nextMonday = Carbon::parse($this->selectedDate)->startOfWeek()->addWeek();
            if (! $activeYear || ! $activeYear->end_date || $nextMonday->lessThanOrEqualTo($activeYear->end_date)) {
                $this->selectedDate = $nextMonday->toDateString();
            } else {
                $this->selectedDate = Carbon::parse($this->selectedDate)->previous(Carbon::FRIDAY)->toDateString();
            }
            $dayIndex = Carbon::parse($this->selectedDate)->dayOfWeekIso;
        }

        $this->selectedDay = match ($dayIndex) {
            1 => 'Senin',
            2 => 'Selasa',
            3 => 'Rabu',
            4 => 'Kamis',
            5 => 'Jumat',
            default => 'Senin',
        };
    }

    public function updatedSelectedAcademicYearId(): void
    {
        $selectedYear = AcademicYear::find($this->selectedAcademicYearId);
        $today = Carbon::today();

        if ($selectedYear && $selectedYear->start_date && $selectedYear->end_date) {
            if ($today->betweenIncluded($selectedYear->start_date, $selectedYear->end_date)) {
                $this->selectedDate = $today->toDateString();
            } else {
                $this->selectedDate = $selectedYear->start_date->toDateString();
            }
        } else {
            $this->selectedDate = $today->toDateString();
        }

        $this->updatedSelectedDate($this->selectedDate);
    }

    public function setMajor(string $major): void
    {
        $this->selectedMajor = $major;
        $this->selectedClassroom = 'ALL';
        $this->page = 1;
    }

    public function setGrade(string $grade): void
    {
        $this->selectedGrade = $grade;
        $this->selectedClassroom = 'ALL';
        $this->page = 1;
    }

    public function updatedSelectedGrade(): void
    {
        $this->selectedClassroom = 'ALL';
        $this->page = 1;
    }

    public function updatedSelectedClassroom(): void
    {
        $this->page = 1;
    }

    public function updatedSelectedCycle(): void
    {
        $this->page = 1;
    }

    public function updatedSelectedStatus(): void
    {
        $this->page = 1;
    }

    public function updatedSelectedDate(?string $date): void
    {
        if (filled($date)) {
            try {
                $parsedDate = Carbon::parse($date)->startOfDay();
                $selectedYear = AcademicYear::find($this->selectedAcademicYearId);

                // Batasi tanggal agar tidak keluar dari periode awal s/d akhir tahun ajaran
                if ($selectedYear && $selectedYear->start_date && $parsedDate->isBefore($selectedYear->start_date)) {
                    $parsedDate = $selectedYear->start_date->copy();
                    $this->selectedDate = $parsedDate->toDateString();
                } elseif ($selectedYear && $selectedYear->end_date && $parsedDate->isAfter($selectedYear->end_date)) {
                    $parsedDate = $selectedYear->end_date->copy();
                    $this->selectedDate = $parsedDate->toDateString();
                }

                $dayIndex = $parsedDate->dayOfWeekIso;
                $mappedDay = match ($dayIndex) {
                    1 => 'Senin',
                    2 => 'Selasa',
                    3 => 'Rabu',
                    4 => 'Kamis',
                    5 => 'Jumat',
                    default => null,
                };
                if ($mappedDay) {
                    $this->selectedDay = $mappedDay;
                }
            } catch (\Throwable) {
                // Ignore invalid date input
            }
        }
    }

    public function updatedSelectedDay(?string $day): void
    {
        $dayOffset = match ($day) {
            'Senin' => 0,
            'Selasa' => 1,
            'Rabu' => 2,
            'Kamis' => 3,
            'Jumat' => 4,
            default => null,
        };

        if ($dayOffset === null) {
            return;
        }

        $baseDate = filled($this->selectedDate)
            ? Carbon::parse($this->selectedDate)->startOfDay()
            : Carbon::today();
        $targetDate = $baseDate->copy()->startOfWeek()->addDays($dayOffset);

        $selectedYear = AcademicYear::find($this->selectedAcademicYearId);
        if ($selectedYear && $selectedYear->start_date && $targetDate->isBefore($selectedYear->start_date)) {
            $targetDate = $selectedYear->start_date->copy();
        } elseif ($selectedYear && $selectedYear->end_date && $targetDate->isAfter($selectedYear->end_date)) {
            $targetDate = $selectedYear->end_date->copy();
        }

        $this->selectedDate = $targetDate->toDateString();
    }

    public function setDay(string $day): void
    {
        $this->selectedDay = $day;
        $this->updatedSelectedDay($day);
    }

    public function setStatus(string $status): void
    {
        $this->selectedStatus = $status;
        $this->page = 1;
    }

    public function previousPage(): void
    {
        if ($this->page > 1) {
            $this->page--;
        }
    }

    public function nextPage(int $lastPage): void
    {
        if ($this->page < $lastPage) {
            $this->page++;
        }
    }

    public function resetFilters(): void
    {
        $this->selectedMajor = 'ALL';
        $this->selectedGrade = 'ALL';
        $this->selectedClassroom = 'ALL';
        $this->selectedStatus = 'ALL';
        $this->page = 1;
        $this->mount();
    }

    protected function getViewData(): array
    {
        $config = SystemConfiguration::current();
        $academicYears = AcademicYear::orderByDesc('is_active')->orderByDesc('name')->get();
        $selectedYear = AcademicYear::find($this->selectedAcademicYearId)
            ?? AcademicYear::getActive()
            ?? $academicYears->first();

        $minDate = $selectedYear?->start_date?->toDateString();
        $maxDate = $selectedYear?->end_date?->toDateString();

        $targetDate = filled($this->selectedDate)
            ? Carbon::parse($this->selectedDate)->startOfDay()
            : Carbon::today();

        // Pastikan targetDate berada dalam rentang tahun ajaran yang dipilih jika batas tanggal ada
        if ($selectedYear && $selectedYear->start_date && $targetDate->isBefore($selectedYear->start_date)) {
            $targetDate = $selectedYear->start_date->copy()->startOfDay();
            $this->selectedDate = $targetDate->toDateString();
        } elseif ($selectedYear && $selectedYear->end_date && $targetDate->isAfter($selectedYear->end_date)) {
            $targetDate = $selectedYear->end_date->copy()->startOfDay();
            $this->selectedDate = $targetDate->toDateString();
        }

        $now = Carbon::now();
        $isFuture = $targetDate->isFuture();
        $isToday = $targetDate->isToday();

        $majors = Major::orderBy('code')->get();
        $grades = ClassLevel::orderBy('level')->get();

        $classroomsQuery = Classroom::query()->orderBy('name');
        if ($this->selectedMajor && $this->selectedMajor !== 'ALL') {
            $classroomsQuery->forMajor($this->selectedMajor);
        }
        if ($this->selectedGrade && $this->selectedGrade !== 'ALL') {
            $classroomsQuery->forGrade($this->selectedGrade);
        }
        $classrooms = $classroomsQuery->get();

        $query = Schedule::with([
            'subject',
            'classroom.major',
            'classroom.classLevel',
            'classroom.rombel',
            'teacher',
            'room',
        ])
            ->where('day_of_week', $this->selectedDay ?? 'Senin')
            ->where('cycle_type', $this->selectedCycle ?? $config->active_cycle);

        if ($this->selectedAcademicYearId) {
            $query->where('academic_year_id', $this->selectedAcademicYearId);
        }

        if ($this->selectedMajor && $this->selectedMajor !== 'ALL') {
            $query->forMajor($this->selectedMajor);
        }

        if ($this->selectedGrade && $this->selectedGrade !== 'ALL') {
            $query->forGrade($this->selectedGrade);
        }

        if ($this->selectedClassroom && $this->selectedClassroom !== 'ALL') {
            $query->where('classroom_id', $this->selectedClassroom);
        }

        $daySessions = SchoolSession::getSessionsForDay($this->selectedDay ?? 'Senin');
        $calendarService = app(AcademicCalendarService::class);
        $targetDateStr = $targetDate->toDateString();
        $exclusionsMap = $calendarService->buildExclusionsLookupMap($targetDateStr, $targetDateStr, $this->selectedAcademicYearId);

        $rawSchedules = $query->orderBy('start_time')->get();
        $scheduleIds = $rawSchedules->pluck('id')->filter()->all();
        $journalsBySchedule = ! empty($scheduleIds)
            ? Journal::whereIn('schedule_id', $scheduleIds)
                ->whereDate('date', $targetDateStr)
                ->get()
                ->keyBy('schedule_id')
            : collect();

        $allSchedules = $rawSchedules->map(function (Schedule $schedule) use ($targetDate, $targetDateStr, $now, $isFuture, $isToday, $daySessions, $journalsBySchedule, $calendarService, $exclusionsMap) {
            $journal = $journalsBySchedule->get($schedule->id);
            $hasJournal = $journal !== null;

            $startSession = $schedule->start_session ? ($daySessions[$schedule->start_session] ?? null) : null;
            $endSession = $schedule->end_session ? ($daySessions[$schedule->end_session] ?? null) : null;

            $startTimeStr = $startSession ? $startSession['start'] : substr((string) $schedule->start_time, 0, 5);
            $endTimeStr = $endSession ? $endSession['end'] : substr((string) $schedule->end_time, 0, 5);

            $gradeName = $schedule->classroom?->classLevel?->name;
            $kbmDisabledReason = $calendarService->getKbmDisabledReason($targetDateStr, $gradeName, $exclusionsMap);
            $isKbmDisabled = $kbmDisabledReason !== null;

            $scheduleEndDateTime = Carbon::parse($targetDate->toDateString().' '.$endTimeStr);
            $isScheduleFuture = $isFuture || ($isToday && $now->lessThanOrEqualTo($scheduleEndDateTime));
            $isScheduleWithinDeadline = $isToday && $now->lessThanOrEqualTo($scheduleEndDateTime->copy()->addDay());

            if ($hasJournal) {
                $status = 'filled';
                $statusLabel = 'Sudah diisi';
                $isExpired = false;
            } elseif ($isKbmDisabled) {
                $status = $kbmDisabledReason['category'] === 'pkl' ? 'pkl' : 'kbm_disabled';
                $statusLabel = $kbmDisabledReason['badge_label'];
                $isExpired = false;
            } elseif ($isScheduleFuture || $isScheduleWithinDeadline) {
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
                'journal_id' => $journal?->id,
                'start_time' => $startTimeStr,
                'end_time' => $endTimeStr,
                'start_session' => $schedule->start_session,
                'end_session' => $schedule->end_session,
                'session_label' => $schedule->start_session && $schedule->end_session
                    ? ($schedule->start_session === $schedule->end_session ? "Jam ke - {$schedule->start_session}" : "Jam ke {$schedule->start_session} - {$schedule->end_session}")
                    : null,
                'subject_name' => $schedule->subject?->name ?? '-',
                'teacher_name' => $schedule->teacher?->full_name ?? '-',
                'classroom_name' => $schedule->classroom?->name ?? '-',
                'major_code' => $schedule->classroom?->major?->code ?? '-',
                'grade_name' => $gradeName ?? '-',
                'room_name' => $schedule->room?->name ?? '-',
                'teaching_material' => $journal?->teaching_material,
                'has_journal' => $hasJournal,
                'is_expired' => $isExpired,
                'is_overdue' => $isExpired,
                'is_kbm_disabled' => $isKbmDisabled,
                'kbm_disabled_reason' => $kbmDisabledReason,
                'status' => $status,
                'status_label' => $statusLabel,
            ];
        });

        // Quick stats per major
        $majorStats = $majors->map(function ($major) use ($config) {
            $countQuery = Schedule::where('day_of_week', $this->selectedDay ?? 'Senin')
                ->where('cycle_type', $this->selectedCycle ?? $config->active_cycle)
                ->forMajor($major->code);

            if ($this->selectedAcademicYearId) {
                $countQuery->where('academic_year_id', $this->selectedAcademicYearId);
            }

            return [
                'code' => $major->code,
                'name' => $major->name,
                'count' => $countQuery->count(),
            ];
        });

        $totalSchedules = $allSchedules->count();
        $filledCount = $allSchedules->where('has_journal', true)->count();
        $notFilledCount = $allSchedules->where('is_expired', true)->count();
        $unfilledCount = $allSchedules->where('has_journal', false)->where('is_expired', false)->where('is_kbm_disabled', false)->count();
        $exemptedCount = $allSchedules->where('has_journal', false)->where('is_kbm_disabled', true)->count();

        $filteredSchedules = match ($this->selectedStatus) {
            'filled' => $allSchedules->where('has_journal', true)->values(),
            'unfilled' => $allSchedules->where('has_journal', false)->where('is_expired', false)->where('is_kbm_disabled', false)->values(),
            'kbm_disabled' => $allSchedules->where('has_journal', false)->where('is_kbm_disabled', true)->values(),
            'not_filled', 'overdue' => $allSchedules->where('is_expired', true)->values(),
            default => $allSchedules,
        };

        $filteredTotal = $filteredSchedules->count();
        $lastPage = max(1, (int) ceil($filteredTotal / $this->perPage));
        $currentPage = min(max(1, $this->page), $lastPage);
        $this->page = $currentPage;

        $schedules = $filteredSchedules->forPage($currentPage, $this->perPage)->values();
        $pageFrom = $filteredTotal > 0 ? (($currentPage - 1) * $this->perPage) + 1 : 0;
        $pageTo = min($currentPage * $this->perPage, $filteredTotal);

        return [
            'schedules' => $schedules,
            'filteredTotal' => $filteredTotal,
            'currentPage' => $currentPage,
            'lastPage' => $lastPage,
            'pageFrom' => $pageFrom,
            'pageTo' => $pageTo,
            'academicYears' => $academicYears,
            'selectedYear' => $selectedYear,
            'minDate' => $minDate,
            'maxDate' => $maxDate,
            'majors' => $majors,
            'grades' => $grades,
            'classrooms' => $classrooms,
            'majorStats' => $majorStats,
            'totalSchedules' => $totalSchedules,
            'filledCount' => $filledCount,
            'unfilledCount' => $unfilledCount,
            'notFilledCount' => $notFilledCount,
            'exemptedCount' => $exemptedCount,
            'overdueCount' => $notFilledCount,
            'activeCycle' => $config->active_cycle,
            'formattedDate' => $targetDate->translatedFormat('d M Y'),
        ];
    }
}
