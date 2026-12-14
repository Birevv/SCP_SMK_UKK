<?php

namespace App\Filament\Pages;

use App\Filament\Resources\Dudis\DudiResource;
use App\Filament\Resources\PklAssessments\PklAssessmentResource;
use App\Filament\Resources\PklJournals\PklJournalResource;
use App\Filament\Resources\PklMonitoringReports\PklMonitoringReportResource;
use App\Filament\Resources\PklPlacements\PklPlacementResource;
use App\Models\User;
use BackedEnum;
use Filament\Facades\Filament;
use Filament\Pages\Page;
use Illuminate\Support\Facades\Auth;
use UnitEnum;

class PklGuide extends Page
{
    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-book-open';

    protected static ?string $navigationLabel = 'Panduan PKL';

    protected static ?string $title = 'Panduan Penggunaan PKL';

    protected static string|UnitEnum|null $navigationGroup = 'Manajemen PKL';

    protected static ?int $navigationSort = 7;

    protected static ?string $slug = 'pkl-guide';

    protected string $view = 'filament.pages.pkl-guide';

    public string $activeTab = 'siswa';

    public string $detectedRoleKey = 'siswa';

    public string $detectedRoleLabel = 'Siswa PKL';

    public function mount(): void
    {
        /** @var User|null $user */
        $user = Filament::auth()?->user() ?? Auth::user();
        [$roleKey, $roleLabel] = self::resolveRoleContext($user);

        $this->detectedRoleKey = $roleKey;
        $this->detectedRoleLabel = $roleLabel;

        $requestedTab = request()->query('tab');
        $allowedTabs = ['siswa', 'dudi', 'guru', 'admin'];
        $this->activeTab = is_string($requestedTab) && in_array($requestedTab, $allowedTabs, true)
            ? $requestedTab
            : $roleKey;
    }

    public static function canAccess(): bool
    {
        /** @var User|null $user */
        $user = Filament::auth()?->user() ?? Auth::user();
        if (! $user) {
            return false;
        }

        if ($user->hasAnyRole(['Super Admin', 'Waka Kurikulum', 'Siswa'])
            || in_array($user->role?->name, ['Super Admin', 'Waka Kurikulum', 'Siswa'], true)
            || $user->isIndustryMentor()
            || $user->isPklSupervisor()) {
            return true;
        }

        return PklMonitoring::canAccess()
            || PklJournalResource::canViewAny()
            || PklPlacementResource::canViewAny()
            || PklMonitoringReportResource::canViewAny()
            || PklAssessmentResource::canViewAny();
    }

    /**
     * Resolves the primary guide tab key and display label for the authenticated user.
     *
     * @return array{0: string, 1: string}
     */
    public static function resolveRoleContext(?User $user): array
    {
        if (! $user) {
            return ['siswa', 'Siswa PKL'];
        }

        if ($user->hasAnyRole(['Super Admin', 'Waka Kurikulum'])
            || in_array($user->role?->name, ['Super Admin', 'Waka Kurikulum'], true)) {
            return ['admin', 'Admin & Waka Kurikulum'];
        }

        if ($user->isIndustryMentor()) {
            return ['dudi', 'Pembimbing DUDI'];
        }

        if ($user->isPklSupervisor()) {
            return ['guru', 'Guru Pembimbing PKL'];
        }

        return ['siswa', 'Siswa PKL'];
    }

    /**
     * Returns verified quick-navigation links accessible to the current user per role tab.
     *
     * @return array<string, list<array{label: string, url: string}>>
     */
    public function getQuickLinksProperty(): array
    {
        $links = [
            'siswa' => [],
            'dudi' => [],
            'guru' => [],
            'admin' => [],
        ];

        if (PklJournalResource::canViewAny()) {
            $journalListUrl = PklJournalResource::getUrl('index');
            $links['siswa'][] = ['label' => 'Buka Jurnal Siswa PKL', 'url' => $journalListUrl];
            $links['dudi'][] = ['label' => 'Validasi Jurnal Siswa PKL', 'url' => $journalListUrl];
            $links['guru'][] = ['label' => 'Lihat Jurnal Siswa PKL', 'url' => $journalListUrl];
            $links['admin'][] = ['label' => 'Kelola Jurnal Siswa PKL', 'url' => $journalListUrl];
        }

        if (PklJournalResource::canCreate()) {
            $links['siswa'][] = [
                'label' => 'Isi Jurnal PKL Sekarang',
                'url' => PklJournalResource::getUrl('create'),
            ];
        }

        if (PklMonitoring::canAccess()) {
            $dashboardUrl = PklMonitoring::getUrl();
            $links['dudi'][] = ['label' => 'Buka Dashboard PKL', 'url' => $dashboardUrl];
            $links['guru'][] = ['label' => 'Buka Dashboard PKL', 'url' => $dashboardUrl];
            $links['admin'][] = ['label' => 'Buka Dashboard PKL', 'url' => $dashboardUrl];
        }

        if (PklMonitoringReportResource::canViewAny()) {
            $reportUrl = PklMonitoringReportResource::getUrl('index');
            $links['guru'][] = ['label' => 'Buka Jurnal Guru PKL', 'url' => $reportUrl];
            $links['admin'][] = ['label' => 'Pantau Jurnal Guru PKL', 'url' => $reportUrl];
        }

        if (PklAssessmentResource::canViewAny()) {
            $assessmentUrl = PklAssessmentResource::getUrl('index');
            $links['dudi'][] = ['label' => 'Buka Raport PKL', 'url' => $assessmentUrl];
            $links['guru'][] = ['label' => 'Buka Raport PKL', 'url' => $assessmentUrl];
            $links['admin'][] = ['label' => 'Kelola Raport PKL', 'url' => $assessmentUrl];
        }

        if (DudiResource::canViewAny()) {
            $links['admin'][] = [
                'label' => 'Kelola Data DUDI / Industri',
                'url' => DudiResource::getUrl('index'),
            ];
        }

        if (PklPlacementResource::canViewAny()) {
            $links['admin'][] = [
                'label' => 'Kelola Penempatan PKL',
                'url' => PklPlacementResource::getUrl('index'),
            ];
        }

        return $links;
    }
}
