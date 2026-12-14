<?php

namespace App\Filament\Widgets;

use App\Filament\Resources\PklAssessments\PklAssessmentResource;
use App\Filament\Resources\PklJournals\PklJournalResource;
use App\Models\PklAssessment;
use App\Models\PklJournal;
use App\Models\PklPlacement;
use App\Models\User;
use App\Services\PklService;
use App\Support\PermissionHelper;
use Carbon\Carbon;
use Filament\Facades\Filament;
use Filament\Widgets\StatsOverviewWidget as BaseWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Illuminate\Support\Facades\Auth;

class DudiStatsWidget extends BaseWidget
{
    protected static ?int $sort = 1;

    protected ?string $pollingInterval = '15s';

    public static function canView(): bool
    {
        /** @var User|null $user */
        $user = Auth::user() ?? Filament::auth()?->user();

        if (! $user instanceof User || ! $user->isIndustryMentor()) {
            return false;
        }

        if (PermissionHelper::exists('View:DudiStatsWidget')) {
            return PermissionHelper::hasExplicitPermission($user, 'View:DudiStatsWidget');
        }

        return true;
    }

    protected function getStats(): array
    {
        /** @var User|null $user */
        $user = Auth::user() ?? Filament::auth()?->user();
        if (! $user) {
            return [];
        }

        $dudis = $user->managedDudis()->get(['id', 'name']);
        $dudiIds = $dudis->pluck('id')->all();

        if (empty($dudiIds)) {
            return [
                Stat::make('Siswa PKL Aktif', 0)
                    ->description('Belum ada DUDI terhubung ke akun ini')
                    ->descriptionIcon('heroicon-o-building-office-2')
                    ->color('gray'),
            ];
        }

        $today = Carbon::today('Asia/Jakarta');

        $placements = PklPlacement::query()
            ->with(['student.classroom.classLevel'])
            ->whereIn('dudi_id', $dudiIds)
            ->where('status', '!=', 'Dibatalkan')
            ->get();

        $activePlacements = $placements->where('status', 'Aktif');
        $activeStudentIds = $activePlacements
            ->pluck('student_id')
            ->unique()
            ->values()
            ->all();

        $placementIds = $placements->pluck('id')->all();

        $pklService = app(PklService::class);
        $scheduledTodayCount = $activePlacements->filter(function (PklPlacement $placement) use ($pklService, $today): bool {
            if (! $placement->student) {
                return false;
            }

            $grade = $pklService->getStudentGrade($placement->student);

            return $pklService->getActivePklEventForGrade($grade, $today, $placement->academic_year_id) !== null;
        })->count();

        $journalsToday = ! empty($activeStudentIds)
            ? PklJournal::whereIn('student_id', $activeStudentIds)
                ->whereDate('date', $today)
                ->count()
            : 0;

        $pendingValidationCount = ! empty($placementIds)
            ? PklJournal::where(function ($query) use ($dudiIds, $placementIds): void {
                $query->whereIn('dudi_id', $dudiIds)
                    ->orWhereIn('pkl_placement_id', $placementIds);
            })
                ->where('validation_status', 'pending')
                ->count()
            : 0;

        $assessedCount = ! empty($placementIds)
            ? PklAssessment::whereIn('pkl_placement_id', $placementIds)->count()
            : 0;

        $dudiLabel = $dudis->count() === 1
            ? $dudis->first()->name
            : $dudis->count().' instansi DUDI';

        return [
            Stat::make('Siswa PKL Aktif', count($activeStudentIds))
                ->description($dudiLabel)
                ->descriptionIcon('heroicon-o-building-office-2')
                ->color('primary'),

            Stat::make('Jurnal Hari Ini', $scheduledTodayCount > 0 ? $journalsToday.'/'.count($activeStudentIds) : 'Belum Dimulai')
                ->description($scheduledTodayCount > 0 ? 'Siswa sudah mengisi jurnal hari ini' : 'Tidak ada jadwal PKL aktif hari ini')
                ->descriptionIcon('heroicon-o-clipboard-document-check')
                ->color($scheduledTodayCount === 0 ? 'gray' : ($journalsToday >= count($activeStudentIds) && count($activeStudentIds) > 0 ? 'success' : 'info'))
                ->url(PklJournalResource::getUrl('index')),

            Stat::make('Menunggu Validasi', $pendingValidationCount)
                ->description($pendingValidationCount > 0 ? 'Jurnal perlu diperiksa' : 'Semua jurnal sudah divalidasi')
                ->descriptionIcon('heroicon-o-clock')
                ->color($pendingValidationCount > 0 ? 'warning' : 'success')
                ->url(PklJournalResource::getUrl('index')),

            Stat::make('Raport PKL Dinilai', $assessedCount.'/'.$placements->count())
                ->description('Penilaian akhir peserta didik PKL')
                ->descriptionIcon('heroicon-o-academic-cap')
                ->color($assessedCount === $placements->count() && $placements->count() > 0 ? 'success' : 'primary')
                ->url(PklAssessmentResource::getUrl('index')),
        ];
    }
}
