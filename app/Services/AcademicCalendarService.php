<?php

namespace App\Services;

use App\Enums\AcademicEventCategory;
use App\Models\AcademicEvent;
use App\Models\AcademicYear;
use Carbon\Carbon;
use Carbon\CarbonPeriod;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class AcademicCalendarService
{
    /**
     * Sinkronisasi hari libur nasional dari API resmi dengan dual fallback.
     * Hanya memasukkan tanggal merah yang berada dalam rentang start_date & end_date Tahun Ajaran.
     */
    public function syncNationalHolidays(AcademicYear $academicYear, int $year, bool $forceFullYear = false): array
    {
        /** @var CulturalCalendarService $culturalService */
        $culturalService = app(CulturalCalendarService::class);
        [$startDate, $endDate] = $culturalService->resolveSyncDateRange($academicYear, $year, $forceFullYear);

        $holidays = $this->fetchHolidaysFromApi($year);
        $syncedCount = 0;
        foreach ($holidays as $item) {
            $holidayDate = Carbon::parse($item['date']);
            $holidayName = trim($item['name']);

            // Filter ketat: Hanya simpan jika berada di dalam periode semester terpilih
            if ($holidayDate->between($startDate, $endDate)) {
                $isKemerdekaan = str_contains(strtolower($holidayName), 'kemerdekaan')
                    || str_contains(strtolower($holidayName), 'proklamasi')
                    || str_contains(strtolower($holidayName), 'upacara');

                AcademicEvent::updateOrCreate(
                    [
                        'academic_year_id' => $academicYear->id,
                        'start_date' => $holidayDate->toDateString(),
                        'title' => $holidayName,
                    ],
                    [
                        'end_date' => $holidayDate->toDateString(),
                        'category' => $isKemerdekaan ? AcademicEventCategory::UPACARA : AcademicEventCategory::LIBUR_NASIONAL,
                        'is_holiday' => true,
                        'disable_kbm' => true,
                        'requires_attendance' => $isKemerdekaan, // Wajib hadir upacara pada 17 Agustus
                        'target_grades' => null,           // Berlaku untuk seluruh sekolah
                        'is_all_day' => true,
                        'description' => 'Hari Libur Nasional Resmi (Sinkronisasi Otomatis)',
                        'created_by' => Auth::id(),
                    ]
                );

                $syncedCount++;
            }
        }

        return [
            'total_synced' => $syncedCount,
            'year' => $year,
            'semester' => $academicYear->name,
        ];
    }

    /**
     * Sinkronisasi hari besar keagamaan Islam & peringatan tradisi Jawa ke dalam Tahun Ajaran.
     * Mendukung fleksibilitas busana adat tradisional daerah (Gagrak: Kamis Pon / Kamis Pahing / custom).
     */
    public function syncCulturalEvents(
        AcademicYear $academicYear,
        int $year,
        bool $syncIslam = true,
        bool $syncJawa = true,
        bool $includeGagrak = false,
        ?string $gagrakHari = null,
        ?string $gagrakPasaran = null,
        ?string $gagrakTitle = null,
        bool $includeKamisPahing = false,
        bool $forceFullYear = false
    ): array {
        /** @var CulturalCalendarService $culturalService */
        $culturalService = app(CulturalCalendarService::class);
        $total = 0;
        $islamCount = 0;
        $jawaCount = 0;

        if ($syncIslam) {
            $islamResult = $culturalService->syncIslamicEvents($academicYear, $year, $forceFullYear);
            $islamCount = $islamResult['total_synced'];
            $total += $islamCount;
        }

        if ($syncJawa) {
            $jawaResult = $culturalService->syncJavaneseCulturalEvents(
                $academicYear,
                $year,
                includeGagrak: $includeGagrak,
                gagrakHari: $gagrakHari,
                gagrakPasaran: $gagrakPasaran,
                gagrakTitle: $gagrakTitle,
                includeKamisPahing: $includeKamisPahing,
                forceFullYear: $forceFullYear
            );
            $jawaCount = $jawaResult['total_synced'];
            $total += $jawaCount;
        }

        return [
            'total_synced' => $total,
            'islam_synced' => $islamCount,
            'jawa_synced' => $jawaCount,
            'year' => $year,
            'semester' => $academicYear->name,
        ];
    }

    /**
     * Mengambil data hari libur dengan strategi fallback bertingkat.
     */
    protected function fetchHolidaysFromApi(int $year): array
    {
        // 1. Endpoint Utama: api-hari-libur.vercel.app (SKB 3 Menteri)
        try {
            $response = Http::timeout(8)->get("https://api-hari-libur.vercel.app/api?year={$year}");
            if ($response->successful()) {
                $data = $response->json('data') ?? [];
                if (! empty($data)) {
                    return array_map(fn ($item) => [
                        'date' => $item['date'],
                        'name' => $item['description'] ?? $item['name'] ?? 'Libur Nasional',
                    ], $data);
                }
            }
        } catch (\Throwable $e) {
            Log::warning('Primary Holiday API failed: '.$e->getMessage());
        }

        // 2. Endpoint Fallback: Nager.Date Global Public API
        try {
            $response = Http::timeout(8)->get("https://date.nager.at/api/v3/PublicHolidays/{$year}/ID");
            if ($response->successful()) {
                $data = $response->json() ?? [];
                if (! empty($data)) {
                    return array_map(fn ($item) => [
                        'date' => $item['date'],
                        'name' => $item['localName'] ?? $item['name'] ?? 'Libur Nasional',
                    ], $data);
                }
            }
        } catch (\Throwable $e) {
            Log::warning('Fallback Nager Date API failed: '.$e->getMessage());
        }

        // 3. Fallback Data Preset Lokal
        return $this->getLocalHolidayPreset($year);
    }

    /**
     * Data preset lokal dasar jika server tidak memiliki koneksi internet.
     */
    protected function getLocalHolidayPreset(int $year): array
    {
        return [
            ['date' => "{$year}-01-01", 'name' => 'Tahun Baru Masehi'],
            ['date' => "{$year}-05-01", 'name' => 'Hari Buruh Internasional'],
            ['date' => "{$year}-06-01", 'name' => 'Hari Lahir Pancasila'],
            ['date' => "{$year}-08-17", 'name' => 'Hari Kemerdekaan Republik Indonesia'],
            ['date' => "{$year}-12-25", 'name' => 'Hari Raya Natal'],
        ];
    }

    /**
     * Membangun Map In-Memory Lookup Bebas N+1 untuk Presensi dan Jurnal KBM.
     */
    public function buildExclusionsLookupMap(string $startDate, string $endDate, ?int $academicYearId = null): array
    {
        $query = AcademicEvent::query()
            ->forDateRange($startDate, $endDate)
            ->where(function ($q) {
                $q->where('is_holiday', true)
                    ->orWhere('disable_kbm', true)
                    ->orWhere('requires_attendance', false);
            });

        if ($academicYearId) {
            $query->forAcademicYear($academicYearId);
        }

        $events = $query->get([
            'id', 'title', 'start_date', 'end_date', 'is_holiday',
            'disable_kbm', 'requires_attendance', 'target_grades', 'category',
        ]);

        $exclusions = [];
        foreach ($events as $event) {
            $period = CarbonPeriod::create($event->start_date, $event->end_date);
            foreach ($period as $date) {
                $dateKey = $date->toDateString();
                $exclusions[$dateKey][] = [
                    'title' => $event->title,
                    'is_holiday' => (bool) $event->is_holiday,
                    'disable_kbm' => (bool) $event->disable_kbm,
                    'requires_attendance' => (bool) $event->requires_attendance,
                    'target_grades' => $event->target_grades,
                    'category' => $event->category instanceof AcademicEventCategory ? $event->category->value : (string) $event->category,
                ];
            }
        }

        // Sertakan rentang pasangan milestone PKL (Pelepasan/Penerjunan -> Penyerahan/Penarikan)
        // agar hari-hari di antara keduanya juga menonaktifkan KBM kelas PKL
        $rangeStart = Carbon::parse($startDate)->startOfDay();
        $rangeEnd = Carbon::parse($endDate)->startOfDay();
        $pairedPklRanges = app(PklService::class)->getPairedPklRangesForGrade(null, $academicYearId);

        foreach ($pairedPklRanges as $pklRange) {
            $effectiveStart = $pklRange['start_date']->greaterThan($rangeStart) ? $pklRange['start_date'] : $rangeStart;
            $effectiveEnd = $pklRange['end_date']->lessThan($rangeEnd) ? $pklRange['end_date'] : $rangeEnd;

            if ($effectiveStart->gt($effectiveEnd)) {
                continue;
            }

            $startEvent = $pklRange['start_event'];
            $period = CarbonPeriod::create($effectiveStart, $effectiveEnd);
            foreach ($period as $date) {
                $dateKey = $date->toDateString();
                $exclusions[$dateKey][] = [
                    'title' => $startEvent->title,
                    'is_holiday' => (bool) $startEvent->is_holiday,
                    'disable_kbm' => (bool) $startEvent->disable_kbm,
                    'requires_attendance' => (bool) $startEvent->requires_attendance,
                    'target_grades' => $startEvent->target_grades,
                    'category' => AcademicEventCategory::PKL->value,
                ];
            }
        }

        return $exclusions;
    }

    /**
     * Helper Memory O(1): Apakah KBM Guru dinonaktifkan pada tanggal tersebut?
     * Hari Sabtu & Minggu otomatis dinonaktifkan (hari libur akhir pekan).
     */
    public function isKbmDisabled(string $dateString, ?string $grade, array $exclusionsMap): bool
    {
        $date = Carbon::parse($dateString);
        if ($date->isWeekend()) {
            return true;
        }

        if (! isset($exclusionsMap[$dateString])) {
            return false;
        }

        foreach ($exclusionsMap[$dateString] as $rule) {
            if ($rule['disable_kbm']) {
                if (empty($rule['target_grades']) || in_array($grade, $rule['target_grades'], true)) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * Mengembalikan alasan penonaktifan KBM (misal PKL, Libur Nasional, Ujian) untuk tanggal & tingkat kelas tertentu.
     *
     * @return array{category: string, title: string, badge_label: string, color: string}|null
     */
    public function getKbmDisabledReason(string $dateString, ?string $grade, array $exclusionsMap): ?array
    {
        $date = Carbon::parse($dateString);
        if ($date->isWeekend()) {
            return [
                'category' => 'weekend',
                'title' => 'Akhir Pekan',
                'badge_label' => 'Akhir Pekan',
                'color' => 'gray',
            ];
        }

        if (! isset($exclusionsMap[$dateString])) {
            return null;
        }

        foreach ($exclusionsMap[$dateString] as $rule) {
            if (! $rule['disable_kbm']) {
                continue;
            }

            if (empty($rule['target_grades']) || in_array($grade, $rule['target_grades'], true)) {
                $category = (string) ($rule['category'] ?? '');

                if ($category === AcademicEventCategory::PKL->value) {
                    return [
                        'category' => $category,
                        'title' => $rule['title'],
                        'badge_label' => 'Sedang PKL',
                        'color' => 'teal',
                    ];
                }

                if ($rule['is_holiday']) {
                    return [
                        'category' => $category,
                        'title' => $rule['title'],
                        'badge_label' => 'Hari Libur',
                        'color' => 'danger',
                    ];
                }

                return [
                    'category' => $category,
                    'title' => $rule['title'],
                    'badge_label' => 'Non-KBM',
                    'color' => 'warning',
                ];
            }
        }

        return null;
    }

    /**
     * Helper Memory O(1): Apakah siswa bebas dari kewajiban presensi pada tanggal tersebut?
     * Hari Sabtu & Minggu otomatis bebas presensi kecuali ada agenda khusus yang mewajibkan hadir.
     */
    public function isAttendanceExempted(string $dateString, ?string $grade, array $exclusionsMap): bool
    {
        $date = Carbon::parse($dateString);
        if ($date->isWeekend()) {
            if (isset($exclusionsMap[$dateString])) {
                foreach ($exclusionsMap[$dateString] as $rule) {
                    if ($rule['requires_attendance']) {
                        if (empty($rule['target_grades']) || in_array($grade, $rule['target_grades'], true)) {
                            return false; // Wajib hadir walau akhir pekan jika ada agenda khusus bertarget
                        }
                    }
                }
            }

            return true;
        }

        if (! isset($exclusionsMap[$dateString])) {
            return false;
        }

        foreach ($exclusionsMap[$dateString] as $rule) {
            // Bebas presensi jika libur resmi dan TIDAK mewajibkan presensi (seperti Upacara)
            if ($rule['is_holiday'] && ! $rule['requires_attendance']) {
                if (empty($rule['target_grades']) || in_array($grade, $rule['target_grades'], true)) {
                    return true;
                }
            }
        }

        return false;
    }
}
