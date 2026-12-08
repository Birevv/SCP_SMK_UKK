<?php

namespace Tests\Feature;

use App\Enums\AcademicEventCategory;
use App\Models\AcademicEvent;
use App\Models\AcademicYear;
use App\Models\ClassLevel;
use App\Models\Classroom;
use App\Models\Major;
use App\Models\PklJournal;
use App\Models\Role;
use App\Models\Rombel;
use App\Models\User;
use App\Services\AcademicCalendarService;
use App\Services\KaldikImportService;
use App\Services\PklService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Role as SpatieRole;
use Tests\TestCase;

class PklPhase1BugFixesTest extends TestCase
{
    use LazilyRefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    protected function createStudentWithGrade(string $gradeName, string $username): array
    {
        $siswaRole = Role::firstOrCreate(['name' => 'Siswa']);
        SpatieRole::firstOrCreate(['name' => 'Siswa', 'guard_name' => 'web']);

        $level = ClassLevel::firstOrCreate(['name' => $gradeName], ['level' => $gradeName === 'XII' ? 12 : 10]);
        $major = Major::firstOrCreate(['code' => 'RPL'], ['name' => 'Rekayasa Perangkat Lunak']);
        $rombel = Rombel::firstOrCreate(['number' => 1], ['name' => '1']);

        $classroom = Classroom::create([
            'name' => "{$gradeName} RPL 1",
            'class_level_id' => $level->id,
            'major_id' => $major->id,
            'rombel_id' => $rombel->id,
        ]);

        $student = User::factory()->create([
            'role_id' => $siswaRole->id,
            'classroom_id' => $classroom->id,
            'username' => $username,
            'status' => 'Aktif',
        ]);
        $student->assignRole('Siswa');

        return [$student, $classroom];
    }

    public function test_pkl_13_kaldik_import_persists_into_matching_active_year_without_disappearing(): void
    {
        $activeYear = AcademicYear::create([
            'name' => '2026/2027',
            'start_date' => '2026-07-01',
            'end_date' => '2027-06-30',
            'is_active' => true,
        ]);

        $service = app(KaldikImportService::class);
        $parsedData = [
            'start_year' => 2026,
            'end_year' => 2027,
            'events' => [
                [
                    'title' => 'Pelepasan PKL Kelas XII',
                    'start_date' => '2026-12-14',
                    'end_date' => '2026-12-14',
                    'category' => AcademicEventCategory::PKL->value,
                    'target_grades' => ['XII'],
                    'is_holiday' => false,
                    'disable_kbm' => true,
                    'requires_attendance' => false,
                ],
                [
                    'title' => 'Penyerahan PKL Kelas XII',
                    'start_date' => '2027-03-31',
                    'end_date' => '2027-03-31',
                    'category' => AcademicEventCategory::PKL->value,
                    'target_grades' => ['XII'],
                    'is_holiday' => false,
                    'disable_kbm' => true,
                    'requires_attendance' => false,
                ],
            ],
            'effective_weeks' => [],
        ];

        $result = $service->import($parsedData, 'auto', true);

        $this->assertTrue($result['success']);
        $this->assertSame(2, $result['total_events']);
        $this->assertSame([$activeYear->id], $result['academic_year_ids_affected']);

        $this->assertDatabaseHas('academic_events', [
            'academic_year_id' => $activeYear->id,
            'title' => 'Pelepasan PKL Kelas XII',
            'start_date' => '2026-12-14',
        ]);
        $this->assertDatabaseHas('academic_events', [
            'academic_year_id' => $activeYear->id,
            'title' => 'Penyerahan PKL Kelas XII',
            'start_date' => '2027-03-31',
        ]);
    }

    public function test_pkl_15_paired_pelepasan_and_penyerahan_detects_full_date_range_across_semesters(): void
    {
        $ganjil = AcademicYear::create([
            'name' => '2026/2027 - Ganjil',
            'start_date' => '2026-07-01',
            'end_date' => '2026-12-31',
            'is_active' => false,
        ]);

        $genap = AcademicYear::create([
            'name' => '2026/2027 - Genap',
            'start_date' => '2027-01-01',
            'end_date' => '2027-06-30',
            'is_active' => true,
        ]);

        AcademicEvent::create([
            'academic_year_id' => $ganjil->id,
            'title' => 'Pelepasan PKL Kelas XII',
            'category' => AcademicEventCategory::PKL,
            'target_grades' => ['XII'],
            'is_holiday' => false,
            'disable_kbm' => true,
            'requires_attendance' => false,
            'start_date' => '2026-12-14',
            'end_date' => '2026-12-14',
            'is_all_day' => true,
        ]);

        AcademicEvent::create([
            'academic_year_id' => $genap->id,
            'title' => 'Penyerahan PKL Kelas XII',
            'category' => AcademicEventCategory::PKL,
            'target_grades' => ['XII'],
            'is_holiday' => false,
            'disable_kbm' => true,
            'requires_attendance' => false,
            'start_date' => '2027-03-31',
            'end_date' => '2027-03-31',
            'is_all_day' => true,
        ]);

        [$studentXII] = $this->createStudentWithGrade('XII', 'siswa_pkl_15_xii');
        [$studentX] = $this->createStudentWithGrade('X', 'siswa_pkl_15_x');

        $pklService = app(PklService::class);

        // Sebelum pelepasan -> bukan PKL
        $this->assertFalse($pklService->isStudentInPklPeriod($studentXII, Carbon::parse('2026-12-13', 'Asia/Jakarta')));

        // Tanggal pelepasan, tengah periode, dan tanggal penyerahan -> aktif PKL
        $this->assertTrue($pklService->isStudentInPklPeriod($studentXII, Carbon::parse('2026-12-14', 'Asia/Jakarta')));
        $this->assertTrue($pklService->isStudentInPklPeriod($studentXII, Carbon::parse('2027-01-15', 'Asia/Jakarta')));
        $this->assertTrue($pklService->isStudentInPklPeriod($studentXII, Carbon::parse('2027-03-31', 'Asia/Jakarta')));

        // Setelah penyerahan -> bukan PKL
        $this->assertFalse($pklService->isStudentInPklPeriod($studentXII, Carbon::parse('2027-04-01', 'Asia/Jakarta')));

        // Kelas X tidak terdampak PKL kelas XII
        $this->assertFalse($pklService->isStudentInPklPeriod($studentX, Carbon::parse('2027-01-15', 'Asia/Jakarta')));

        // Siswa XII bisa mengisi jurnal di hari aktif tengah periode PKL
        Carbon::setTestNow(Carbon::parse('2027-01-15 14:00:00', 'Asia/Jakarta'));
        $canFill = $pklService->canFillForDate($studentXII, Carbon::parse('2027-01-15', 'Asia/Jakarta'));
        $this->assertTrue($canFill['allowed']);
        $this->assertSame('2026-12-14', $canFill['event']->start_date->toDateString());
        $this->assertSame('2027-03-31', $canFill['event']->end_date->toDateString());

        // AcademicCalendarService juga menonaktifkan KBM di tengah rentang PKL untuk kelas XII
        $calendarService = app(AcademicCalendarService::class);
        $exclusions = $calendarService->buildExclusionsLookupMap('2027-01-10', '2027-01-20');
        $this->assertTrue($calendarService->isKbmDisabled('2027-01-15', 'XII', $exclusions));
        $this->assertFalse($calendarService->isKbmDisabled('2027-01-15', 'X', $exclusions));
    }

    public function test_pkl_14_api_returns_photo_url_matching_request_host_and_normalized_path(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-14 10:00:00', 'Asia/Jakarta'));

        $year = AcademicYear::create([
            'name' => '2026/2027 - Ganjil',
            'start_date' => '2026-07-01',
            'end_date' => '2026-12-31',
            'is_active' => true,
        ]);

        $event = AcademicEvent::create([
            'academic_year_id' => $year->id,
            'title' => 'PKL Kelas XII',
            'category' => AcademicEventCategory::PKL,
            'target_grades' => ['XII'],
            'is_holiday' => false,
            'disable_kbm' => true,
            'requires_attendance' => false,
            'start_date' => '2026-12-01',
            'end_date' => '2026-12-31',
            'is_all_day' => true,
        ]);

        [$student, $classroom] = $this->createStudentWithGrade('XII', 'siswa_pkl_14_foto');

        $journal = PklJournal::create([
            'student_id' => $student->id,
            'classroom_id' => $classroom->id,
            'academic_year_id' => $year->id,
            'academic_event_id' => $event->id,
            'date' => '2026-12-14',
            'status' => 'Hadir',
            'workplace_name' => 'PT Contoh Nusantara',
            'activity_description' => 'Membuat modul laporan PKL',
            'activity_photo' => 'pkl_journal_photos\\bukti_test.jpg',
            'submitted_at' => now(),
        ]);

        Sanctum::actingAs($student);

        $response = $this->getJson('https://progreskelas.my.id/api/student/pkl-journals/'.$journal->id);

        $response->assertOk()
            ->assertJsonPath(
                'data.activity_photo_url',
                'https://progreskelas.my.id/storage/pkl_journal_photos/bukti_test.jpg'
            );
    }

    public function test_pkl_15_kaldik_csv_synthesizes_pkl_range_from_penerjunan_to_penarikan_across_semesters(): void
    {
        $ganjil = AcademicYear::create([
            'name' => '2026/2027 - Ganjil',
            'start_date' => '2026-07-01',
            'end_date' => '2026-12-31',
            'is_active' => false,
        ]);

        $genap = AcademicYear::create([
            'name' => '2026/2027 - Genap',
            'start_date' => '2027-01-01',
            'end_date' => '2027-06-30',
            'is_active' => true,
        ]);

        $csv = <<<'CSV'
KALENDER PENDIDIKAN TAHUN AJARAN 2026/2027,,,,,,,,,,,,,,,,,,,,,,,,,,,,
SMKN 1 BANTUL,,,,,,,,,,,,,,,,,,,,,,,,,,,,
,,,,,,,,,,,,,,,,,,,,,,,,,,,,
OKTOBER 2026,,,,,,,,NOVEMBER 2026,,,,,,,,DESEMBER 2026,,,,,,,,,,,,
AHAD,,4,11,18,25,,,AHAD,,1,8,15,22,29,,AHAD,,6,13,20,27,,,,,,,22000
SENIN,,5,12,19,26,,,SENIN,,2,9,16,23,30,,SENIN,,7,14,21,28,,,,,,,
SELASA,,6,13,20,27,,,SELASA,,3,10,17,24,,,SELASA,1,8,15,22,29,,,,,,,
RABU,,7,14,21,28,,,RABU,,4,11,18,25,,,RABU,2,9,16,23,30,,,,,,,78700
KAMIS,1,8,15,22,29,,,KAMIS,,5,12,19,26,,,KAMIS,3,10,17,24,31,,,,,,,
JUMÁT,2,9,16,23,30,,,JUMÁT,,6,13,20,27,,,JUMÁT,4,11,18,25,,,,,,,,
SABTU,3,10,17,24,31,,,SABTU,,7,14,21,28,,,SABTU,5,12,19,26,,,,,,,,
26-29 Oktober 2026: TKA & AN kelas XII,,,,,,,,9-13 November 2026 : UKK Mandiri ,,,,,,,,1-4 Desember 2026 : USEK  & PSAS ,,,,,,,,,,,,
,,,,,,,,,,,,,,,,14 Desember 2026 : Penerjunan siswa PKL,,,,,,,,,,,,
,,,,,,,,,,,,,,,,,,,,,,,,,,,,
APRIL 2027,,,,,,,,MEI 2027,,,,,,,,JUNI 2027,,,,,,,,,,,,
AHAD,,4,11,18,25,,,AHAD,,2,9,16,23,30,,AHAD,,6,13,20,27,,,,,,,
23 April 2027 :  Penarikan Siswa PKL,,,,,,,,1 Mei 2027 : Hari Buruh Nasional,,,,,,,,1 Juni 2027 : Hari Lahir Pancasila,,,,,,,,,,,,
CSV;

        $tmpFile = tempnam(sys_get_temp_dir(), 'kaldik_pkl_').'.csv';
        file_put_contents($tmpFile, $csv);

        try {
            $service = app(KaldikImportService::class);
            $parsed = $service->parse($tmpFile);

            $pklRange = collect($parsed['events'])->firstWhere('title', 'Pelaksanaan PKL');
            $this->assertNotNull($pklRange);
            $this->assertSame('2026-12-14', $pklRange['start_date']);
            $this->assertSame('2027-04-23', $pklRange['end_date']);

            $result = $service->import($parsed, 'auto', true);
            $this->assertTrue($result['success']);

            // Rentang Pelaksanaan PKL (2026-12-14..2027-04-23) tersimpan di Ganjil DAN Genap
            $this->assertDatabaseHas('academic_events', [
                'academic_year_id' => $ganjil->id,
                'title' => 'Pelaksanaan PKL',
                'start_date' => '2026-12-14',
                'end_date' => '2027-04-23',
            ]);
            $this->assertDatabaseHas('academic_events', [
                'academic_year_id' => $genap->id,
                'title' => 'Pelaksanaan PKL',
                'start_date' => '2026-12-14',
                'end_date' => '2027-04-23',
            ]);
        } finally {
            @unlink($tmpFile);
        }
    }

    public function test_grade_xii_students_are_exempted_from_psts_and_psas_after_pkl_deployment(): void
    {
        $ganjil = AcademicYear::create([
            'name' => '2026/2027 - Ganjil',
            'start_date' => '2026-07-01',
            'end_date' => '2026-12-31',
            'is_active' => false,
        ]);

        $genap = AcademicYear::create([
            'name' => '2026/2027 - Genap',
            'start_date' => '2027-01-01',
            'end_date' => '2027-06-30',
            'is_active' => true,
        ]);

        $csv = <<<'CSV'
KALENDER PENDIDIKAN TAHUN AJARAN 2026/2027,,,,,,,,,,,,,,,,,,,,,,,,,,,,
SMKN 1 BANTUL,,,,,,,,,,,,,,,,,,,,,,,,,,,,
,,,,,,,,,,,,,,,,,,,,,,,,,,,,
OKTOBER 2026,,,,,,,,NOVEMBER 2026,,,,,,,,DESEMBER 2026,,,,,,,,,,,,
AHAD,,4,11,18,25,,,AHAD,,1,8,15,22,29,,AHAD,,6,13,20,27,,,,,,,
1-4 Desember 2026 : USEK & PSAS,,,,,,,,,,,,,,,,1-4 Desember 2026 : USEK & PSAS,,,,,,,,,,,,
,,,,,,,,,,,,,,,,14 Desember 2026 : Penerjunan siswa PKL,,,,,,,,,,,,
JANUARI 2027,,,,,,,,FEBRUARI 2027,,,,,,,,MARET 2027,,,,,,,,,,,,
AHAD,,3,10,17,24,31,,AHAD,,7,14,21,28,,,AHAD,,7,14,21,28,,,,,,,
,,,,,,,,,,,,,,,,23-29 Maret 2027 : PSTS Ganjil,,,,,,,,,,,,
APRIL 2027,,,,,,,,MEI 2027,,,,,,,,JUNI 2027,,,,,,,,,,,,
AHAD,,4,11,18,25,,,AHAD,,2,9,16,23,30,,AHAD,,6,13,20,27,,,,,,,
23 April 2027 :  Penarikan Siswa PKL,,,,,,,,24-28 Mei 2027 : PSAS Genap,,,,,,,,2-3 Juni 2027 : PSAS Genap,,,,,,,,,,,,
CSV;

        $tmpFile = tempnam(sys_get_temp_dir(), 'kaldik_exam_xii_').'.csv';
        file_put_contents($tmpFile, $csv);

        try {
            $service = app(KaldikImportService::class);
            $parsed = $service->parse($tmpFile);
            $events = collect($parsed['events']);

            // PSTS Maret & PSAS Mei/Juni setelah Penerjunan PKL otomatis hanya untuk kelas X & XI
            $pstsMaret = $events->firstWhere('title', 'PSTS Ganjil');
            $this->assertNotNull($pstsMaret);
            $this->assertSame(['X', 'XI'], $pstsMaret['target_grades']);

            $psasMei = $events->first(fn ($e) => $e['title'] === 'PSAS Genap' && $e['start_date'] === '2027-05-24');
            $this->assertNotNull($psasMei);
            $this->assertSame(['X', 'XI'], $psasMei['target_grades']);

            // Import ke DB lalu uji API kalender siswa kelas XII vs kelas XI
            $service->import($parsed, 'auto', true);

            [$studentXII] = $this->createStudentWithGrade('XII', 'siswa_xii_cal');
            [$studentXI] = $this->createStudentWithGrade('XI', 'siswa_xi_cal');

            Sanctum::actingAs($studentXII);
            $resXII = $this->getJson('/api/references/calendar-events?month=3&year=2027');
            $resXII->assertOk();
            $titlesXII = collect($resXII->json('data'))->pluck('title')->all();
            $this->assertNotContains('PSTS Ganjil', $titlesXII);
            $this->assertContains('Pelaksanaan PKL', $titlesXII);

            Sanctum::actingAs($studentXI);
            $resXI = $this->getJson('/api/references/calendar-events?month=3&year=2027');
            $resXI->assertOk();
            $titlesXI = collect($resXI->json('data'))->pluck('title')->all();
            $this->assertContains('PSTS Ganjil', $titlesXI);
        } finally {
            @unlink($tmpFile);
        }
    }
}
