<?php

namespace App\Filament\Widgets;

use App\Filament\Resources\PklAssessments\PklAssessmentResource;
use App\Filament\Resources\PklJournals\PklJournalResource;
use App\Models\PklAssessment;
use App\Models\PklJournal;
use App\Models\PklPlacement;
use App\Models\User;
use Carbon\Carbon;
use Filament\Facades\Filament;
use Filament\Widgets\StatsOverviewWidget as BaseWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Illuminate\Support\Facades\Auth;

class DudiStatsWidget extends BaseWidget
{
    protected static ?int $sort = 1;

    public static function canView(): bool
    {
        /** @var User|null $user */
        $user = Auth::user() ?? Filament::auth()?->user();

        return $user instanceof User && $user->isIndustryMentor();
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
            ->whereIn('dudi_id', $dudiIds)
            ->where('status', '!=', 'Dibatalkan')
            ->get(['id', 'student_id', 'status']);

        $activeStudentIds = $placements
            ->where('status', 'Aktif')
            ->pluck('student_id')
            ->unique()
            ->values()
            ->all();

        $placementIds = $placements->pluck('id')->all();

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

            Stat::make('Jurnal Hari Ini', $journalsToday.'/'.count($activeStudentIds))
                ->description('Siswa sudah mengisi jurnal hari ini')
                ->descriptionIcon('heroicon-o-clipboard-document-check')
                ->color($journalsToday >= count($activeStudentIds) && count($activeStudentIds) > 0 ? 'success' : 'info')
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
