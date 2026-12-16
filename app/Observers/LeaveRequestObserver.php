<?php

namespace App\Observers;

use App\Models\AcademicYear;
use App\Models\Attendance;
use App\Models\Journal;
use App\Models\LeaveRequest;
use App\Models\PklJournal;
use App\Services\PklService;
use Carbon\Carbon;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

class LeaveRequestObserver
{
    /**
     * Handle the LeaveRequest "created" event.
     * - Jika langsung Approved, sinkronkan presensi KBM.
     * - Untuk siswa PKL aktif, langsung sinkronkan ke Jurnal PKL & Dashboard PKL
     *   (termasuk saat masih Pending agar langsung tercatat dan tidak perlu isi ganda).
     */
    public function created(LeaveRequest $leaveRequest): void
    {
        if ($leaveRequest->status === 'Approved') {
            $this->syncAttendance($leaveRequest);
        }

        $this->syncPklJournals($leaveRequest);
    }

    /**
     * Handle the LeaveRequest "updated" event.
     * Saat Surat Izin berubah status/tanggal/alasan:
     * - Jika Approved: sinkronkan presensi KBM & tandai Jurnal PKL tersinkron sebagai approved.
     * - Jika Rejected: hapus Jurnal PKL hasil sinkronisasi otomatis.
     * - Jika Pending: perbarui/sinkronkan Jurnal PKL dengan status validasi pending.
     */
    public function updated(LeaveRequest $leaveRequest): void
    {
        if ($leaveRequest->wasChanged('status') && $leaveRequest->status === 'Approved') {
            $this->syncAttendance($leaveRequest);
        }

        $this->syncPklJournals($leaveRequest);
    }

    /**
     * Handle the LeaveRequest "deleting" event.
     */
    public function deleting(LeaveRequest $leaveRequest): void
    {
        if (Schema::hasColumn('pkl_journals', 'leave_request_id')) {
            PklJournal::where('leave_request_id', $leaveRequest->id)->delete();
        }

        foreach ($leaveRequest->getAllPhotoPaths() as $path) {
            if (Storage::disk('public')->exists($path)) {
                Storage::disk('public')->delete($path);
            }
        }
    }

    private function syncAttendance(LeaveRequest $leaveRequest): void
    {
        $student = $leaveRequest->student;
        if (! $student) {
            return;
        }

        $classroomIds = $student->classrooms()->pluck('classrooms.id');
        if ($classroomIds->isEmpty()) {
            return;
        }

        // Cari semua jurnal di kelas siswa tersebut pada rentang tanggal izin
        $journals = Journal::whereHas('schedule', function ($q) use ($classroomIds) {
            $q->whereIn('classroom_id', $classroomIds);
        })
            ->whereBetween('date', [$leaveRequest->start_date, $leaveRequest->end_date])
            ->get();

        $reasonStr = $leaveRequest->reason_type instanceof \App\Enums\ReasonTypeEnum
            ? $leaveRequest->reason_type->value
            : (string) $leaveRequest->reason_type;

        $normalizedStatus = match (strtolower(str_replace(' ', '_', $reasonStr))) {
            'sakit' => 'Sakit',
            default => 'Izin',
        };

        foreach ($journals as $journal) {
            Attendance::updateOrCreate(
                [
                    'journal_id' => $journal->id,
                    'student_id' => $student->id,
                ],
                [
                    'status' => $normalizedStatus,
                    'date' => $journal->date,
                    'notes' => 'Otomatis tersinkronisasi dari Pengajuan Izin Approved'.($leaveRequest->leave_time ? ' (Sesi Mulai '.substr((string) $leaveRequest->leave_time, 0, 5).')' : ''),
                ]
            );
        }
    }

    /**
     * Sinkronisasi otomatis pengajuan Surat Izin / Sakit siswa PKL ke tabel `pkl_journals`
     * sehingga langsung tampil pada menu Jurnal PKL dan Dashboard PKL (PklMonitoring).
     */
    public function syncPklJournals(LeaveRequest $leaveRequest): void
    {
        if (! Schema::hasColumn('pkl_journals', 'leave_request_id')) {
            return;
        }

        if ($leaveRequest->status === 'Rejected') {
            PklJournal::where('leave_request_id', $leaveRequest->id)->delete();

            return;
        }

        $student = $leaveRequest->student;
        if (! $student || ! $leaveRequest->start_date) {
            return;
        }

        $pklService = app(PklService::class);
        $activePlacement = $student->activePklPlacement()->with('dudi')->first();
        $grade = $pklService->getStudentGrade($student);

        $period = $activePlacement
            ? $pklService->resolvePklPeriodForPlacement($activePlacement)
            : ['start_date' => null, 'end_date' => null];
        $periodStart = $period['start_date']?->copy()->startOfDay()
            ?? $activePlacement?->start_date?->copy()->startOfDay();
        $periodEnd = $period['end_date']?->copy()->startOfDay()
            ?? $activePlacement?->end_date?->copy()->startOfDay();

        $start = Carbon::parse($leaveRequest->start_date)->startOfDay();
        $end = $leaveRequest->end_date
            ? Carbon::parse($leaveRequest->end_date)->startOfDay()
            : $start->copy();
        if ($end->lt($start)) {
            $end = $start->copy();
        }

        $isMultiDay = $start->lt($end);
        $targetDates = [];

        $cursor = $start->copy();
        while ($cursor->lte($end)) {
            $pklEvent = $grade
                ? $pklService->getActivePklEventForGrade($grade, $cursor, $activePlacement?->academic_year_id)
                : null;

            $inPlacementPeriod = false;
            if ($activePlacement) {
                if ($periodStart && $periodEnd) {
                    $inPlacementPeriod = $cursor->between($periodStart, $periodEnd);
                } else {
                    $inPlacementPeriod = true;
                }
            }

            if ($pklEvent !== null || $inPlacementPeriod) {
                $skipWeekend = $isMultiDay && $cursor->isWeekend();
                $skipHoliday = $pklService->isHolidayExemptedForPkl($cursor, $grade, $activePlacement?->academic_year_id);

                if (! $skipWeekend && ! $skipHoliday) {
                    $targetDates[$cursor->toDateString()] = $pklEvent;
                }
            }

            $cursor->addDay();
        }

        $validDateKeys = array_keys($targetDates);

        // Hapus jurnal hasil sinkronisasi izin ini yang tanggalnya sudah keluar dari rentang terbaru
        PklJournal::where('leave_request_id', $leaveRequest->id)
            ->get()
            ->filter(fn (PklJournal $j): bool => ! in_array($j->date?->toDateString(), $validDateKeys, true))
            ->each->delete();

        if (empty($targetDates)) {
            return;
        }

        $reasonLabel = LeaveRequest::normalizeReasonType($leaveRequest->reason_type) ?? 'Izin';
        $pklStatus = $reasonLabel === 'Sakit' ? 'Sakit' : 'Izin';
        $isApproved = $leaveRequest->status === 'Approved';
        $validationStatus = $isApproved ? 'approved' : 'pending';
        $statusText = $isApproved ? 'Disetujui' : 'Menunggu Verifikasi';

        $cleanDescription = trim((string) ($leaveRequest->description ?? ''));
        $activityDescription = $cleanDescription !== ''
            ? "[Surat {$reasonLabel}] {$cleanDescription}"
            : "Pengajuan Surat {$reasonLabel} melalui menu Surat Izin / Sakit.";

        $timeSuffix = $leaveRequest->leave_time
            ? ' (Jam '.substr((string) $leaveRequest->leave_time, 0, 5).' WIB)'
            : '';
        $notes = "Otomatis tersinkronisasi dari Surat Izin / Sakit ({$statusText}){$timeSuffix}.";

        $hasActivityPhotosCol = Schema::hasColumn('pkl_journals', 'activity_photos');
        $imageAttachments = array_values(array_filter(
            array_map(fn (string $p) => $this->resolveImageAttachment($p), $leaveRequest->getAllPhotoPaths())
        ));
        $photoPath = $imageAttachments[0] ?? null;
        $classroomId = $student->classroom?->id ?? $student->classroom_id;
        $academicYearId = $activePlacement?->academic_year_id ?? AcademicYear::getActiveId();
        $workplaceName = $activePlacement?->dudi?->name;

        foreach ($targetDates as $dateKey => $pklEvent) {
            $existing = PklJournal::where('student_id', $student->id)
                ->whereDate('date', $dateKey)
                ->first();

            if ($existing) {
                // Hanya perbarui jika jurnal pada tanggal tersebut memang dibuat otomatis dari izin ini
                if ((int) ($existing->leave_request_id ?? 0) === (int) $leaveRequest->id) {
                    $updateData = [
                        'classroom_id' => $classroomId ?? $existing->classroom_id,
                        'academic_year_id' => $academicYearId ?? $existing->academic_year_id,
                        'academic_event_id' => $pklEvent?->id ?? $existing->academic_event_id,
                        'pkl_placement_id' => $activePlacement?->id ?? $existing->pkl_placement_id,
                        'dudi_id' => $activePlacement?->dudi_id ?? $existing->dudi_id,
                        'workplace_name' => $workplaceName ?? $existing->workplace_name,
                        'status' => $pklStatus,
                        'work_mode' => null,
                        'activity_description' => $activityDescription,
                        'activity_photo' => $photoPath ?? $existing->activity_photo,
                        'notes' => $notes,
                        'validation_status' => $validationStatus,
                        'validated_by' => $isApproved ? $leaveRequest->verified_by : null,
                        'validated_at' => $isApproved ? ($existing->validated_at ?? Carbon::now('Asia/Jakarta')) : null,
                    ];
                    if ($hasActivityPhotosCol) {
                        $updateData['activity_photos'] = ! empty($imageAttachments) ? $imageAttachments : $existing->activity_photos;
                    }
                    $existing->update($updateData);
                }

                continue;
            }

            $createData = [
                'student_id' => $student->id,
                'classroom_id' => $classroomId,
                'academic_year_id' => $academicYearId,
                'academic_event_id' => $pklEvent?->id,
                'pkl_placement_id' => $activePlacement?->id,
                'leave_request_id' => $leaveRequest->id,
                'dudi_id' => $activePlacement?->dudi_id,
                'workplace_name' => $workplaceName,
                'date' => $dateKey,
                'status' => $pklStatus,
                'work_mode' => null,
                'activity_description' => $activityDescription,
                'activity_photo' => $photoPath,
                'notes' => $notes,
                'submitted_at' => $leaveRequest->created_at ?? Carbon::now('Asia/Jakarta'),
                'validation_status' => $validationStatus,
                'validated_by' => $isApproved ? $leaveRequest->verified_by : null,
                'validated_at' => $isApproved ? Carbon::now('Asia/Jakarta') : null,
            ];
            if ($hasActivityPhotosCol) {
                $createData['activity_photos'] = ! empty($imageAttachments) ? $imageAttachments : null;
            }
            PklJournal::create($createData);
        }
    }

    private function resolveImageAttachment(?string $attachmentPath): ?string
    {
        if (! $attachmentPath) {
            return null;
        }

        $ext = strtolower(pathinfo($attachmentPath, PATHINFO_EXTENSION));

        return in_array($ext, ['jpg', 'jpeg', 'png', 'webp'], true) ? $attachmentPath : null;
    }
}
