<?php

namespace App\Services;

use App\Enums\AcademicEventCategory;
use App\Models\AcademicEvent;
use App\Models\AcademicYear;
use App\Models\Classroom;
use App\Models\PklJournal;
use App\Models\PklPlacement;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;

class PklService
{
    /**
     * Filter query AcademicEvent agar mencakup kategori PKL maupun event "PKL" yang tersimpan di kategori Kegiatan Siswa,
     * serta mendukung target_grades null maupun array kosong [].
     */
    protected function applyPklEventFilter(Builder $query, ?string $grade = null, ?int $academicYearId = null): Builder
    {
        $query->where(function (Builder $q): void {
            $q->where('category', AcademicEventCategory::PKL->value)
                ->orWhere(function (Builder $sub): void {
                    $sub->where('category', AcademicEventCategory::KEGIATAN_SISWA->value)
                        ->where(function (Builder $t): void {
                            $t->whereRaw('LOWER(TRIM(title)) = ?', ['pkl'])
                                ->orWhereRaw('LOWER(title) LIKE ?', ['pelaksanaan pkl%'])
                                ->orWhereRaw('LOWER(title) LIKE ?', ['%praktik kerja lapangan%']);
                        });
                });
        });

        if ($grade !== null) {
            $query->where(function (Builder $q) use ($grade): void {
                $q->whereNull('target_grades')
                    ->orWhereJsonLength('target_grades', 0)
                    ->orWhereJsonContains('target_grades', $grade);
            });
        }

        if ($academicYearId !== null) {
            $query->where(function (Builder $q) use ($academicYearId): void {
                $q->where('academic_year_id', $academicYearId)
                    ->orWhereNull('academic_year_id');
            });
        }

        return $query;
    }
    /**
     * Mengambil rentang tanggal PKL (mulai & selesai) dari Kalender Akademik untuk penempatan siswa.
     * Memprioritaskan event PKL di Kalender Akademik (rentang multi-hari maupun pasangan milestone Pelepasan-Penarikan),
     * lalu fallback ke tanggal pada data penempatan jika kalender belum memiliki jadwal PKL.
     *
     * @return array{start_date: ?Carbon, end_date: ?Carbon}
     */
    public function resolvePklPeriodForPlacement(?PklPlacement $placement): array
    {
        $grade = $placement?->student ? $this->getStudentGrade($placement->student) : null;
        $today = Carbon::today('Asia/Jakarta');

        // 1. Cek event PKL aktif hari ini (mencakup multi-hari & pasangan milestone)
        if ($grade) {
            $activeEvent = $this->getActivePklEventForGrade($grade, $today, $placement?->academic_year_id);
            if ($activeEvent?->start_date && $activeEvent?->end_date && $activeEvent->start_date->lt($activeEvent->end_date)) {
                return [
                    'start_date' => $activeEvent->start_date->copy(),
                    'end_date' => $activeEvent->end_date->copy(),
                ];
            }
        }

        // 2. Cek rentang multi-hari PKL di Kalender Akademik (termasuk yang sudah selesai atau akan datang)
        $multiDayEvent = $this->applyPklEventFilter(AcademicEvent::query(), $grade)
            ->whereColumn('start_date', '<', 'end_date')
            ->orderByDesc('start_date')
            ->orderByDesc('id')
            ->first();

        if ($multiDayEvent?->start_date && $multiDayEvent?->end_date) {
            return [
                'start_date' => $multiDayEvent->start_date->copy(),
                'end_date' => $multiDayEvent->end_date->copy(),
            ];
        }

        // 3. Cek pasangan milestone Pelepasan/Penerjunan -> Penyerahan/Penarikan di Kalender Akademik
        $pairedRanges = $this->getPairedPklRangesForGrade($grade);
        if (! empty($pairedRanges)) {
            $latestRange = end($pairedRanges);

            return [
                'start_date' => $latestRange['start_date']->copy(),
                'end_date' => $latestRange['end_date']->copy(),
            ];
        }

        // 4. Cek event PKL tunggal apa pun di Kalender Akademik (ambil tanggal paling awal & paling akhir)
        $calendarEvents = $this->applyPklEventFilter(AcademicEvent::query(), $grade)
            ->orderBy('start_date')
            ->get();

        if ($calendarEvents->isNotEmpty()) {
            return [
                'start_date' => $calendarEvents->first()->start_date?->copy(),
                'end_date' => $calendarEvents->last()->end_date?->copy(),
            ];
        }

        // 5. Fallback ke tanggal penempatan jika Kalender Akademik belum memiliki event PKL
        return [
            'start_date' => $placement?->start_date?->copy(),
            'end_date' => $placement?->end_date?->copy(),
        ];
    }

    /**
     * Menentukan status jurnal harian siswa PKL pada tanggal tertentu berdasarkan Jurnal PKL dan Kalender Akademik.
     *
     * @return array{status: string, tone: 'success'|'warning'|'info'|'danger'|'gray', is_scheduled: bool}
     */
    public function resolveDailyJournalStatus(PklPlacement $placement, ?PklJournal $journal, Carbon $date): array
    {
        if ($journal) {
            $tone = match ($journal->status) {
                'Hadir' => 'success',
                'Sakit', 'Izin' => 'warning',
                default => 'gray',
            };

            return [
                'status' => $journal->status,
                'tone' => $tone,
                'is_scheduled' => true,
            ];
        }

        $targetDate = $date->copy()->startOfDay();
        $student = $placement->student;
        $grade = $student ? $this->getStudentGrade($student) : null;
        $activeEvent = $this->getActivePklEventForGrade($grade, $targetDate, $placement->academic_year_id);

        if (! $activeEvent) {
            $period = $this->resolvePklPeriodForPlacement($placement);
            if ($period['end_date'] && $targetDate->gt($period['end_date']->copy()->startOfDay())) {
                return [
                    'status' => 'PKL Selesai',
                    'tone' => 'success',
                    'is_scheduled' => false,
                ];
            }

            return [
                'status' => 'Belum Dimulai',
                'tone' => 'info',
                'is_scheduled' => false,
            ];
        }

        if ($this->isHolidayExemptedForPkl($targetDate, $grade, $placement->academic_year_id)) {
            return [
                'status' => 'Libur',
                'tone' => 'info',
                'is_scheduled' => false,
            ];
        }

        if ($targetDate->isWeekend()) {
            return [
                'status' => 'Opsional',
                'tone' => 'warning',
                'is_scheduled' => false,
            ];
        }

        return [
            'status' => 'Belum Isi',
            'tone' => 'danger',
            'is_scheduled' => true,
        ];
    }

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

        // 1. Cek event PKL langsung yang rentang start_date..end_date-nya mencakup tanggal target
        $directEvent = $this->applyPklEventFilter(AcademicEvent::query(), $grade, $resolvedYearId)
            ->forDateRange($targetDate, $targetDate)
            ->orderByRaw('CASE WHEN start_date < end_date THEN 0 ELSE 1 END')
            ->orderByDesc('id')
            ->first();

        // Jika ditemukan event multi-hari (rentang penuh), langsung kembalikan
        if ($directEvent && $directEvent->start_date && $directEvent->end_date && $directEvent->start_date->lt($directEvent->end_date)) {
            return $directEvent;
        }

        // 2. Cek rentang hasil pasangan milestone PKL (Pelepasan/Penerjunan <= tanggal <= Penyerahan/Penarikan)
        // Mencakup kasus lintas semester (misal Pelepasan di Ganjil, Penyerahan/Penarikan di Genap)
        $pairedEvent = $this->resolvePairedPklMilestoneEvent($grade, $targetDate, $academicYearId);
        if ($pairedEvent) {
            return $pairedEvent;
        }

        // 3. Fallback ke event PKL tunggal pada tanggal tersebut (jika memang hanya ada 1 hari tanpa pasangan)
        return $directEvent;
    }

    /**
     * Memasangkan event milestone Pelepasan/Penerjunan PKL dengan Penyerahan/Penarikan PKL
     * sehingga seluruh hari di antara kedua tanggal tersebut terdeteksi sebagai rentang aktif PKL.
     */
    public function resolvePairedPklMilestoneEvent(string $grade, Carbon $targetDate, ?int $academicYearId = null): ?AcademicEvent
    {
        $ranges = $this->getPairedPklRangesForGrade($grade, $academicYearId);

        foreach ($ranges as $range) {
            if ($targetDate->between($range['start_date'], $range['end_date'])) {
                /** @var AcademicEvent $baseEvent */
                $baseEvent = clone $range['start_event'];
                $baseEvent->setAttribute('start_date', $range['start_date']->toDateString());
                $baseEvent->setAttribute('end_date', $range['end_date']->toDateString());

                return $baseEvent;
            }
        }

        return null;
    }

    /**
     * Mengembalikan daftar rentang pasangan milestone PKL (pelepasan/penerjunan -> penyerahan/penarikan)
     * untuk tingkat kelas tertentu (atau semua tingkat jika $grade null).
     *
     * @return array<int, array{start_date: Carbon, end_date: Carbon, start_event: AcademicEvent, end_event: AcademicEvent}>
     */
    public function getPairedPklRangesForGrade(?string $grade = null, ?int $academicYearId = null): array
    {
        $query = $this->applyPklEventFilter(AcademicEvent::query(), $grade, $academicYearId)
            ->orderBy('start_date')
            ->orderBy('id');

        $events = $query->get();
        if ($events->count() < 2) {
            return [];
        }

        $startKeywords = '/\b(pelepasan|penerjunan|pengantaran|keberangkatan|mulai|awal)\b/i';
        $endKeywords = '/\b(penyerahan|penarikan|pemulangan|selesai|akhir|berakhir)\b/i';

        $startEvents = $events->filter(fn (AcademicEvent $ev) => preg_match($startKeywords, (string) $ev->title) === 1)->values();
        $endEvents = $events->filter(fn (AcademicEvent $ev) => preg_match($endKeywords, (string) $ev->title) === 1)->values();

        // Fallback jika tidak ada kata 'pelepasan/penerjunan' tetapi ada 'penyerahan' lalu 'penarikan'
        if ($startEvents->isEmpty() && $endEvents->count() >= 2) {
            $startEvents = $events->filter(fn (AcademicEvent $ev) => preg_match('/\bpenyerahan\b/i', (string) $ev->title) === 1)->values();
            $endEvents = $events->filter(fn (AcademicEvent $ev) => preg_match('/\b(penarikan|pemulangan|selesai|akhir|berakhir)\b/i', (string) $ev->title) === 1)->values();
        }

        $ranges = [];
        $usedEndIds = [];

        foreach ($startEvents as $startEv) {
            if (! $startEv->start_date) {
                continue;
            }

            $matchedEnd = null;
            foreach ($endEvents as $endEv) {
                if ($endEv->id === $startEv->id || in_array($endEv->id, $usedEndIds, true) || ! $endEv->end_date) {
                    continue;
                }

                if ($endEv->end_date->lt($startEv->start_date)) {
                    continue;
                }

                // Rentang wajar satu periode PKL maksimal 366 hari
                if ($startEv->start_date->diffInDays($endEv->end_date) > 366) {
                    continue;
                }

                // Pastikan tingkat kelas kompatibel (salah satu null atau beririsan)
                if (! $this->gradesCompatible($startEv->target_grades, $endEv->target_grades)) {
                    continue;
                }

                $matchedEnd = $endEv;
                break;
            }

            if ($matchedEnd) {
                $usedEndIds[] = $matchedEnd->id;
                $ranges[] = [
                    'start_date' => $startEv->start_date->copy()->startOfDay(),
                    'end_date' => $matchedEnd->end_date->copy()->startOfDay(),
                    'start_event' => $startEv,
                    'end_event' => $matchedEnd,
                ];
            }
        }

        return $ranges;
    }

    protected function gradesCompatible(?array $gradesA, ?array $gradesB): bool
    {
        if (empty($gradesA) || empty($gradesB)) {
            return true;
        }

        return count(array_intersect($gradesA, $gradesB)) > 0;
    }

    /**
     * Mengembalikan tanggal mulai (Penerjunan/Pelepasan) PKL paling awal untuk tingkat kelas tertentu
     * dalam rentang tahun ajaran terkait, digunakan untuk mengecualikan PSTS/PSAS kelas XII pasca PKL.
     */
    public function getPklStartDateForGrade(string $grade, ?Carbon $referenceDate = null): ?Carbon
    {
        $events = AcademicEvent::query()
            ->where('category', AcademicEventCategory::PKL->value)
            ->where(function ($q) use ($grade) {
                $q->whereNull('target_grades')
                    ->orWhereJsonContains('target_grades', $grade);
            })
            ->orderBy('start_date')
            ->get(['id', 'title', 'start_date', 'end_date', 'target_grades']);

        if ($events->isEmpty()) {
            return null;
        }

        $startKeywords = '/\b(penerjunan|pelepasan|pengantaran|keberangkatan|mulai|awal|pelaksanaan)\b/i';

        // Cari tanggal mulai PKL yang paling relevan (<= referenceDate dalam rentang 1 tahun ajaran)
        $candidates = $events->filter(function (AcademicEvent $ev) use ($startKeywords, $referenceDate) {
            if (! $ev->start_date) {
                return false;
            }

            $isStartOrRange = preg_match($startKeywords, (string) $ev->title) === 1
                || ($ev->end_date && $ev->start_date->lt($ev->end_date));

            if (! $isStartOrRange) {
                return false;
            }

            if ($referenceDate) {
                return $ev->start_date->lte($referenceDate)
                    && $ev->start_date->diffInDays($referenceDate) <= 366;
            }

            return true;
        });

        $matched = $candidates->sortBy('start_date')->first();

        return $matched?->start_date?->copy()->startOfDay();
    }

    /**
     * Mengecek apakah agenda PSTS/PSAS seharusnya disembunyikan untuk siswa kelas XII
     * karena jatuh pada/setelah tanggal penerjunan PKL (kelas XII fokus PKL).
     */
    public function isPostPklExamExemptedForGrade(AcademicEvent $event, ?string $grade): bool
    {
        if ($grade !== 'XII' || ! $event->start_date) {
            return false;
        }

        $title = (string) $event->title;
        if (preg_match('/\b(psts|psas)\b/i', $title) !== 1) {
            return false;
        }

        // Jika judul secara eksplisit menyebut Kelas XII, tetap tampilkan
        if (preg_match('/\b(?:kelas|kls)\.?\s*xii\b/i', $title) === 1) {
            return false;
        }

        $pklStartDate = $this->getPklStartDateForGrade('XII', $event->start_date->copy()->startOfDay());

        return $pklStartDate !== null && $event->start_date->copy()->startOfDay()->gte($pklStartDate);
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

        $activePlacement = $student->activePklPlacement()->with('dudi')->first();
        $lastWorkplace = $activePlacement?->dudi?->name
            ?? PklJournal::where('student_id', $student->id)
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
