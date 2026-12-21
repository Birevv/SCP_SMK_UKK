<?php

namespace App\Http\Controllers\Api;

use App\Filament\Resources\PklJournals\PklJournalResource;
use App\Http\Controllers\Controller;
use App\Models\Dudi;
use App\Models\PklAssessment;
use App\Models\PklJournal;
use App\Models\PklPlacement;
use App\Models\User;
use App\Traits\ApiResponser;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class IndustryMentorController extends Controller
{
    use ApiResponser;

    /**
     * Query builder Jurnal PKL yang diizinkan untuk Pembimbing Industri.
     *
     * @param  array<int, int>  $dudiIds
     */
    private function scopedJournalQuery(array $dudiIds): Builder
    {
        return PklJournal::query()
            ->with(['student', 'classroom', 'academicEvent', 'dudi', 'placement', 'validator'])
            ->where(function (Builder $q) use ($dudiIds) {
                $q->where(function (Builder $byDudi) use ($dudiIds) {
                    $byDudi->whereIn('dudi_id', $dudiIds)
                        ->where(function (Builder $pl) {
                            $pl->whereNull('pkl_placement_id')
                                ->orWhereHas('placement', fn (Builder $p) => $p->where('status', '!=', 'Dibatalkan'));
                        });
                })->orWhere(function (Builder $legacy) use ($dudiIds) {
                    $legacy->whereNull('dudi_id')
                        ->whereHas('student.pklPlacements', fn (Builder $sub) => $sub
                            ->whereIn('dudi_id', $dudiIds)
                            ->where('status', '!=', 'Dibatalkan'));
                });
            });
    }

    /**
     * Format satu objek Jurnal PKL untuk konsumsi mobile Pembimbing Industri.
     *
     * @return array<string, mixed>
     */
    private function formatJournal(PklJournal $journal, Request $request): array
    {
        $host = $request->getSchemeAndHttpHost();

        return [
            'id' => $journal->id,
            'student_id' => $journal->student_id,
            'student_name' => $journal->student?->full_name ?? 'Siswa',
            'student_identifier' => $journal->student?->identity_number ?? '-',
            'classroom_id' => $journal->classroom_id,
            'classroom_name' => $journal->classroom?->name ?? '-',
            'academic_event_id' => $journal->academic_event_id,
            'event_title' => $journal->academicEvent?->title,
            'date' => $journal->date?->format('Y-m-d'),
            'date_formatted' => $journal->date?->copy()->locale('id')->translatedFormat('d M Y'),
            'status' => $journal->status,
            'work_mode' => $journal->work_mode,
            'validation_status' => $journal->validation_status ?? 'pending',
            'validated_by_name' => $journal->validator?->full_name,
            'validated_at' => $journal->validated_at?->toIso8601String(),
            'dudi_id' => $journal->dudi_id,
            'pkl_placement_id' => $journal->pkl_placement_id,
            'dudi_name' => $journal->resolved_workplace_name,
            'workplace_name' => $journal->resolved_workplace_name,
            'activity_description' => $journal->activity_description,
            'activity_photo' => $journal->activity_photo,
            'activity_photo_url' => $journal->resolveActivityPhotoUrl($host),
            'activity_photos' => $journal->getAllPhotoPaths(),
            'activity_photo_urls' => $journal->resolveAllPhotoUrls($host),
            'notes' => $journal->notes,
            'submitted_at' => $journal->submitted_at?->toIso8601String(),
            'edited_at' => $journal->edited_at?->toIso8601String(),
            'edit_logs_count' => is_array($journal->edit_logs) ? count($journal->edit_logs) : 0,
            'created_at' => $journal->created_at?->toIso8601String(),
        ];
    }

    /**
     * Format objek penilaian Raport PKL.
     *
     * @return array<string, mixed>|null
     */
    private function formatAssessment(?PklAssessment $assessment): ?array
    {
        if (! $assessment) {
            return null;
        }

        return [
            'id' => $assessment->id,
            'pkl_placement_id' => $assessment->pkl_placement_id,
            'instructor_name' => $assessment->getResolvedInstructorName(),
            'discipline_score' => (int) $assessment->discipline_score,
            'tp1_description' => $assessment->tp1_description,
            'teamwork_score' => (int) $assessment->teamwork_score,
            'tp2_description' => $assessment->tp2_description,
            'initiative_score' => (int) $assessment->initiative_score,
            'tp3_description' => $assessment->tp3_description,
            'responsibility_score' => (int) $assessment->responsibility_score,
            'tp4_description' => $assessment->tp4_description,
            'technical_score' => (int) $assessment->technical_score,
            'tp5_description' => $assessment->tp5_description,
            'final_score' => (float) $assessment->final_score,
            'predicate' => $assessment->predicate,
            'industry_notes' => $assessment->industry_notes,
            'assessed_at' => $assessment->assessed_at?->toIso8601String(),
        ];
    }

    public function dashboard(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $dudiIds = $user->getManagedDudiIds();

        $dudis = Dudi::query()
            ->whereIn('id', $dudiIds)
            ->orderBy('name')
            ->get()
            ->map(fn (Dudi $dudi) => [
                'id' => $dudi->id,
                'code' => $dudi->code,
                'name' => $dudi->name,
                'address' => $dudi->address,
                'phone' => $dudi->phone,
                'contact_person' => $dudi->contact_person,
                'is_active' => (bool) $dudi->is_active,
            ])
            ->values();

        $now = Carbon::now('Asia/Jakarta');
        $today = $now->toDateString();

        if (empty($dudiIds)) {
            return $this->successResponse([
                'dudis' => [],
                'summary' => [
                    'total_students' => 0,
                    'pending_journals' => 0,
                    'approved_journals' => 0,
                    'rejected_journals' => 0,
                    'today_submitted_count' => 0,
                    'today_hadir' => 0,
                    'today_izin' => 0,
                    'today_sakit' => 0,
                    'assessed_students' => 0,
                    'unassessed_students' => 0,
                ],
                'recent_pending_journals' => [],
                'current_date_label' => $now->copy()->locale('id')->translatedFormat('l, d F Y'),
            ], 'Dashboard Pembimbing Industri berhasil diambil');
        }

        $placements = PklPlacement::query()
            ->whereIn('dudi_id', $dudiIds)
            ->where('status', '!=', 'Dibatalkan')
            ->with('assessment:id,pkl_placement_id')
            ->get(['id', 'student_id', 'dudi_id', 'status']);

        $totalStudents = $placements->count();
        $assessedStudents = $placements->filter(fn (PklPlacement $p) => $p->assessment !== null)->count();
        $unassessedStudents = max(0, $totalStudents - $assessedStudents);

        $baseJournals = $this->scopedJournalQuery($dudiIds);
        $pendingJournals = (clone $baseJournals)
            ->where(function (Builder $q) {
                $q->whereNull('validation_status')->orWhere('validation_status', 'pending');
            })
            ->count();
        $approvedJournals = (clone $baseJournals)->where('validation_status', 'approved')->count();
        $rejectedJournals = (clone $baseJournals)->where('validation_status', 'rejected')->count();

        $todayJournals = (clone $baseJournals)->whereDate('date', $today)->get(['id', 'status']);
        $todayHadir = $todayJournals->where('status', 'Hadir')->count();
        $todayIzin = $todayJournals->where('status', 'Izin')->count();
        $todaySakit = $todayJournals->where('status', 'Sakit')->count();

        $recentPending = (clone $baseJournals)
            ->where(function (Builder $q) {
                $q->whereNull('validation_status')->orWhere('validation_status', 'pending');
            })
            ->orderByDesc('date')
            ->orderByDesc('id')
            ->limit(5)
            ->get()
            ->map(fn (PklJournal $j) => $this->formatJournal($j, $request))
            ->values();

        return $this->successResponse([
            'dudis' => $dudis,
            'summary' => [
                'total_students' => $totalStudents,
                'pending_journals' => $pendingJournals,
                'approved_journals' => $approvedJournals,
                'rejected_journals' => $rejectedJournals,
                'today_submitted_count' => $todayJournals->count(),
                'today_hadir' => $todayHadir,
                'today_izin' => $todayIzin,
                'today_sakit' => $todaySakit,
                'assessed_students' => $assessedStudents,
                'unassessed_students' => $unassessedStudents,
            ],
            'recent_pending_journals' => $recentPending,
            'current_date_label' => $now->copy()->locale('id')->translatedFormat('l, d F Y'),
        ], 'Dashboard Pembimbing Industri berhasil diambil');
    }

    public function journals(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $dudiIds = $user->getManagedDudiIds();

        if (empty($dudiIds)) {
            return $this->successResponse([
                'data' => [],
                'meta' => [
                    'current_page' => 1,
                    'last_page' => 1,
                    'per_page' => 15,
                    'total' => 0,
                ],
            ], 'Daftar Jurnal PKL berhasil diambil');
        }

        $query = $this->scopedJournalQuery($dudiIds);

        if ($request->filled('dudi_id')) {
            $requestedDudiId = (int) $request->input('dudi_id');
            if (! in_array($requestedDudiId, $dudiIds, true)) {
                return $this->errorResponse('Anda tidak memiliki akses ke DUDI ini.', 403);
            }
            $query->where('dudi_id', $requestedDudiId);
        }

        $validationStatus = strtolower(trim((string) $request->input('validation_status', '')));
        if ($validationStatus === 'pending') {
            $query->where(function (Builder $q) {
                $q->whereNull('validation_status')->orWhere('validation_status', 'pending');
            });
        } elseif (in_array($validationStatus, ['approved', 'rejected'], true)) {
            $query->where('validation_status', $validationStatus);
        }

        if ($request->filled('status') && in_array($request->input('status'), ['Hadir', 'Izin', 'Sakit', 'Libur'], true)) {
            $query->where('status', $request->input('status'));
        }

        if ($request->filled('month') && is_numeric($request->input('month'))) {
            $query->whereMonth('date', (int) $request->input('month'));
        }

        if ($request->filled('year') && is_numeric($request->input('year'))) {
            $query->whereYear('date', (int) $request->input('year'));
        }

        if ($request->filled('search')) {
            $search = trim((string) $request->input('search'));
            $query->where(function (Builder $q) use ($search) {
                $q->where('activity_description', 'like', "%{$search}%")
                    ->orWhere('notes', 'like', "%{$search}%")
                    ->orWhereHas('student', fn (Builder $s) => $s
                        ->where('full_name', 'like', "%{$search}%")
                        ->orWhere('identity_number', 'like', "%{$search}%"));
            });
        }

        $perPage = min(max((int) $request->input('per_page', 15), 5), 50);
        $paginated = $query
            ->orderByDesc('date')
            ->orderByDesc('id')
            ->paginate($perPage);

        return $this->successResponse([
            'data' => collect($paginated->items())
                ->map(fn (PklJournal $j) => $this->formatJournal($j, $request))
                ->values(),
            'meta' => [
                'current_page' => $paginated->currentPage(),
                'last_page' => $paginated->lastPage(),
                'per_page' => $paginated->perPage(),
                'total' => $paginated->total(),
            ],
        ], 'Daftar Jurnal PKL berhasil diambil');
    }

    public function validateJournal(Request $request, PklJournal $pklJournal): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        if (! PklJournalResource::canUserValidateRecord($user, $pklJournal)) {
            return $this->errorResponse('Anda tidak memiliki izin untuk memvalidasi jurnal ini.', 403);
        }

        $validated = $request->validate([
            'validation_status' => ['required', Rule::in(['approved', 'rejected'])],
        ]);

        $pklJournal->update([
            'validation_status' => $validated['validation_status'],
            'validated_by' => $user->id,
            'validated_at' => Carbon::now('Asia/Jakarta'),
        ]);

        $pklJournal->load(['student', 'classroom', 'academicEvent', 'dudi', 'placement', 'validator']);

        $message = $validated['validation_status'] === 'approved'
            ? 'Jurnal siswa PKL berhasil disetujui.'
            : 'Jurnal siswa PKL ditandai perlu revisi.';

        return $this->successResponse(
            $this->formatJournal($pklJournal, $request),
            $message
        );
    }

    public function placements(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $dudiIds = $user->getManagedDudiIds();

        if (empty($dudiIds)) {
            return $this->successResponse([], 'Daftar siswa PKL berhasil diambil');
        }

        $query = PklPlacement::query()
            ->with([
                'student.classroom',
                'dudi',
                'supervisorTeacher',
                'assessment',
            ])
            ->whereIn('dudi_id', $dudiIds)
            ->where('status', '!=', 'Dibatalkan');

        if ($request->filled('dudi_id')) {
            $requestedDudiId = (int) $request->input('dudi_id');
            if (! in_array($requestedDudiId, $dudiIds, true)) {
                return $this->errorResponse('Anda tidak memiliki akses ke DUDI ini.', 403);
            }
            $query->where('dudi_id', $requestedDudiId);
        }

        if ($request->filled('search')) {
            $search = trim((string) $request->input('search'));
            $query->whereHas('student', fn (Builder $s) => $s
                ->where('full_name', 'like', "%{$search}%")
                ->orWhere('identity_number', 'like', "%{$search}%"));
        }

        $assessmentStatus = strtolower(trim((string) $request->input('assessment_status', '')));
        if ($assessmentStatus === 'assessed') {
            $query->whereHas('assessment');
        } elseif ($assessmentStatus === 'unassessed') {
            $query->whereDoesntHave('assessment');
        }

        $placements = $query->orderByDesc('start_date')->get();
        $placementIds = $placements->pluck('id')->all();

        $journalStats = PklJournal::query()
            ->whereIn('pkl_placement_id', $placementIds)
            ->selectRaw("
                pkl_placement_id,
                SUM(CASE WHEN status = 'Hadir' THEN 1 ELSE 0 END) as hadir_count,
                SUM(CASE WHEN status = 'Izin' THEN 1 ELSE 0 END) as izin_count,
                SUM(CASE WHEN status = 'Sakit' THEN 1 ELSE 0 END) as sakit_count,
                SUM(CASE WHEN validation_status IS NULL OR validation_status = 'pending' THEN 1 ELSE 0 END) as pending_count,
                COUNT(*) as total_count
            ")
            ->groupBy('pkl_placement_id')
            ->get()
            ->keyBy('pkl_placement_id');

        $result = $placements->map(function (PklPlacement $placement) use ($journalStats) {
            $stat = $journalStats->get($placement->id);

            return [
                'id' => $placement->id,
                'student_id' => $placement->student_id,
                'student_name' => $placement->student?->full_name ?? 'Siswa',
                'student_identifier' => $placement->student?->identity_number ?? '-',
                'classroom_name' => $placement->student?->classroom?->name ?? '-',
                'dudi_id' => $placement->dudi_id,
                'dudi_name' => $placement->dudi?->name ?? '-',
                'supervisor_teacher_name' => $placement->supervisorTeacher?->full_name ?? '-',
                'start_date' => $placement->start_date?->format('Y-m-d'),
                'end_date' => $placement->end_date?->format('Y-m-d'),
                'status' => $placement->status ?? 'Aktif',
                'journal_stats' => [
                    'total' => (int) ($stat->total_count ?? 0),
                    'hadir' => (int) ($stat->hadir_count ?? 0),
                    'izin' => (int) ($stat->izin_count ?? 0),
                    'sakit' => (int) ($stat->sakit_count ?? 0),
                    'pending' => (int) ($stat->pending_count ?? 0),
                ],
                'assessment' => $this->formatAssessment($placement->assessment),
            ];
        })->values();

        return $this->successResponse($result, 'Daftar siswa PKL berhasil diambil');
    }

    public function saveAssessment(Request $request, PklPlacement $pklPlacement): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $dudiIds = $user->getManagedDudiIds();

        if (! in_array((int) $pklPlacement->dudi_id, $dudiIds, true) || $pklPlacement->status === 'Dibatalkan') {
            return $this->errorResponse('Anda tidak memiliki izin untuk menilai siswa PKL ini.', 403);
        }

        $validated = $request->validate([
            'instructor_name' => ['nullable', 'string', 'max:150'],
            'discipline_score' => ['required', 'integer', 'min:0', 'max:100'],
            'tp1_description' => ['nullable', 'string', 'max:1000'],
            'teamwork_score' => ['required', 'integer', 'min:0', 'max:100'],
            'tp2_description' => ['nullable', 'string', 'max:1000'],
            'initiative_score' => ['required', 'integer', 'min:0', 'max:100'],
            'tp3_description' => ['nullable', 'string', 'max:1000'],
            'responsibility_score' => ['required', 'integer', 'min:0', 'max:100'],
            'tp4_description' => ['nullable', 'string', 'max:1000'],
            'technical_score' => ['required', 'integer', 'min:0', 'max:100'],
            'tp5_description' => ['nullable', 'string', 'max:1000'],
            'industry_notes' => ['nullable', 'string', 'max:2000'],
        ]);

        $payload = [
            'graded_by' => $user->id,
            'instructor_name' => trim((string) ($validated['instructor_name'] ?? '')) ?: $user->full_name,
            'discipline_score' => (int) $validated['discipline_score'],
            'tp1_description' => trim((string) ($validated['tp1_description'] ?? ''))
                ?: PklAssessment::resolveDefaultObjectiveDescription(1, (float) $validated['discipline_score']),
            'teamwork_score' => (int) $validated['teamwork_score'],
            'tp2_description' => trim((string) ($validated['tp2_description'] ?? ''))
                ?: PklAssessment::resolveDefaultObjectiveDescription(2, (float) $validated['teamwork_score']),
            'initiative_score' => (int) $validated['initiative_score'],
            'tp3_description' => trim((string) ($validated['tp3_description'] ?? ''))
                ?: PklAssessment::resolveDefaultObjectiveDescription(3, (float) $validated['initiative_score']),
            'responsibility_score' => (int) $validated['responsibility_score'],
            'tp4_description' => trim((string) ($validated['tp4_description'] ?? ''))
                ?: PklAssessment::resolveDefaultObjectiveDescription(4, (float) $validated['responsibility_score']),
            'technical_score' => (int) $validated['technical_score'],
            'tp5_description' => trim((string) ($validated['tp5_description'] ?? ''))
                ?: PklAssessment::resolveDefaultObjectiveDescription(5, (float) $validated['technical_score']),
            'industry_notes' => trim((string) ($validated['industry_notes'] ?? '')) ?: null,
            'assessed_at' => Carbon::now('Asia/Jakarta'),
        ];

        $assessment = PklAssessment::updateOrCreate(
            ['pkl_placement_id' => $pklPlacement->id],
            $payload
        );

        $assessment->load(['placement.dudi', 'grader']);

        return $this->successResponse(
            $this->formatAssessment($assessment),
            'Penilaian Raport PKL berhasil disimpan.'
        );
    }
}
