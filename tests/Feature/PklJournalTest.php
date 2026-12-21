<?php

namespace Tests\Feature;

use App\Enums\AcademicEventCategory;
use App\Filament\Resources\PklJournals\Pages\CreatePklJournal;
use App\Filament\Resources\PklJournals\PklJournalResource;
use App\Filament\Widgets\StudentAttendanceWidget;
use App\Filament\Widgets\UnfilledPklJournalAlertWidget;
use App\Models\AcademicEvent;
use App\Models\AcademicYear;
use App\Models\ClassLevel;
use App\Models\Classroom;
use App\Models\Major;
use App\Models\PklJournal;
use App\Models\Role;
use App\Models\Rombel;
use App\Models\Room;
use App\Models\Schedule;
use App\Models\Subject;
use App\Models\SystemConfiguration;
use App\Models\User;
use App\Services\PklService;
use Carbon\Carbon;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role as SpatieRole;
use Tests\TestCase;

class PklJournalTest extends TestCase
{
    use LazilyRefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-12-14 15:30:00', 'Asia/Jakarta'));
    }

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

    protected function createPklEvent(AcademicYear $academicYear): AcademicEvent
    {
        return AcademicEvent::create([
            'academic_year_id' => $academicYear->id,
            'title' => 'PKL Kelas XII Gelombang 1',
            'category' => AcademicEventCategory::PKL,
            'target_grades' => ['XII'],
            'is_holiday' => false,
            'disable_kbm' => true,
            'requires_attendance' => true,
            'start_date' => '2026-12-14',
            'end_date' => '2027-04-14',
            'is_all_day' => true,
        ]);
    }

    public function test_pkl_feature_visibility_follows_academic_calendar_date_and_grade(): void
    {
        $academicYear = AcademicYear::create([
            'name' => '2026/2027',
            'start_date' => '2026-07-01',
            'end_date' => '2027-06-30',
            'is_active' => true,
        ]);
        SystemConfiguration::create(['active_cycle' => 'Putaran 1', 'is_schedule_locked' => false]);
        $this->createPklEvent($academicYear);

        [$studentXII] = $this->createStudentWithGrade('XII', 'siswa12');
        [$studentX] = $this->createStudentWithGrade('X', 'siswa10');

        // Pada 14 Des 2026 (masuk periode PKL): XII aktif, X tidak aktif
        $this->actingAs($studentXII);
        $this->assertTrue(PklJournalResource::shouldRegisterNavigation());
        $this->assertTrue(UnfilledPklJournalAlertWidget::canView());

        $this->actingAs($studentX);
        $this->assertFalse(PklJournalResource::shouldRegisterNavigation());
        $this->assertFalse(UnfilledPklJournalAlertWidget::canView());

        // Sebelum periode PKL (10 Des 2026): XII tidak aktif
        Carbon::setTestNow(Carbon::parse('2026-12-10 10:00:00', 'Asia/Jakarta'));
        $this->actingAs($studentXII);
        $this->assertFalse(PklJournalResource::shouldRegisterNavigation());
    }

    public function test_one_day_deadline_and_optional_weekend_rules(): void
    {
        $academicYear = AcademicYear::create([
            'name' => '2026/2027',
            'start_date' => '2026-07-01',
            'end_date' => '2027-06-30',
            'is_active' => true,
        ]);
        $this->createPklEvent($academicYear);
        [$studentXII] = $this->createStudentWithGrade('XII', 'siswa12_deadline');

        $pklService = app(PklService::class);

        // Hari H (14 Des 2026): boleh isi untuk 14 Des
        $resToday = $pklService->canFillForDate($studentXII, Carbon::parse('2026-12-14'), Carbon::parse('2026-12-14 15:00:00', 'Asia/Jakarta'));
        $this->assertTrue($resToday['allowed']);

        // Hari H+1 (15 Des 2026 pukul 22:00): masih boleh isi untuk 14 Des
        $resHPlus1 = $pklService->canFillForDate($studentXII, Carbon::parse('2026-12-14'), Carbon::parse('2026-12-15 22:00:00', 'Asia/Jakarta'));
        $this->assertTrue($resHPlus1['allowed']);

        // Hari H+2 (16 Des 2026 pukul 00:01): ditolak karena lewat batas 1 hari
        $resExpired = $pklService->canFillForDate($studentXII, Carbon::parse('2026-12-14'), Carbon::parse('2026-12-16 00:01:00', 'Asia/Jakarta'));
        $this->assertFalse($resExpired['allowed']);

        // Akhir pekan (Sabtu 19 Des 2026): opsional (boleh isi, tapi tidak masuk pending_dates wajib)
        $saturday = Carbon::parse('2026-12-19 10:00:00', 'Asia/Jakarta');
        // Isi Jumat 18 Des dulu supaya yesterday tidak pending
        PklJournal::create([
            'student_id' => $studentXII->id,
            'date' => '2026-12-18',
            'status' => 'Hadir',
            'workplace_name' => 'PT Maju',
            'activity_description' => 'Testing aplikasi',
        ]);
        $windowSaturday = $pklService->resolvePklJournalWindow($studentXII, $saturday);
        $this->assertTrue($windowSaturday['is_weekend_optional']);
        $this->assertEmpty($windowSaturday['pending_dates']);
        $this->assertTrue($pklService->canFillForDate($studentXII, Carbon::parse('2026-12-19'), $saturday)['allowed']);
    }

    public function test_student_pkl_api_and_reminder_command(): void
    {
        $academicYear = AcademicYear::create([
            'name' => '2026/2027',
            'start_date' => '2026-07-01',
            'end_date' => '2027-06-30',
            'is_active' => true,
        ]);
        SystemConfiguration::create(['active_cycle' => 'Putaran 1', 'is_schedule_locked' => false]);
        $this->createPklEvent($academicYear);

        [$studentXII] = $this->createStudentWithGrade('XII', 'siswa12_api');
        [$studentXIIFilled] = $this->createStudentWithGrade('XII', 'siswa12_filled');
        [$studentX] = $this->createStudentWithGrade('X', 'siswa10_api');

        PklJournal::create([
            'student_id' => $studentXIIFilled->id,
            'date' => '2026-12-14',
            'status' => 'Hadir',
            'workplace_name' => 'PT Nusantara',
            'activity_description' => 'Membuat API',
        ]);

        // Jalankan reminder command
        $this->artisan('pkl:send-reminders', ['--slot' => 'afternoon'])
            ->assertExitCode(0);

        $this->assertSame(1, DB::table('notifications')->where('notifiable_id', $studentXII->id)->count());
        $this->assertSame(0, DB::table('notifications')->where('notifiable_id', $studentXIIFilled->id)->count());
        $this->assertSame(0, DB::table('notifications')->where('notifiable_id', $studentX->id)->count());

        // Deduplikasi slot yang sama di hari yang sama
        $this->artisan('pkl:send-reminders', ['--slot' => 'afternoon'])
            ->assertExitCode(0);
        $this->assertSame(1, DB::table('notifications')->where('notifiable_id', $studentXII->id)->count());

        // Dashboard API Siswa XII mengembalikan pkl_status aktif
        $this->actingAs($studentXII, 'sanctum');
        $dashResponse = $this->getJson('/api/student/dashboard');
        $dashResponse->assertStatus(200)
            ->assertJsonPath('data.pkl_status.is_active', true)
            ->assertJsonPath('data.pkl_status.has_filled_today', false);

        // Submit Jurnal PKL via API
        $storeResponse = $this->postJson('/api/student/pkl-journals', [
            'date' => '2026-12-14',
            'status' => 'Hadir',
            'workplace_name' => 'PT Teknologi Nusantara',
            'activity_description' => 'Membangun modul backend Laravel',
        ]);
        $storeResponse->assertStatus(201)
            ->assertJsonPath('data.workplace_name', 'PT Teknologi Nusantara');

        // Siswa X ditolak akses ke endpoint PKL
        $this->actingAs($studentX, 'sanctum');
        $this->getJson('/api/student/pkl-journals')->assertStatus(403);

        // Widget alert tidak tampil lagi setelah siswa XII mengisi jurnal hari ini
        $this->actingAs($studentXII);
        Livewire::test(UnfilledPklJournalAlertWidget::class)
            ->assertDontSee('Pengingat Pengisian Jurnal PKL');
    }

    public function test_today_schedule_is_automatically_disabled_for_grade_12_during_pkl(): void
    {
        $academicYear = AcademicYear::create([
            'name' => '2026/2027',
            'start_date' => '2026-07-01',
            'end_date' => '2027-06-30',
            'is_active' => true,
        ]);
        SystemConfiguration::create(['active_cycle' => 'Putaran 1', 'is_schedule_locked' => false]);
        $this->createPklEvent($academicYear);

        $guruRole = Role::firstOrCreate(['name' => 'Guru']);
        $teacher = User::factory()->create(['role_id' => $guruRole->id, 'status' => 'Aktif']);
        $room = Room::factory()->create();

        [$studentXII, $classXII] = $this->createStudentWithGrade('XII', 'siswa12_sched');
        [$studentX, $classX] = $this->createStudentWithGrade('X', 'siswa10_sched');

        $subjectXII = Subject::create(['name' => 'Pemrograman Perangkat Bergerak']);
        $subjectX = Subject::create(['name' => 'Informatika Dasar']);

        // Senin 14 Des 2026: kedua kelas punya jadwal di database
        Schedule::create([
            'academic_year_id' => $academicYear->id,
            'teacher_id' => $teacher->id,
            'classroom_id' => $classXII->id,
            'room_id' => $room->id,
            'subject_id' => $subjectXII->id,
            'day_of_week' => 'Senin',
            'start_time' => '08:00:00',
            'end_time' => '10:00:00',
            'cycle_type' => 'Putaran 1',
        ]);

        Schedule::create([
            'academic_year_id' => $academicYear->id,
            'teacher_id' => $teacher->id,
            'classroom_id' => $classX->id,
            'room_id' => $room->id,
            'subject_id' => $subjectX->id,
            'day_of_week' => 'Senin',
            'start_time' => '10:00:00',
            'end_time' => '12:00:00',
            'cycle_type' => 'Putaran 1',
        ]);

        // Web Dashboard Siswa XII: jadwal pelajaran hari ini dinonaktifkan
        $this->actingAs($studentXII);
        Livewire::test(StudentAttendanceWidget::class)
            ->assertSee('Jadwal Pelajaran Hari Ini Dinonaktifkan (Sedang PKL)')
            ->assertDontSee($subjectXII->name);

        // API Siswa XII: today_schedules kosong & is_kbm_disabled = true
        $this->actingAs($studentXII, 'sanctum');
        $this->getJson('/api/student/dashboard')
            ->assertStatus(200)
            ->assertJsonPath('data.is_kbm_disabled', true)
            ->assertJsonCount(0, 'data.today_schedules');

        $this->getJson('/api/student/schedules/today')
            ->assertStatus(200)
            ->assertJsonCount(0, 'data');

        // API Siswa X: jadwal hari ini tetap tampil normal
        $this->actingAs($studentX, 'sanctum');
        $this->getJson('/api/student/dashboard')
            ->assertStatus(200)
            ->assertJsonPath('data.is_kbm_disabled', false)
            ->assertJsonCount(1, 'data.today_schedules');

        $this->getJson('/api/student/schedules/today')
            ->assertStatus(200)
            ->assertJsonCount(1, 'data');
    }

    public function test_no_pkl_journal_notifications_or_alerts_on_saturday_and_sunday(): void
    {
        $academicYear = AcademicYear::create([
            'name' => '2026/2027',
            'start_date' => '2026-07-01',
            'end_date' => '2027-06-30',
            'is_active' => true,
        ]);
        SystemConfiguration::create(['active_cycle' => 'Putaran 1', 'is_schedule_locked' => false]);
        $this->createPklEvent($academicYear);

        [$studentXII] = $this->createStudentWithGrade('XII', 'siswa12_weekend');
        $pklService = app(PklService::class);

        // Sengaja TIDAK mengisi jurnal hari Jumat (2026-12-18) untuk memastikan Sabtu & Minggu tetap bebas notifikasi
        foreach ([
            '2026-12-19 15:30:00', // Sabtu
            '2026-12-20 15:30:00', // Minggu
        ] as $weekendTimestamp) {
            Carbon::setTestNow(Carbon::parse($weekendTimestamp, 'Asia/Jakarta'));

            $window = $pklService->resolvePklJournalWindow($studentXII);
            $this->assertTrue($window['is_weekend_optional']);
            $this->assertEmpty($window['pending_dates']);
            $this->assertNull($window['deadline_label']);

            $this->actingAs($studentXII);
            $this->assertFalse(UnfilledPklJournalAlertWidget::canView());
            Livewire::test(UnfilledPklJournalAlertWidget::class)
                ->assertDontSee('Pengingat Pengisian Jurnal PKL');

            $this->artisan('pkl:send-reminders', ['--slot' => 'afternoon'])
                ->assertExitCode(0);
            $this->artisan('pkl:send-reminders', ['--slot' => 'evening'])
                ->assertExitCode(0);
            $this->assertSame(0, DB::table('notifications')->where('notifiable_id', $studentXII->id)->count());

            $this->actingAs($studentXII, 'sanctum');
            $this->getJson('/api/student/dashboard')
                ->assertStatus(200)
                ->assertJsonPath('data.pkl_status.is_weekend_optional', true)
                ->assertJsonCount(0, 'data.pkl_status.pending_dates');
        }
    }

    public function test_student_can_submit_libur_pkl_journal_via_api_and_filament_with_disabled_fields(): void
    {
        $academicYear = AcademicYear::create([
            'name' => '2026/2027',
            'start_date' => '2026-07-01',
            'end_date' => '2027-06-30',
            'is_active' => true,
        ]);
        SystemConfiguration::create(['active_cycle' => 'Putaran 1', 'is_schedule_locked' => false]);
        $this->createPklEvent($academicYear);

        [$studentApi] = $this->createStudentWithGrade('XII', 'siswa12_libur_api');
        [$studentWeb] = $this->createStudentWithGrade('XII', 'siswa12_libur_web');

        // 1. Submit Libur via API tanpa mode kerja, uraian kegiatan, catatan, maupun foto (contoh: Libur Natal)
        Carbon::setTestNow(Carbon::parse('2026-12-25 10:00:00', 'Asia/Jakarta'));
        $this->actingAs($studentApi, 'sanctum');

        $storeRes = $this->postJson('/api/student/pkl-journals', [
            'date' => '2026-12-25',
            'status' => 'Libur',
            'workplace_name' => 'PT Teknologi Nusantara',
        ]);

        $storeRes->assertStatus(201)
            ->assertJsonPath('data.status', 'Libur')
            ->assertJsonPath('data.work_mode', null)
            ->assertJsonPath('data.activity_description', null)
            ->assertJsonPath('data.notes', null)
            ->assertJsonPath('data.activity_photo', null);

        $savedApiJournal = PklJournal::where('student_id', $studentApi->id)->whereDate('date', '2026-12-25')->firstOrFail();
        $this->assertSame('Libur', $savedApiJournal->status);
        $this->assertNull($savedApiJournal->work_mode);
        $this->assertNull($savedApiJournal->activity_description);
        $this->assertNull($savedApiJournal->notes);

        // 2. Ubah jurnal Hadir menjadi Libur via API -> mode kerja, uraian, catatan, foto dikosongkan otomatis
        $hadirJournal = PklJournal::create([
            'student_id' => $studentApi->id,
            'date' => '2026-12-24',
            'status' => 'Hadir',
            'work_mode' => 'WFO',
            'workplace_name' => 'PT Teknologi Nusantara',
            'activity_description' => 'Integrasi modul pembayaran',
            'notes' => 'Berjalan lancar',
        ]);

        $this->putJson("/api/student/pkl-journals/{$hadirJournal->id}", [
            'status' => 'Libur',
            'work_mode' => 'WFH',
            'activity_description' => 'Harusnya diabaikan',
            'notes' => 'Harusnya diabaikan',
        ])
            ->assertStatus(200)
            ->assertJsonPath('data.status', 'Libur')
            ->assertJsonPath('data.work_mode', null)
            ->assertJsonPath('data.activity_description', null)
            ->assertJsonPath('data.notes', null);
    }

    public function test_student_can_submit_libur_pkl_journal_via_filament_form_with_disabled_fields(): void
    {
        $academicYear = AcademicYear::create([
            'name' => '2026/2027',
            'start_date' => '2026-07-01',
            'end_date' => '2027-06-30',
            'is_active' => true,
        ]);
        SystemConfiguration::create(['active_cycle' => 'Putaran 1', 'is_schedule_locked' => false]);
        $this->createPklEvent($academicYear);

        [$studentWeb] = $this->createStudentWithGrade('XII', 'siswa12_libur_web');
        $createPerm = Permission::firstOrCreate(['name' => 'Create:PklJournal', 'guard_name' => 'web']);
        $viewAnyPerm = Permission::firstOrCreate(['name' => 'ViewAny:PklJournal', 'guard_name' => 'web']);
        $studentWeb->givePermissionTo([$createPerm, $viewAnyPerm]);
        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();

        Carbon::setTestNow(Carbon::parse('2026-12-25 10:00:00', 'Asia/Jakarta'));
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs($studentWeb);

        Livewire::test(CreatePklJournal::class)
            ->assertOk()
            ->fillForm([
                'date' => '2026-12-25',
                'status' => 'Libur',
                'workplace_name' => 'PT Teknologi Nusantara',
            ])
            ->assertFormFieldIsHidden('work_mode')
            ->assertFormFieldIsHidden('activity_description')
            ->assertFormFieldIsHidden('notes')
            ->assertFormFieldIsHidden('activity_photos')
            ->call('create')
            ->assertHasNoFormErrors();

        $savedWebJournal = PklJournal::where('student_id', $studentWeb->id)->whereDate('date', '2026-12-25')->firstOrFail();
        $this->assertSame('Libur', $savedWebJournal->status);
        $this->assertNull($savedWebJournal->work_mode);
        $this->assertNull($savedWebJournal->activity_description);
        $this->assertNull($savedWebJournal->notes);
        $this->assertNull($savedWebJournal->activity_photo);

        // Pastikan tanggal berstatus Libur tidak dihitung sebagai Alpa pada rekap PKL
        Carbon::setTestNow(Carbon::parse('2026-12-28 10:00:00', 'Asia/Jakarta'));
        $summary = app(PklService::class)->resolveAttendanceSummaryForPlacement(
            null,
            Carbon::parse('2026-12-25'),
            Carbon::parse('2026-12-26'),
            $studentWeb,
            true
        );
        $this->assertSame(1, $summary['libur']);
        $this->assertSame(0, $summary['alpa']);
    }
}
