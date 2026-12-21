<?php

namespace App\Filament\Widgets;

use App\Filament\Resources\PklMonitoringReports\PklMonitoringReportResource;
use App\Models\PklMonitoringReport;
use App\Models\PklPlacement;
use App\Models\User;
use App\Services\PklService;
use App\Support\PermissionHelper;
use Carbon\Carbon;
use Filament\Facades\Filament;
use Filament\Widgets\Widget;
use Illuminate\Support\Facades\Auth;

class UnfilledTeacherMonitoringAlertWidget extends Widget
{
    protected string $view = 'filament.widgets.unfilled-teacher-monitoring-alert-widget';

    protected int|string|array $columnSpan = 'full';

    protected static ?int $sort = -1;

    public static function canView(): bool
    {
        /** @var User|null $user */
        $user = Auth::user() ?? Filament::auth()?->user();
        if (! $user || ! $user->isPklSupervisor()) {
            return false;
        }

        if (PermissionHelper::exists('View:UnfilledTeacherMonitoringAlertWidget')
            && ! PermissionHelper::hasExplicitPermission($user, 'View:UnfilledTeacherMonitoringAlertWidget')) {
            return false;
        }

        $now = Carbon::now('Asia/Jakarta');
        if ($now->isWeekend() || $now->day > 7) {
            return false;
        }

        return count(static::resolvePendingDudis($user, $now)) > 0;
    }

    /**
     * @return array<int, array{id: int, name: string, create_url: string}>
     */
    public static function resolvePendingDudis(User $teacher, ?Carbon $now = null): array
    {
        $now ??= Carbon::now('Asia/Jakarta');
        $pklService = app(PklService::class);

        $placements = PklPlacement::query()
            ->where('supervisor_teacher_id', $teacher->id)
            ->where('status', 'Aktif')
            ->with(['dudi', 'student.classroom.classLevel'])
            ->get();

        $activeDudis = [];
        foreach ($placements as $placement) {
            if (! $placement->dudi) {
                continue;
            }

            $period = $pklService->resolvePklPeriodForPlacement($placement);
            if ($period['start_date'] && $period['end_date']) {
                $startMonth = $period['start_date']->copy()->startOfMonth();
                $endMonth = $period['end_date']->copy()->endOfMonth();
                if ($now->lt($startMonth) || $now->gt($endMonth)) {
                    continue;
                }
            }

            $activeDudis[$placement->dudi_id] = $placement->dudi->name;
        }

        if (empty($activeDudis)) {
            return [];
        }

        $filledDudiIds = PklMonitoringReport::query()
            ->where('teacher_id', $teacher->id)
            ->whereIn('dudi_id', array_keys($activeDudis))
            ->whereYear('date', $now->year)
            ->whereMonth('date', $now->month)
            ->pluck('dudi_id')
            ->unique()
            ->all();

        $pending = [];
        foreach ($activeDudis as $dudiId => $dudiName) {
            if (in_array($dudiId, $filledDudiIds, true)) {
                continue;
            }

            $pending[] = [
                'id' => $dudiId,
                'name' => $dudiName,
                'create_url' => PklMonitoringReportResource::getUrl('create', ['dudi_id' => $dudiId]),
            ];
        }

        return $pending;
    }

    public function getViewData(): array
    {
        /** @var User|null $user */
        $user = Auth::user() ?? Filament::auth()?->user();
        $now = Carbon::now('Asia/Jakarta');

        return [
            'monthLabel' => $now->copy()->locale('id')->translatedFormat('F Y'),
            'pendingDudis' => ($user && ! $now->isWeekend()) ? static::resolvePendingDudis($user, $now) : [],
            'createUrl' => PklMonitoringReportResource::getUrl('create'),
        ];
    }
}
