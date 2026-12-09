<?php

namespace App\Http\Controllers;

use App\Models\PklAssessment;
use App\Models\PklJournal;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class PklAssessmentPrintController extends Controller
{
    public function print(PklAssessment $pklAssessment): View
    {
        Gate::authorize('view', $pklAssessment);

        $pklAssessment->load([
            'placement.student.classroom.major',
            'placement.dudi',
            'placement.supervisorTeacher',
            'placement.academicYear',
            'grader',
        ]);

        $placement = $pklAssessment->placement;
        $student = $placement?->student;
        $major = $student?->classroom?->major;

        $journals = $student
            ? PklJournal::where('student_id', $student->id)
                ->when($placement?->start_date && $placement?->end_date, function ($q) use ($placement) {
                    $q->whereBetween('date', [
                        $placement->start_date->toDateString(),
                        $placement->end_date->toDateString(),
                    ]);
                })
                ->get()
            : collect();

        $attendanceSummary = [
            'hadir' => $journals->where('status', 'Hadir')->count(),
            'sakit' => $journals->where('status', 'Sakit')->count(),
            'izin' => $journals->where('status', 'Izin')->count(),
            'total' => $journals->count(),
        ];

        $learningObjectives = array_map(
            fn (array $objective): array => [
                'number' => $objective['number'],
                'title' => $objective['title'],
                'score' => (int) ($pklAssessment->{$objective['score_column']} ?? 0),
                'description' => trim((string) ($pklAssessment->{$objective['description_column']} ?? '')),
            ],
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
            'learningObjectives' => $learningObjectives,
            'attendanceSummary' => $attendanceSummary,
        ]);
    }
}
