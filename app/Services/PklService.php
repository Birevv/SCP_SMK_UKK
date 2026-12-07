<?php

namespace App\Services;

use App\Enums\AcademicEventCategory;
use App\Models\AcademicEvent;
use App\Models\AcademicYear;
use App\Models\Classroom;
use App\Models\PklJournal;
use App\Models\User;
use Carbon\Carbon;

class PklService
{
    public function getStudentGrade(User $student): ?string
    {
        $classroom = $student->classroom;
        if (! $classroom && $student->classroom_id) {
            $classroom = Classroom::with('classLevel')->find($student->classroom_id);
        }

        if (! $classroom) {
            return null;
        }

        return $classroom->classLevel?->name;
    }

    public function getActivePklEventForGrade(?string $grade, ?Carbon $date = null, ?int $academicYearId = null): ?AcademicEvent
    {
        if (! $grade) {
            return null;
        }

        $targetDate = ($date ? $date->copy() : Carbon::today('Asia/Jakarta'))->startOfDay();
        $resolvedYearId = $academicYearId ?? AcademicYear::getActiveId();

        $query = AcademicEvent::query()
            ->where('category', AcademicEventCategory::PKL->value)
            ->forDateRange($targetDate, $targetDate)
            ->where(function ($q) use ($grade) {
                $q->whereNull('target_grades')
                    ->orWhereJsonContains('target_grades', $grade);
            });

        if ($resolvedYearId) {
            $query->where(function ($q) use ($resolvedYearId) {
                $q->where('academic_year_id', $resolvedYearId)
                    ->orWhereNull('academic_year_id');
            });
        }

        return $query->orderByDesc('id')->first();
    }

    public function isStudentInPklPeriod(User $student, ?Carbon $date = null): bool
    {
        if (! $this->isStudentRole($student)) {
            return false;
        }

        $grade = $this->getStudentGrade($student);

        return $this->getActivePklEventForGrade($grade, $date) !== null;
    }

    /**
     * Mengecek apakah siswa sedang dalam periode PKL hari ini ATAU kemarin (masih dalam jendela batas 1 hari).
     */
    public function isStudentInPklWindow(User $student, ?Carbon $now = null): bool
    {
        if (! $this->isStudentRole($student)) {
            return false;
        }

        $now = ($now ? $now->copy() : Carbon::now('Asia/Jakarta'));
        $today = $now->copy()->startOfDay();
        $yesterday = $today->copy()->subDay();
        $grade = $this->getStudentGrade($student);

        return $this->getActivePklEventForGrade($grade, $today) !== null
            || $this->getActivePklEventForGrade($grade, $yesterday) !== null;
    }

    public function isHolidayExemptedForPkl(Carbon $date, ?string $grade, ?int $academicYearId = null): bool
    {
        $resolvedYearId = $academicYearId ?? AcademicYear::getActiveId();

        $query = AcademicEvent::query()
            ->forDateRange($date, $date)
            ->where('is_holiday', true)
            ->where('requires_attendance', false)
            ->where(function ($q) use ($grade) {
                $q->whereNull('target_grades');
                if ($grade) {
                    $q->orWhereJsonContains('target_grades', $grade);
                }
            });

        if ($resolvedYearId) {
            $query->where(function ($q) use ($resolvedYearId) {
                $q->where('academic_year_id', $resolvedYearId)
                    ->orWhereNull('academic_year_id');
            });
        }

        return $query->exists();
    }

    /**
     * Hari kerja wajib PKL: Senin-Jumat dalam rentang PKL dan bukan hari libur nasional.
     * Sabtu & Minggu bersifat opsional (tetap boleh diisi jika DUDI masuk, tidak memicu reminder).
     */
    public function isMandatoryPklDay(Carbon $date, ?string $grade, ?int $academicYearId = null): bool
    {
        if ($date->isWeekend()) {
            return false;
        }

        if ($this->getActivePklEventForGrade($grade, $date, $academicYearId) === null) {
            return false;
        }

        return ! $this->isHolidayExemptedForPkl($date, $grade, $academicYearId);
    }

    /**
     * Validasi server-side pengisian Jurnal PKL untuk tanggal tertentu dengan batas toleransi H+1 (1 hari).
     *
     * @return array{allowed: bool, reason: ?string, event: ?AcademicEvent, deadline_at: ?Carbon}
     */
    public function canFillForDate(
        User $student,
        Carbon $targetDate,
        ?Carbon $now = null,
        ?int $ignoreJournalId = null
    ): array {
        $now = ($now ? $now->copy() : Carbon::now('Asia/Jakarta'));
        $today = $now->copy()->startOfDay();
        $targetDay = $targetDate->copy()->startOfDay();

        if (! $this->isStudentRole($student)) {
            return [
                'allowed' => false,
                'reason' => 'Hanya siswa yang dapat mengisi Jurnal PKL.',
                'event' => null,
                'deadline_at' => null,
            ];
        }

        if ($targetDay->greaterThan($today)) {
            return [
                'allowed' => false,
                'reason' => 'Jurnal PKL tidak dapat diisi untuk tanggal mendatang.',
                'event' => null,
                'deadline_at' => null,
            ];
        }

        $grade = $this->getStudentGrade($student);
        $event = $this->getActivePklEventForGrade($grade, $targetDay);

        if (! $event) {
            return [
                'allowed' => false,
                'reason' => 'Tanggal yang dipilih tidak berada dalam periode PKL aktif untuk tingkat kelas Anda.',
                'event' => null,
                'deadline_at' => null,
            ];
        }

        // Batas waktu toleransi H+1 (maksimal pukul 23:59:59 hari berikutnya)
        $deadlineAt = $targetDay->copy()->addDay()->endOfDay();
        if ($now->greaterThan($deadlineAt)) {
            return [
                'allowed' => false,
                'reason' => 'Batas waktu pengisian Jurnal PKL (1 hari setelah kegiatan) untuk tanggal ini sudah berakhir.',
                'event' => $event,
                'deadline_at' => $deadlineAt,
            ];
        }

        $alreadyExists = PklJournal::query()
            ->where('student_id', $student->id)
            ->whereDate('date', $targetDay->toDateString())
            ->when($ignoreJournalId, fn ($q) => $q->where('id', '!=', $ignoreJournalId))
            ->exists();

        if ($alreadyExists) {
            return [
                'allowed' => false,
                'reason' => 'Jurnal PKL untuk tanggal ini sudah pernah diisi.',
                'event' => $event,
                'deadline_at' => $deadlineAt,
            ];
        }

        return [
            'allowed' => true,
            'reason' => null,
            'event' => $event,
            'deadline_at' => $deadlineAt,
        ];
    }

    /**
     * Ringkasan status & jendela pengisian Jurnal PKL siswa untuk Dashboard & API.
     */
    public function resolvePklJournalWindow(User $student, ?Carbon $now = null): array
    {
        $now = ($now ? $now->copy() : Carbon::now('Asia/Jakarta'));
        $today = $now->copy()->startOfDay();
        $yesterday = $today->copy()->subDay();
        $grade = $this->getStudentGrade($student);

        $todayEvent = $this->isStudentRole($student) ? $this->getActivePklEventForGrade($grade, $today) : null;
        $yesterdayEvent = $this->isStudentRole($student) ? $this->getActivePklEventForGrade($grade, $yesterday) : null;
        $activeEvent = $todayEvent ?? $yesterdayEvent;

        if (! $activeEvent) {
            return [
                'is_active' => false,
                'is_pkl_today' => false,
                'is_mandatory_today' => false,
                'is_weekend_optional' => false,
                'event_id' => null,
                'event_title' => null,
                'start_date' => null,
                'end_date' => null,
                'has_filled_today' => false,
                'can_fill_today' => false,
                'has_unfilled_yesterday' => false,
                'pending_dates' => [],
                'deadline_at' => null,
                'deadline_label' => null,
                'filled_count' => 0,
                'last_workplace_name' => null,
            ];
        }

        $todayFilled = PklJournal::where('student_id', $student->id)
            ->whereDate('date', $today->toDateString())
            ->exists();

        $yesterdayFilled = PklJournal::where('student_id', $student->id)
            ->whereDate('date', $yesterday->toDateString())
            ->exists();

        $isMandatoryToday = $todayEvent !== null && $this->isMandatoryPklDay($today, $grade);
        $isMandatoryYesterday = $yesterdayEvent !== null && $this->isMandatoryPklDay($yesterday, $grade);
        $hasUnfilledYesterday = $isMandatoryYesterday && ! $yesterdayFilled;

        $pendingDates = [];
        if ($hasUnfilledYesterday) {
            $pendingDates[] = [
                'date' => $yesterday->toDateString(),
                'date_label' => $yesterday->copy()->locale('id')->translatedFormat('l, d M Y'),
                'deadline_at' => $yesterday->copy()->addDay()->endOfDay()->toIso8601String(),
                'deadline_label' => 'Hari ini, 23:59 WIB',
            ];
        }

        if ($isMandatoryToday && ! $todayFilled) {
            $pendingDates[] = [
                'date' => $today->toDateString(),
                'date_label' => $today->copy()->locale('id')->translatedFormat('l, d M Y'),
                'deadline_at' => $today->copy()->addDay()->endOfDay()->toIso8601String(),
                'deadline_label' => 'Besok, 23:59 WIB',
            ];
        }

        $deadlineAt = $hasUnfilledYesterday
            ? $yesterday->copy()->addDay()->endOfDay()
            : ($todayEvent ? $today->copy()->addDay()->endOfDay() : null);

        $deadlineLabel = $hasUnfilledYesterday
            ? 'Batas pengisian jurnal kemarin: Hari ini, 23:59 WIB'
            : ($todayEvent ? 'Batas pengisian hari ini: Besok, 23:59 WIB' : null);

        $filledCount = PklJournal::where('student_id', $student->id)
            ->whereBetween('date', [$activeEvent->start_date->toDateString(), $activeEvent->end_date->toDateString()])
            ->count();

        $lastWorkplace = PklJournal::where('student_id', $student->id)
            ->whereNotNull('workplace_name')
            ->latest('date')
            ->value('workplace_name');

        return [
            'is_active' => true,
            'is_pkl_today' => $todayEvent !== null,
            'is_mandatory_today' => $isMandatoryToday,
            'is_weekend_optional' => $todayEvent !== null && $today->isWeekend(),
            'event_id' => $activeEvent->id,
            'event_title' => $activeEvent->title,
            'start_date' => $activeEvent->start_date->toDateString(),
            'end_date' => $activeEvent->end_date->toDateString(),
            'has_filled_today' => $todayFilled,
            'can_fill_today' => $todayEvent !== null && ! $todayFilled,
            'has_unfilled_yesterday' => $hasUnfilledYesterday,
            'pending_dates' => $pendingDates,
            'deadline_at' => $deadlineAt?->toIso8601String(),
            'deadline_label' => $deadlineLabel,
            'filled_count' => $filledCount,
            'last_workplace_name' => $lastWorkplace,
        ];
    }

    protected function isStudentRole(User $user): bool
    {
        return $user->hasRole('Siswa') || $user->role?->name === 'Siswa';
    }
}
