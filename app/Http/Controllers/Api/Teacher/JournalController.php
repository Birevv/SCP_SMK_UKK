<?php

namespace App\Http\Controllers\Api\Teacher;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\StoreJournalRequest;
use App\Http\Requests\Api\UpdateJournalRequest;
use App\Http\Resources\Api\JournalResource;
use App\Models\AcademicYear;
use App\Models\Attendance;
use App\Models\Journal;
use App\Models\Schedule;
use App\Services\AcademicCalendarService;
use App\Traits\ApiResponser;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class JournalController extends Controller
{
    use ApiResponser;

    public function index(Request $request): JsonResponse
    {
        $teacher = $request->user();

        if ($teacher && ($teacher->hasRole('Guru BK') || $teacher->role?->name === 'Guru BK') && ! $teacher->hasRole('Super Admin')) {
            return $this->errorResponse('Guru BK tidak diizinkan melihat jurnal mengajar', 403);
        }

        $query = Journal::with(['schedule.subject', 'schedule.classroom', 'schedule.room', 'attendances'])
            ->where('teacher_id', $teacher->id)
            ->latest('date');

        // Filter bulan
        if ($request->filled('month')) {
            $query->whereMonth('date', $request->month);
        }

        // Filter tahun
        if ($request->filled('year')) {
            $query->whereYear('date', $request->year);
        }

        // Filter cycle
        if ($request->filled('cycle_type')) {
            $query->whereHas('schedule', fn ($q) => $q->where('cycle_type', $request->cycle_type));
        }

        $perPage = $request->input('per_page', 15);
        $journals = $query->paginate($perPage);

        return $this->successResponse(
            JournalResource::collection($journals)->response()->getData(true),
            'Riwayat jurnal berhasil diambil'
        );
    }

    public function store(StoreJournalRequest $request): JsonResponse
    {
        $teacher = $request->user();

        if ($teacher && ($teacher->hasRole('Guru BK') || $teacher->role?->name === 'Guru BK') && ! $teacher->hasRole('Super Admin')) {
            return $this->errorResponse('Guru BK tidak diizinkan menginput jurnal mengajar', 403);
        }

        try {
            $data = $request->validated();
        } catch (\Throwable $e) {
            $data = $request->all();
        }

        $schedule = Schedule::with('classroom.classLevel')->findOrFail($data['schedule_id']);
        if ($schedule->teacher_id !== $teacher->id) {
            return $this->errorResponse('Anda tidak memiliki akses ke jadwal ini', 403);
        }

        $dateStr = Carbon::parse($data['date'])->toDateString();
        $calendarService = app(AcademicCalendarService::class);
        $exclusionsMap = $calendarService->buildExclusionsLookupMap($dateStr, $dateStr, AcademicYear::getActiveId());
        $kbmDisabledReason = $calendarService->getKbmDisabledReason($dateStr, $schedule->classroom?->classLevel?->name, $exclusionsMap);
        if ($kbmDisabledReason && ! Carbon::parse($dateStr)->isWeekend()) {
            return $this->errorResponse("Kelas {$schedule->classroom?->name} sedang {$kbmDisabledReason['badge_label']} ({$kbmDisabledReason['title']}), sehingga guru tidak perlu mengisi jurnal KBM.", 422);
        }

        $alreadyFilled = Journal::where('schedule_id', $data['schedule_id'])
            ->whereDate('date', $data['date'])
            ->exists();

        if ($alreadyFilled) {
            return $this->errorResponse('Jurnal untuk jadwal mengajar ini pada tanggal yang dipilih sudah pernah diisi.', 422);
        }

        $uploadedPhotoPaths = [];
        if ($request->hasFile('activity_photos')) {
            foreach ($request->file('activity_photos') as $file) {
                if ($file && count($uploadedPhotoPaths) < Journal::MAX_MULTI_PHOTOS) {
                    $uploadedPhotoPaths[] = $file->store('journal_photos', 'public');
                }
            }
        }
        if ($request->hasFile('activity_photo') && count($uploadedPhotoPaths) < Journal::MAX_MULTI_PHOTOS) {
            $uploadedPhotoPaths[] = $request->file('activity_photo')->store('journal_photos', 'public');
        }

        if (! empty($uploadedPhotoPaths)) {
            $data['activity_photos'] = $uploadedPhotoPaths;
            $data['activity_photo'] = $uploadedPhotoPaths[0];
        } else {
            unset($data['activity_photos'], $data['activity_photo']);
        }

        $data['teacher_id'] = $teacher->id;
        $attendancesData = $data['attendances'];
        unset($data['attendances']);

        try {
            $journal = DB::transaction(function () use ($data, $attendancesData) {
                $journal = Journal::create($data);

                foreach ($attendancesData as $att) {
                    Attendance::updateOrCreate(
                        [
                            'journal_id' => $journal->id,
                            'student_id' => $att['student_id'],
                        ],
                        [
                            'status' => $att['status'],
                            'date' => $data['date'],
                            'notes' => $att['notes'] ?? null,
                        ]
                    );
                }

                return $journal;
            });
        } catch (\Throwable $e) {
            foreach ($uploadedPhotoPaths as $path) {
                if (Storage::disk('public')->exists($path)) {
                    Storage::disk('public')->delete($path);
                }
            }

            report($e);

            return $this->errorResponse('Gagal menyimpan jurnal dan presensi: '.$e->getMessage(), 500);
        }

        $journal->load(['schedule.subject', 'schedule.classroom', 'schedule.room', 'attendances']);

        return $this->successResponse(new JournalResource($journal), 'Jurnal dan presensi berhasil disimpan', 201);
    }

    public function show(Request $request, Journal $journal): JsonResponse
    {
        $teacher = $request->user();

        if ($teacher && ($teacher->hasRole('Guru BK') || $teacher->role?->name === 'Guru BK') && ! $teacher->hasRole('Super Admin')) {
            return $this->errorResponse('Guru BK tidak diizinkan melihat jurnal mengajar', 403);
        }

        $isSuperAdmin = $teacher && ($teacher->hasRole('Super Admin') || $teacher->role?->name === 'Super Admin');
        if (! $isSuperAdmin && $journal->teacher_id !== $teacher?->id) {
            return $this->errorResponse('Anda tidak memiliki akses ke jurnal ini', 403);
        }

        $journal->load(['schedule.subject', 'schedule.classroom', 'schedule.room', 'attendances.student']);

        return $this->successResponse(new JournalResource($journal), 'Detail jurnal berhasil diambil');
    }

    public function update(UpdateJournalRequest $request, Journal $journal): JsonResponse
    {
        $teacher = $request->user();

        if ($teacher && ($teacher->hasRole('Guru BK') || $teacher->role?->name === 'Guru BK') && ! $teacher->hasRole('Super Admin')) {
            return $this->errorResponse('Guru BK tidak diizinkan mengubah jurnal mengajar', 403);
        }

        $isSuperAdmin = $teacher && ($teacher->hasRole('Super Admin') || $teacher->role?->name === 'Super Admin');
        if (! $isSuperAdmin && $journal->teacher_id !== $teacher?->id) {
            return $this->errorResponse('Anda tidak memiliki akses ke jurnal ini', 403);
        }

        $data = $request->validated();

        $currentPhotos = $journal->getAllPhotoPaths();
        $hasExistingPhotosParam = $request->exists('existing_photos');
        $hasNewFiles = $request->hasFile('activity_photos') || $request->hasFile('activity_photo');

        $newUploadedPaths = [];
        $finalPhotoPaths = null;

        if ($hasExistingPhotosParam || $hasNewFiles) {
            $keptPhotos = [];
            if ($hasExistingPhotosParam) {
                $requestedExisting = $request->input('existing_photos', []);
                if (is_array($requestedExisting)) {
                    foreach ($requestedExisting as $path) {
                        if (is_string($path)) {
                            $matched = $this->matchExistingPhotoPath($path, $currentPhotos);
                            if ($matched !== null && ! in_array($matched, $keptPhotos, true)) {
                                $keptPhotos[] = $matched;
                            }
                        }
                    }
                }
            }

            if ($request->hasFile('activity_photos')) {
                foreach ($request->file('activity_photos') as $file) {
                    if ($file && (count($keptPhotos) + count($newUploadedPaths)) < Journal::MAX_MULTI_PHOTOS) {
                        $newUploadedPaths[] = $file->store('journal_photos', 'public');
                    }
                }
            }
            if ($request->hasFile('activity_photo') && (count($keptPhotos) + count($newUploadedPaths)) < Journal::MAX_MULTI_PHOTOS) {
                $newUploadedPaths[] = $request->file('activity_photo')->store('journal_photos', 'public');
            }

            $finalPhotoPaths = array_slice(array_values(array_unique(array_merge($keptPhotos, $newUploadedPaths))), 0, Journal::MAX_MULTI_PHOTOS);
        }

        $attendancesData = $data['attendances'] ?? null;

        try {
            DB::transaction(function () use ($journal, $data, $finalPhotoPaths, $attendancesData) {
                $updatePayload = [
                    'teaching_material' => $data['teaching_material'],
                    'notes' => $data['notes'] ?? null,
                ];

                if ($finalPhotoPaths !== null) {
                    $updatePayload['activity_photos'] = ! empty($finalPhotoPaths) ? $finalPhotoPaths : null;
                    $updatePayload['activity_photo'] = $finalPhotoPaths[0] ?? null;
                }

                $journal->update($updatePayload);

                if (is_array($attendancesData)) {
                    foreach ($attendancesData as $att) {
                        Attendance::updateOrCreate(
                            [
                                'journal_id' => $journal->id,
                                'student_id' => $att['student_id'],
                            ],
                            [
                                'status' => $att['status'],
                                'date' => $journal->date,
                                'notes' => $att['notes'] ?? null,
                            ]
                        );
                    }
                }
            });
        } catch (\Throwable $e) {
            foreach ($newUploadedPaths as $path) {
                if (Storage::disk('public')->exists($path)) {
                    Storage::disk('public')->delete($path);
                }
            }

            report($e);

            return $this->errorResponse('Gagal memperbarui jurnal dan presensi: '.$e->getMessage(), 500);
        }

        if ($finalPhotoPaths !== null) {
            foreach ($currentPhotos as $oldPath) {
                if (! in_array($oldPath, $finalPhotoPaths, true) && Storage::disk('public')->exists($oldPath)) {
                    Storage::disk('public')->delete($oldPath);
                }
            }
        }

        $journal->refresh();
        $journal->load(['schedule.subject', 'schedule.classroom', 'schedule.room', 'attendances.student']);

        return $this->successResponse(new JournalResource($journal), 'Jurnal dan presensi berhasil diperbarui');
    }

    public function journalHistory(Request $request): JsonResponse
    {
        return $this->index($request);
    }

    public function storeJournal(StoreJournalRequest $request): JsonResponse
    {
        return $this->store($request);
    }

    /**
     * @param  array<int, string>  $currentPhotos
     */
    private function matchExistingPhotoPath(string $input, array $currentPhotos): ?string
    {
        $trimmed = trim($input);
        if ($trimmed === '') {
            return null;
        }

        foreach ($currentPhotos as $stored) {
            if ($trimmed === $stored || str_ends_with($trimmed, '/'.$stored) || str_ends_with($trimmed, $stored)) {
                return $stored;
            }
        }

        return null;
    }
}
