<?php

namespace App\Http\Controllers;

use App\Models\AcademicYear;
use App\Models\Dudi;
use App\Models\PklMonitoringReport;
use App\Models\PklPlacement;
use App\Models\User;
use App\Services\PklService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class PklMonitoringReportPrintController extends Controller
{
    public function print(Request $request): View
    {
        /** @var User|null $user */
        $user = Auth::user();
        if (! $user || ! Gate::forUser($user)->allows('viewAny', PklMonitoringReport::class)) {
            abort(403, 'Anda tidak memiliki akses untuk mencetak Lembar Monitoring.');
        }

        $dudiId = (int) $request->query('dudi_id', 0);
        if ($dudiId <= 0) {
            abort(422, 'Parameter DUDI wajib dipilih untuk mencetak Lembar Monitoring.');
        }

        $dudi = Dudi::findOrFail($dudiId);

        $isAdmin = $user->hasAnyRole(['Super Admin', 'Waka Kurikulum'])
            || in_array($user->role?->name, ['Super Admin', 'Waka Kurikulum'], true);

        if (! $isAdmin) {
            $allowed = false;

            if ($user->isIndustryMentor()) {
                $allowed = in_array((int) $dudi->id, $user->getManagedDudiIds(), true);
            }

            if (! $allowed && $user->isPklSupervisor()) {
                $allowed = $user->supervisedPklPlacements()
                    ->where('dudi_id', $dudi->id)
                    ->where('status', '!=', 'Dibatalkan')
                    ->exists()
                    || PklMonitoringReport::where('dudi_id', $dudi->id)
                        ->where('teacher_id', $user->id)
                        ->exists();
            }

            if (! $allowed) {
                abort(403, 'Anda tidak memiliki akses untuk mencetak Lembar Monitoring DUDI ini.');
            }
        }

        $academicYearId = $request->filled('academic_year_id')
            ? (int) $request->query('academic_year_id')
            : null;

        $academicYear = $academicYearId ? AcademicYear::find($academicYearId) : AcademicYear::where('is_active', true)->first();

        $reportsQuery = PklMonitoringReport::with(['teacher'])
            ->where('dudi_id', $dudi->id)
            ->when($academicYearId, fn ($q) => $q->where('academic_year_id', $academicYearId))
            ->orderBy('date')
            ->orderBy('id');

        $reports = $reportsQuery->get();

        $samplePlacement = PklPlacement::with(['student.classroom.classLevel', 'academicYear'])
            ->where('dudi_id', $dudi->id)
            ->where('status', '!=', 'Dibatalkan')
            ->when($academicYearId, fn ($q) => $q->where('academic_year_id', $academicYearId))
            ->latest('id')
            ->first();

        $period = $samplePlacement
            ? app(PklService::class)->resolvePklPeriodForPlacement($samplePlacement)
            : ['start_date' => null, 'end_date' => null];

        $periodLabel = ($period['start_date'] && $period['end_date'])
            ? $period['start_date']->locale('id')->translatedFormat('d F Y').' s.d. '.$period['end_date']->locale('id')->translatedFormat('d F Y')
            : ($academicYear?->name ?? '-');

        $minRows = max(8, $reports->count());

        return view('print.pkl-monitoring-sheet-print', [
            'dudi' => $dudi,
            'periodLabel' => $periodLabel,
            'reports' => $reports,
            'minRows' => $minRows,
        ]);
    }
}
