<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\StorePklJournalRequest;
use App\Http\Resources\Api\PklJournalResource;
use App\Models\AcademicYear;
use App\Models\PklJournal;
use App\Services\PklService;
use App\Traits\ApiResponser;
use Carbon\Carbon;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class StudentPklJournalController extends Controller
{
    use ApiResponser;

    public function index(Request $request, PklService $pklService): JsonResponse
    {
        $student = $request->user();

        if (! $pklService->isStudentInPklWindow($student)) {
            return $this->errorResponse('Fitur Jurnal PKL hanya tersedia pada periode PKL aktif untuk tingkat kelas Anda.', 403);
        }

        $query = PklJournal::with(['classroom', 'academicEvent', 'dudi', 'placement'])
            ->where('student_id', $student->id)
            ->latest('date');

        if ($request->filled('month')) {
            $query->whereMonth('date', $request->month);
        }

        if ($request->filled('year')) {
            $query->whereYear('date', $request->year);
        }

        $perPage = max(1, min(100, (int) $request->input('per_page', 20)));
        $journals = $query->paginate($perPage);

        return $this->successResponse([
            'pkl_status' => $pklService->resolvePklJournalWindow($student),
            'journals' => PklJournalResource::collection($journals)->response()->getData(true),
        ], 'Daftar Jurnal PKL berhasil diambil');
    }

    public function store(StorePklJournalRequest $request, PklService $pklService): JsonResponse
    {
        $student = $request->user();
        $data = $request->validated();

        $targetDate = Carbon::parse($data['date']);
        $check = $pklService->canFillForDate($student, $targetDate, Carbon::now('Asia/Jakarta'));

        if (! $check['allowed']) {
            return $this->errorResponse($check['reason'] ?? 'Pengisian Jurnal PKL tidak diizinkan.', 422);
        }

        $isHoliday = ($data['status'] ?? 'Hadir') === 'Libur';

        $uploadedPhotos = [];
        if (! $isHoliday) {
            if ($request->hasFile('activity_photos')) {
                foreach ($request->file('activity_photos') as $file) {
                    if ($file && count($uploadedPhotos) < PklJournal::MAX_MULTI_PHOTOS) {
                        $uploadedPhotos[] = $file->store('pkl_journal_photos', 'public');
                    }
                }
            }
            if ($request->hasFile('activity_photo') && count($uploadedPhotos) < PklJournal::MAX_MULTI_PHOTOS) {
                $uploadedPhotos[] = $request->file('activity_photo')->store('pkl_journal_photos', 'public');
            }
        }

        if (! $isHoliday && ! empty($uploadedPhotos)) {
            $data['activity_photos'] = $uploadedPhotos;
            $data['activity_photo'] = $uploadedPhotos[0];
        } elseif ($isHoliday) {
            $data['activity_photos'] = null;
            $data['activity_photo'] = null;
        } else {
            unset($data['activity_photos'], $data['activity_photo']);
        }
        unset($data['existing_photos']);

        $classroom = $student->classroom;
        $activePlacement = $student->activePklPlacement()->with('dudi')->first();

        $data['student_id'] = $student->id;
        $data['classroom_id'] = $classroom?->id ?? $student->classroom_id;
        $data['academic_year_id'] = AcademicYear::getActiveId();
        $data['academic_event_id'] = $check['event']?->id;
        $data['pkl_placement_id'] = $activePlacement?->id;
        $data['dudi_id'] = $activePlacement?->dudi_id;
        if ($activePlacement?->dudi) {
            $data['workplace_name'] = $activePlacement->dudi->name;
        }
        if ($isHoliday) {
            $data['work_mode'] = null;
            $data['activity_description'] = null;
            $data['notes'] = null;
        } elseif (($data['status'] ?? 'Hadir') === 'Hadir') {
            $data['work_mode'] = $data['work_mode'] ?? 'WFO';
        } else {
            $data['work_mode'] = null;
        }

        $data['submitted_at'] = Carbon::now('Asia/Jakarta');

        try {
            $journal = PklJournal::create($data);
        } catch (UniqueConstraintViolationException) {
            return $this->errorResponse('Jurnal PKL untuk tanggal ini sudah pernah diisi.', 422);
        }

        $journal->load(['classroom', 'academicEvent', 'dudi', 'placement']);

        return $this->successResponse(new PklJournalResource($journal), 'Jurnal PKL berhasil disimpan', 201);
    }

    public function show(Request $request, PklJournal $pklJournal): JsonResponse
    {
        $student = $request->user();

        if ($pklJournal->student_id !== $student->id) {
            return $this->errorResponse('Anda tidak memiliki akses ke Jurnal PKL ini.', 403);
        }

        $pklJournal->load(['classroom', 'academicEvent', 'dudi', 'placement']);

        return $this->successResponse(new PklJournalResource($pklJournal), 'Detail Jurnal PKL berhasil diambil');
    }

    public function update(StorePklJournalRequest $request, PklJournal $pklJournal, PklService $pklService): JsonResponse
    {
        $student = $request->user();

        if ($pklJournal->student_id !== $student->id) {
            return $this->errorResponse('Anda tidak memiliki akses ke Jurnal PKL ini.', 403);
        }

        if ($pklJournal->isValidated()) {
            return $this->errorResponse('Jurnal PKL yang sudah disetujui pembimbing tidak dapat diubah.', 422);
        }

        $deadline = $pklJournal->date->copy()->addDay()->endOfDay();
        if (Carbon::now('Asia/Jakarta')->greaterThan($deadline)) {
            return $this->errorResponse('Batas waktu perubahan Jurnal PKL (1 hari) sudah berakhir.', 422);
        }

        $data = $request->validated();
        unset($data['date'], $data['student_id']);

        $lockedDudiName = $pklJournal->dudi?->name
            ?? $student->activePklPlacement()->with('dudi')->first()?->dudi?->name;

        if ($lockedDudiName) {
            $data['workplace_name'] = $lockedDudiName;
        }

        $effectiveStatus = $data['status'] ?? $pklJournal->status;
        $isHoliday = $effectiveStatus === 'Libur';

        if ($isHoliday) {
            $data['work_mode'] = null;
            $data['activity_description'] = null;
            $data['notes'] = null;
        } elseif ($effectiveStatus === 'Hadir') {
            $data['work_mode'] = $data['work_mode'] ?? $pklJournal->work_mode ?? 'WFO';
        } else {
            $data['work_mode'] = null;
        }

        $currentPhotos = $pklJournal->getAllPhotoPaths();
        $hasExistingPhotosParam = $request->exists('existing_photos');
        $hasNewFiles = $request->hasFile('activity_photos') || $request->hasFile('activity_photo');

        if ($isHoliday) {
            foreach ($currentPhotos as $oldPath) {
                $isSharedLeaveAttachment = $pklJournal->leave_request_id !== null
                    && str_starts_with($oldPath, 'leave_attachments/');
                if (! $isSharedLeaveAttachment && Storage::disk('public')->exists($oldPath)) {
                    Storage::disk('public')->delete($oldPath);
                }
            }
            $data['activity_photos'] = null;
            $data['activity_photo'] = null;
        } elseif ($hasExistingPhotosParam || $hasNewFiles) {
            $keptPhotos = [];
            if ($hasExistingPhotosParam) {
                $requestedExisting = $request->input('existing_photos', []);
                if (is_array($requestedExisting)) {
                    foreach ($requestedExisting as $path) {
                        if (is_string($path)) {
                            $normalized = $this->matchExistingPhotoPath($path, $currentPhotos);
                            if ($normalized !== null && ! in_array($normalized, $keptPhotos, true)) {
                                $keptPhotos[] = $normalized;
                            }
                        }
                    }
                }
            }

            $newUploaded = [];
            if ($request->hasFile('activity_photos')) {
                foreach ($request->file('activity_photos') as $file) {
                    if ($file && (count($keptPhotos) + count($newUploaded)) < PklJournal::MAX_MULTI_PHOTOS) {
                        $newUploaded[] = $file->store('pkl_journal_photos', 'public');
                    }
                }
            }
            if ($request->hasFile('activity_photo') && (count($keptPhotos) + count($newUploaded)) < PklJournal::MAX_MULTI_PHOTOS) {
                $newUploaded[] = $request->file('activity_photo')->store('pkl_journal_photos', 'public');
            }

            $finalPhotos = array_slice(array_values(array_unique(array_merge($keptPhotos, $newUploaded))), 0, PklJournal::MAX_MULTI_PHOTOS);

            foreach ($currentPhotos as $oldPath) {
                if (in_array($oldPath, $finalPhotos, true)) {
                    continue;
                }
                $isSharedLeaveAttachment = $pklJournal->leave_request_id !== null
                    && str_starts_with($oldPath, 'leave_attachments/');
                if (! $isSharedLeaveAttachment && Storage::disk('public')->exists($oldPath)) {
                    Storage::disk('public')->delete($oldPath);
                }
            }

            $data['activity_photos'] = ! empty($finalPhotos) ? $finalPhotos : null;
            $data['activity_photo'] = $finalPhotos[0] ?? null;
        } else {
            unset($data['activity_photo'], $data['activity_photos']);
        }
        unset($data['existing_photos']);

        $data['edit_logs'] = $pklJournal->appendEditLog(
            $pklJournal->only(['status', 'work_mode', 'workplace_name', 'activity_description', 'notes', 'activity_photo', 'activity_photos']),
            $data,
            $student->id
        );
        $data['edited_at'] = Carbon::now('Asia/Jakarta');

        $pklJournal->update($data);
        $pklJournal->load(['classroom', 'academicEvent', 'dudi', 'placement']);

        return $this->successResponse(new PklJournalResource($pklJournal), 'Jurnal PKL berhasil diperbarui');
    }

    /**
     * Match a submitted existing photo path or URL back to one of the record's stored relative paths.
     *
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
