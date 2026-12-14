<?php

namespace App\Filament\Widgets;

use App\Filament\Pages\JournalHistory;
use App\Models\AcademicYear;
use App\Models\Journal;
use App\Models\Schedule;
use App\Models\SystemConfiguration;
use App\Models\User;
use App\Services\AcademicCalendarService;
use App\Support\PermissionHelper;
use Carbon\Carbon;
use Filament\Facades\Filament;
use Filament\Widgets\StatsOverviewWidget as BaseWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Illuminate\Support\Facades\Auth;

class TeacherStatsWidget extends BaseWidget
{
    protected static ?int $sort = 1;

    protected ?string $pollingInterval = '15s';

    public static function canView(): bool
    {
        /** @var User|null $user */
        $user = Auth::user() ?? Filament::auth()?->user();
        if (! $user) {
            return false;
        }

        if (! ($user->hasRole('Guru') || $user->role?->name === 'Guru')) {
            return false;
        }

        if (PermissionHelper::exists('View:TeacherStatsWidget')) {
            return $user->can('View:TeacherStatsWidget');
        }

        return true;
    }

    protected function getStats(): array
    {
        /** @var User|null $user */
        $user = Auth::user();
        if (! $user) {
            return [];
        }

        $today = Carbon::today();
        $dayName = match (Carbon::now()->dayOfWeekIso) {
            1 => 'Senin',
            2 => 'Selasa',
            3 => 'Rabu',
            4 => 'Kamis',
            5 => 'Jumat',
            default => null,
        };
        $activeCycle = SystemConfiguration::current()->active_cycle;

        $todayStr = $today->toDateString();
        $calendarService = app(AcademicCalendarService::class);
        $exclusionsMap = $calendarService->buildExclusionsLookupMap($todayStr, $todayStr, AcademicYear::getActiveId());

        $todaySchedules = $dayName ? Schedule::with(['classroom.classLevel'])
            ->where('teacher_id', $user->id)
            ->where('day_of_week', $dayName)
            ->where('cycle_type', $activeCycle)
            ->get() : collect();

        $activeTodaySchedules = $todaySchedules->reject(function (Schedule $schedule) use ($calendarService, $todayStr, $exclusionsMap) {
            return $calendarService->isKbmDisabled($todayStr, $schedule->classroom?->classLevel?->name, $exclusionsMap);
        });

        $todayScheduleCount = $activeTodaySchedules->count();
        $exemptedTodayCount = $todaySchedules->count() - $todayScheduleCount;

        $monthlyJournalCount = Journal::where('teacher_id', $user->id)
            ->whereMonth('date', $today->month)
            ->whereYear('date', $today->year)
            ->count();

        $totalSchedules = Schedule::where('teacher_id', $user->id)
            ->where('cycle_type', $activeCycle)
            ->count();

        $nowTimeStr = Carbon::now()->format('H:i:s');
        $filledTodayIds = $activeTodaySchedules->isNotEmpty()
            ? Journal::whereIn('schedule_id', $activeTodaySchedules->pluck('id'))
                ->whereDate('date', $today)
                ->pluck('schedule_id')
                ->all()
            : [];

        $unfilledToday = $activeTodaySchedules
            ->filter(fn (Schedule $schedule) => $schedule->end_time < $nowTimeStr && ! in_array($schedule->id, $filledTodayIds, true))
            ->count();

        $dayDisplay = $dayName
            ? $dayName.', '.$today->locale('id')->isoFormat('D MMMM Y').($exemptedTodayCount > 0 ? " ({$exemptedTodayCount} kelas PKL/Non-KBM)" : '')
            : 'Akhir Pekan (Tidak Ada KBM)';

        return [
            Stat::make('Jadwal Hari Ini', $todayScheduleCount)
                ->description($dayDisplay)
                ->descriptionIcon('heroicon-o-calendar-days')
                ->color('info'),
            Stat::make('Jurnal Bulan Ini', $monthlyJournalCount)
                ->description('Total jurnal yang sudah diisi')
                ->descriptionIcon('heroicon-o-document-text')
                ->color('success')
                ->url(JournalHistory::canAccess() ? JournalHistory::getUrl() : null),
            Stat::make('Total Jadwal Aktif', $totalSchedules)
                ->description($activeCycle)
                ->descriptionIcon('heroicon-o-clock')
                ->color('primary'),
            Stat::make('Belum Diisi Hari Ini', $unfilledToday)
                ->description($unfilledToday > 0 ? 'Jurnal perlu segera diisi!' : 'Semua jurnal sudah terisi')
                ->descriptionIcon($unfilledToday > 0 ? 'heroicon-o-exclamation-triangle' : 'heroicon-o-check-circle')
                ->color($unfilledToday > 0 ? 'danger' : 'success'),
        ];
    }
}
