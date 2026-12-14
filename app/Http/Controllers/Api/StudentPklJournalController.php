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

        if ($request->hasFile('activity_photo')) {
            $data['activity_photo'] = $request->file('activity_photo')->store('pkl_journal_photos', 'public');
        }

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
        if (($data['status'] ?? 'Hadir') === 'Hadir') {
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

        if (($data['status'] ?? $pklJournal->status) === 'Hadir') {
            $data['work_mode'] = $data['work_mode'] ?? $pklJournal->work_mode ?? 'WFO';
        } else {
            $data['work_mode'] = null;
        }

        if ($request->hasFile('activity_photo')) {
            $isSharedLeaveAttachment = $pklJournal->leave_request_id !== null
                && is_string($pklJournal->activity_photo)
                && str_starts_with($pklJournal->activity_photo, 'leave_attachments/');
            if (! $isSharedLeaveAttachment && $pklJournal->activity_photo && Storage::disk('public')->exists($pklJournal->activity_photo)) {
                Storage::disk('public')->delete($pklJournal->activity_photo);
            }
            $data['activity_photo'] = $request->file('activity_photo')->store('pkl_journal_photos', 'public');
        } else {
            unset($data['activity_photo']);
        }

        $data['edit_logs'] = $pklJournal->appendEditLog(
            $pklJournal->only(['status', 'work_mode', 'workplace_name', 'activity_description', 'notes', 'activity_photo']),
            $data,
            $student->id
        );
        $data['edited_at'] = Carbon::now('Asia/Jakarta');

        $pklJournal->update($data);
        $pklJournal->load(['classroom', 'academicEvent', 'dudi', 'placement']);

        return $this->successResponse(new PklJournalResource($pklJournal), 'Jurnal PKL berhasil diperbarui');
    }
}
