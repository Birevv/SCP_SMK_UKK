<?php

namespace App\Filament\Pages;

use App\Filament\Resources\PklJournals\PklJournalResource;
use App\Models\Classroom;
use App\Models\Dudi;
use App\Models\LeaveRequest;
use App\Models\PklJournal;
use App\Models\PklPlacement;
use App\Models\User;
use App\Services\PklService;
use App\Support\PermissionHelper;
use BackedEnum;
use Carbon\Carbon;
use Filament\Facades\Filament;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Pages\Page;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use UnitEnum;

class PklMonitoring extends Page implements HasForms
{
    use InteractsWithForms;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-chart-bar-square';

    protected static ?string $navigationLabel = 'Dashboard PKL';

    protected static ?string $title = 'Dashboard PKL';

    protected static string|UnitEnum|null $navigationGroup = 'Manajemen PKL';

    protected static ?int $navigationSort = 1;

    protected string $view = 'filament.pages.pkl-monitoring';

    public ?string $selectedDate = null;

    public int|string|null $classroomId = null;

    public int|string|null $dudiId = null;

    public string $fillStatus = 'all'; // all, filled, unfilled

    protected ?Collection $cachedBasePlacements = null;

    public function mount(): void
    {
        $this->selectedDate = Carbon::today('Asia/Jakarta')->toDateString();
    }

    public static function canAccess(): bool
    {
        /** @var User|null $user */
        $user = Filament::auth()?->user() ?? Auth::user();
        if (! $user) {
            return false;
        }

        if (PermissionHelper::exists('View:PklMonitoring') && ! $user->can('View:PklMonitoring')) {
            return false;
        }

        if ($user->hasAnyRole(['Super Admin', 'Waka Kurikulum'])
            || in_array($user->role?->name, ['Super Admin', 'Waka Kurikulum'], true)
            || $user->isIndustryMentor()) {
            return true;
        }

        if ($user->hasAnyRole(['Guru', 'Wali Kelas', 'Guru BK'])
            || in_array($user->role?->name, ['Guru', 'Wali Kelas', 'Guru BK'], true)) {
            return $user->isPklSupervisor();
        }

        return PermissionHelper::exists('View:PklMonitoring') && $user->can('View:PklMonitoring');
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                DatePicker::make('selectedDate')
                    ->label('Tanggal Pantauan')
                    ->default(fn () => Carbon::today('Asia/Jakarta')->toDateString())
                    ->native(false)
                    ->displayFormat('d M Y')
                    ->live(),

                Select::make('classroomId')
                    ->label('Filter Kelas')
                    ->placeholder('Semua Kelas')
                    ->options(fn () => $this->availableClassrooms->pluck('name', 'id')->all())
                    ->searchable()
                    ->live(),

                Select::make('dudiId')
                    ->label('Filter DUDI / Industri')
                    ->placeholder('Semua DUDI')
                    ->options(fn () => $this->availableDudis->pluck('name', 'id')->all())
                    ->searchable()
                    ->live(),

                Select::make('fillStatus')
                    ->label('Status Pengisian')
                    ->options([
                        'all' => 'Semua Siswa',
                        'filled' => 'Sudah Isi Jurnal',
                        'unfilled' => 'Belum Isi Jurnal',
                    ])
                    ->default('all')
                    ->selectablePlaceholder(false)
                    ->live(),
            ])
            ->columns([
                'default' => 1,
                'sm' => 2,
                'lg' => 4,
            ]);
    }

    protected function basePlacementsQuery(): Builder
    {
        $query = PklPlacement::query()
            ->where('status', 'Aktif')
            ->with(['student.classroom.classLevel', 'student.activeClassrooms.classLevel', 'dudi', 'supervisorTeacher']);

        /** @var User|null $user */
        $user = Auth::user();
        if (! $user) {
            return $query->whereRaw('1 = 0');
        }

        $isAdmin = $user->hasAnyRole(['Super Admin', 'Waka Kurikulum'])
            || in_array($user->role?->name, ['Super Admin', 'Waka Kurikulum'], true);

        if ($isAdmin) {
            return $query;
        }

        if ($user->isIndustryMentor()) {
            $dudiIds = $user->getManagedDudiIds();

            return ! empty($dudiIds)
                ? $query->whereIn('dudi_id', $dudiIds)
                : $query->whereRaw('1 = 0');
        }

        if ($user->hasAnyRole(['Guru', 'Wali Kelas', 'Guru BK'])
            || in_array($user->role?->name, ['Guru', 'Wali Kelas', 'Guru BK'], true)) {
            return $query->where('supervisor_teacher_id', $user->id);
        }

        return $user->can('View:PklMonitoring') ? $query : $query->whereRaw('1 = 0');
    }

    protected function getBasePlacements(): Collection
    {
        if ($this->cachedBasePlacements !== null) {
            return $this->cachedBasePlacements;
        }

        return $this->cachedBasePlacements = $this->basePlacementsQuery()
            ->get()
            ->filter(fn (PklPlacement $p): bool => $p->student !== null && ! $p->student->trashed())
            ->values();
    }

    public function getAvailableClassroomsProperty(): Collection
    {
        return $this->getBasePlacements()
            ->pluck('student.classroom')
            ->filter()
            ->unique('id')
            ->sortBy('name')
            ->values();
    }

    public function getAvailableDudisProperty(): Collection
    {
        return $this->getBasePlacements()
            ->pluck('dudi')
            ->filter()
            ->unique('id')
            ->sortBy('name')
            ->values();
    }

    /**
     * @return array{
     *     rows: array<int, array<string, mixed>>,
     *     stats: array{total: int, filled: int, unfilled: int, percentage: float},
     *     date_label: string
     * }
     */
    public function getMonitoringDataProperty(): array
    {
        try {
            $targetDate = filled($this->selectedDate)
                ? Carbon::parse($this->selectedDate, 'Asia/Jakarta')->startOfDay()
                : Carbon::today('Asia/Jakarta');
        } catch (\Throwable) {
            $targetDate = Carbon::today('Asia/Jakarta');
        }

        $date = $targetDate->toDateString();

        $placements = $this->getBasePlacements()
            ->when(filled($this->dudiId), fn (Collection $col) => $col->where('dudi_id', (int) $this->dudiId))
            ->when(filled($this->classroomId), fn (Collection $col) => $col->filter(
                fn (PklPlacement $p): bool => (int) ($p->student?->classroom?->id ?? $p->student?->classroom_id ?? 0) === (int) $this->classroomId
            ))
            ->sortBy(fn (PklPlacement $p) => $p->student?->full_name ?? '')
            ->values();

        $studentIds = $placements->pluck('student_id')->unique()->all();

        $todayJournals = ! empty($studentIds)
            ? PklJournal::query()
                ->whereIn('student_id', $studentIds)
                ->whereDate('date', $date)
                ->get()
                ->keyBy('student_id')
            : collect();

        $todayActiveLeaves = ! empty($studentIds)
            ? LeaveRequest::query()
                ->whereIn('student_id', $studentIds)
                ->whereIn('status', ['Approved', 'Pending'])
                ->whereDate('start_date', '<=', $date)
                ->whereDate('end_date', '>=', $date)
                ->orderByRaw("CASE WHEN status = 'Approved' THEN 0 ELSE 1 END")
                ->orderByDesc('id')
                ->get(['student_id', 'reason_type', 'status'])
                ->groupBy('student_id')
                ->map(function ($group): string {
                    /** @var LeaveRequest $leave */
                    $leave = $group->first();

                    return LeaveRequest::normalizeReasonType($leave->reason_type) === 'Sakit' ? 'Sakit' : 'Izin';
                })
            : collect();

        $totalCounts = ! empty($studentIds)
            ? PklJournal::query()
                ->whereIn('student_id', $studentIds)
                ->selectRaw('student_id, COUNT(*) as total')
                ->groupBy('student_id')
                ->pluck('total', 'student_id')
            : collect();

        $rows = [];
        $filledCount = 0;
        $pklService = app(PklService::class);
        $unfilledStatusCache = [];

        foreach ($placements as $placement) {
            $student = $placement->student;

            /** @var PklJournal|null $journal */
            $journal = $todayJournals->get($student->id);
            $activeLeaveStatus = $todayActiveLeaves->get($student->id);
            $hasFilled = $journal !== null || $activeLeaveStatus !== null;

            if ($hasFilled) {
                $filledCount++;
            }

            if ($this->fillStatus === 'filled' && ! $hasFilled) {
                continue;
            }
            if ($this->fillStatus === 'unfilled' && $hasFilled) {
                continue;
            }

            if ($journal) {
                $dailyStatus = $pklService->resolveDailyJournalStatus($placement, $journal, $targetDate);
            } elseif ($activeLeaveStatus !== null) {
                $dailyStatus = $pklService->resolveDailyJournalStatus($placement, null, $targetDate, $activeLeaveStatus);
            } else {
                $grade = $pklService->getStudentGrade($student) ?? 'none';
                $cacheKey = $grade.'|'.($placement->academic_year_id ?? 'active').'|'.($placement->end_date?->toDateString() ?? 'none');
                $dailyStatus = $unfilledStatusCache[$cacheKey] ??= $pklService->resolveDailyJournalStatus($placement, null, $targetDate);
            }

            $rows[] = [
                'student_name' => $student->full_name,
                'classroom_name' => $student->classroom?->name ?? '-',
                'dudi_name' => $placement->dudi?->name ?? '-',
                'supervisor_name' => $placement->supervisorTeacher?->full_name ?? '-',
                'has_filled' => $hasFilled,
                'status' => $dailyStatus['status'],
                'status_tone' => $dailyStatus['tone'],
                'work_mode' => $journal?->work_mode,
                'validation_status' => $journal?->validation_status,
                'activity_preview' => $journal?->activity_description,
                'total_filled' => (int) ($totalCounts[$student->id] ?? 0),
                'journal_url' => $journal ? PklJournalResource::getUrl('view', ['record' => $journal]) : null,
            ];
        }

        $total = $placements->count();
        $unfilled = max(0, $total - $filledCount);
        $percentage = $total > 0 ? round(($filledCount / $total) * 100, 1) : 0.0;

        return [
            'rows' => $rows,
            'stats' => [
                'total' => $total,
                'filled' => $filledCount,
                'unfilled' => $unfilled,
                'percentage' => $percentage,
            ],
            'date_label' => $targetDate->copy()->locale('id')->translatedFormat('l, d F Y'),
        ];
    }
}
