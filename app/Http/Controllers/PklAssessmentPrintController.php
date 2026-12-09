<?php

namespace App\Http\Controllers;

use App\Models\PklAssessment;
use App\Models\PklJournal;
use App\Services\PklService;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class PklAssessmentPrintController extends Controller
{
    public function print(PklAssessment $pklAssessment): View
    {
        Gate::authorize('view', $pklAssessment);

        $pklAssessment->load([
            'placement.student.classroom.major',
            'placement.student.classroom.classLevel',
            'placement.dudi',
            'placement.supervisorTeacher',
            'placement.academicYear',
            'grader',
        ]);

        $placement = $pklAssessment->placement;
        $student = $placement?->student;
        $major = $student?->classroom?->major;
        $pklService = app(PklService::class);
        $pklPeriod = $pklService->resolvePklPeriodForPlacement($placement);
        $pklStartDate = $pklPeriod['start_date'];
        $pklEndDate = $pklPeriod['end_date'];

        $attendanceSummary = $pklService->resolveAttendanceSummaryForPlacement(
            $placement,
            $pklStartDate,
            $pklEndDate,
            $student
        );

        $learningObjectives = array_map(
            function (array $objective) use ($pklAssessment): array {
                $score = (int) ($pklAssessment->{$objective['score_column']} ?? 0);
                $manualDescription = trim((string) ($pklAssessment->{$objective['description_column']} ?? ''));

                return [
                    'number' => $objective['number'],
                    'title' => $objective['title'],
                    'score' => $score,
                    'predicate' => PklAssessment::resolvePredicate($score),
                    'description' => $manualDescription !== ''
                        ? $manualDescription
                        : PklAssessment::resolveDefaultObjectiveDescription($objective['number'], $score),
                ];
            },
            PklAssessment::LEARNING_OBJECTIVES
        );

        return view('print.pkl-raport-print', [
            'assessment' => $pklAssessment,
            'placement' => $placement,
            'student' => $student,
            'dudi' => $placement?->dudi,
            'programKeahlian' => PklAssessment::resolveProgramKeahlian($major),
            'konsentrasiKeahlian' => $major?->name ?? '-',
            'instructorName' => $pklAssessment->getResolvedInstructorName(),
            'pklStartDate' => $pklStartDate,
            'pklEndDate' => $pklEndDate,
            'learningObjectives' => $learningObjectives,
            'scoreRanges' => PklAssessment::SCORE_RANGES,
            'attendanceSummary' => $attendanceSummary,
        ]);
    }
}
