<?php

namespace App\Http\Controllers\Api\Teacher;

use App\Http\Controllers\Controller;
use App\Models\AcademicYear;
use App\Models\Journal;
use App\Models\Schedule;
use App\Models\SystemConfiguration;
use App\Services\AcademicCalendarService;
use App\Traits\ApiResponser;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    use ApiResponser;

    public function index(Request $request): JsonResponse
    {
        $teacher = $request->user();
        $now = Carbon::now('Asia/Jakarta');
        $today = Carbon::today('Asia/Jakarta');
        $isWeekend = $today->isWeekend();
        $dayName = Schedule::indonesianDayName($today) ?? $today->locale('id')->isoFormat('dddd');
        $config = SystemConfiguration::current();

        $todaySchedules = collect();
        $pendingJournals = collect();

        if (! $isWeekend) {
            $schedulesQuery = Schedule::with(['subject', 'classroom.classLevel', 'room'])
                ->where('teacher_id', $teacher->id)
                ->where('day_of_week', $dayName)
                ->forActiveAcademicYear()
                ->forActiveCycle();

            if ($request->filled('grade') || $request->filled('class_level')) {
                $schedulesQuery->forGrade($request->input('grade', $request->input('class_level')));
            }

            if ($request->filled('major')) {
                $schedulesQuery->forMajor($request->input('major'));
            }

            $calendarService = app(AcademicCalendarService::class);
            $todayStr = $today->toDateString();
            $exclusionsMap = $calendarService->buildExclusionsLookupMap($todayStr, $todayStr, AcademicYear::getActiveId());

            $todaySchedules = $schedulesQuery
                ->orderBy('start_time')
                ->get()
                ->map(function (Schedule $schedule) use ($today, $config, $now, $exclusionsMap) {
                    $hasJournal = Journal::where('schedule_id', $schedule->id)
                        ->whereDate('date', $today)
                        ->exists();

                    return array_merge([
                        'id' => $schedule->id,
                        'subject_name' => $schedule->subject?->name,
                        'classroom_name' => $schedule->classroom?->name,
                        'room_name' => $schedule->room?->name,
                        'day_of_week' => $schedule->day_of_week,
                        'cycle_type' => $schedule->cycle_type,
                        'start_time' => $schedule->start_time,
                        'end_time' => $schedule->end_time,
                    ], $schedule->resolveJournalWindowStatus($hasJournal, $config->active_cycle, $now, $exclusionsMap));
                });

            $pendingJournals = $todaySchedules->filter(function ($s) use ($now) {
                if (! empty($s['is_kbm_disabled'])) {
                    return false;
                }
                $endTime = Carbon::parse($s['end_time'], 'Asia/Jakarta');

                return ! $s['has_journal'] && $now->greaterThan($endTime->addMinutes(30));
            })->values()->map(fn ($s) => [
                'schedule_id' => $s['id'],
                'subject_name' => $s['subject_name'],
                'classroom_name' => $s['classroom_name'],
                'minutes_late' => 30,
                'message' => 'Jurnal belum diisi (>30 menit terlambat)',
            ]);
        }

        return $this->successResponse([
            'teacher_name' => $teacher->full_name,
            'current_time' => $now->format('H:i'),
            'current_date' => $today->locale('id')->isoFormat('dddd, D MMMM Y'),
            'today_schedules' => $todaySchedules,
            'pending_journals' => $pendingJournals,
            'active_cycle' => $config->active_cycle,
            'is_schedule_locked' => $config->is_schedule_locked,
        ], 'Data dashboard guru berhasil diambil');
    }

    public function dashboard(Request $request): JsonResponse
    {
        return $this->index($request);
    }
}
