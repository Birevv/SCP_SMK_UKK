<?php

namespace App\Filament\Widgets;

use App\Filament\Resources\PklAssessments\PklAssessmentResource;
use App\Filament\Resources\PklJournals\PklJournalResource;
use App\Models\PklJournal;
use App\Models\PklPlacement;
use App\Models\User;
use App\Services\PklService;
use App\Support\PermissionHelper;
use Carbon\Carbon;
use Filament\Facades\Filament;
use Filament\Widgets\Widget;
use Illuminate\Support\Facades\Auth;

class DudiStudentsWidget extends Widget
{
    protected string $view = 'filament.widgets.dudi-students-widget';

    protected int|string|array $columnSpan = 'full';

    protected static ?int $sort = 2;

    public static function canView(): bool
    {
        /** @var User|null $user */
        $user = Auth::user() ?? Filament::auth()?->user();

        if (! $user instanceof User || ! $user->isIndustryMentor()) {
            return false;
        }

        if (PermissionHelper::exists('View:DudiStudentsWidget')) {
            return PermissionHelper::hasExplicitPermission($user, 'View:DudiStudentsWidget');
        }

        return true;
    }

    public function getViewData(): array
    {
        /** @var User|null $user */
        $user = Auth::user() ?? Filament::auth()?->user();
        if (! $user) {
            return [
                'dudis' => collect(),
                'rows' => [],
                'journalsUrl' => '#',
                'raportIndexUrl' => '#',
                'raportCreateUrl' => '#',
            ];
        }

        $dudis = $user->managedDudis()->get();
        $dudiIds = $dudis->pluck('id')->all();

        if (empty($dudiIds)) {
            return [
                'dudis' => $dudis,
                'rows' => [],
                'journalsUrl' => PklJournalResource::getUrl('index'),
                'raportIndexUrl' => PklAssessmentResource::getUrl('index'),
                'raportCreateUrl' => PklAssessmentResource::getUrl('create'),
            ];
        }

        $today = Carbon::today('Asia/Jakarta');

        $placements = PklPlacement::with([
            'student.classroom.classLevel',
            'dudi',
            'supervisorTeacher',
            'assessment',
        ])
            ->whereIn('dudi_id', $dudiIds)
            ->where('status', '!=', 'Dibatalkan')
            ->get()
            ->sortBy(fn (PklPlacement $p) => mb_strtolower((string) ($p->student?->full_name ?? '')));

        $studentIds = $placements->pluck('student_id')->unique()->values()->all();

        $todayJournalsByStudent = ! empty($studentIds)
            ? PklJournal::whereIn('student_id', $studentIds)
                ->whereDate('date', $today)
                ->get()
                ->keyBy('student_id')
            : collect();

        $pklService = app(PklService::class);
        $rows = [];

        foreach ($placements as $placement) {
            $student = $placement->student;
            if (! $student) {
                continue;
            }

            $journal = $todayJournalsByStudent->get($student->id);
            $period = $pklService->resolvePklPeriodForPlacement($placement);
            $periodText = ($period['start_date'] && $period['end_date'])
                ? $period['start_date']->locale('id')->translatedFormat('d M Y').' - '.$period['end_date']->locale('id')->translatedFormat('d M Y')
                : '-';

            $dailyStatus = $pklService->resolveDailyJournalStatus($placement, $journal, $today);
            $todayStatus = $dailyStatus['status'];

            $assessment = $placement->assessment;

            $rows[] = [
                'placement_id' => $placement->id,
                'student_name' => $student->full_name,
                'nisn' => $student->identity_number ?? '-',
                'classroom_name' => $student->classroom?->name ?? '-',
                'dudi_name' => $placement->dudi?->name ?? '-',
                'supervisor_name' => $placement->supervisorTeacher?->full_name ?? '-',
                'period_text' => $periodText,
                'placement_status' => $placement->status,
                'today_status' => $todayStatus,
                'validation_status' => $journal?->validation_status,
                'assessment_id' => $assessment?->id,
                'final_score' => $assessment?->final_score,
                'predicate' => $assessment?->predicate,
                'print_url' => $assessment ? route('pkl-assessments.print', $assessment) : null,
                'grade_url' => PklAssessmentResource::getUrl('create', ['placement_id' => $placement->id]),
            ];
        }

        return [
            'dudis' => $dudis,
            'rows' => $rows,
            'journalsUrl' => PklJournalResource::getUrl('index'),
            'raportIndexUrl' => PklAssessmentResource::getUrl('index'),
            'raportCreateUrl' => PklAssessmentResource::getUrl('create'),
        ];
    }
}
