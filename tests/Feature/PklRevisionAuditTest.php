<?php

namespace Tests\Feature;

use App\Enums\AcademicEventCategory;
use App\Filament\Pages\PklMonitoring;
use App\Filament\Resources\PklAssessments\Pages\CreatePklAssessment;
use App\Filament\Resources\PklJournals\Pages\ListPklJournals;
use App\Filament\Resources\PklJournals\Pages\ViewPklJournal;
use App\Filament\Resources\PklJournals\PklJournalResource;
use App\Filament\Resources\PklMonitoringReports\Pages\CreatePklMonitoringReport;
use App\Filament\Resources\PklMonitoringReports\PklMonitoringReportResource;
use App\Filament\Widgets\UnfilledTeacherMonitoringAlertWidget;
use App\Models\AcademicEvent;
use App\Models\AcademicYear;
use App\Models\ClassLevel;
use App\Models\Classroom;
use App\Models\Dudi;
use App\Models\LeaveRequest;
use App\Models\Major;
use App\Models\PklAssessment;
use App\Models\PklJournal;
use App\Models\PklMonitoringReport;
use App\Models\PklPlacement;
use App\Models\Role;
use App\Models\Rombel;
use App\Models\User;
use App\Services\DudiAccountService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

class PklRevisionAuditTest extends TestCase
{
    use LazilyRefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2027-01-02 09:00:00', 'Asia/Jakarta'));

        foreach (['Super Admin', 'Waka Kurikulum', 'Guru', 'Wali Kelas', 'Guru BK', 'Siswa', 'Pembimbing Industri'] as $role) {
            Role::firstOrCreate(['name' => $role, 'guard_name' => 'web']);
        }
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    protected function createUser(string $roleName, string $username, ?int $classroomId = null): User
    {
        $role = Role::where('name', $roleName)->firstOrFail();
        $user = User::factory()->create([
            'role_id' => $role->id,
            'classroom_id' => $classroomId,
            'username' => $username,
            'status' => 'Aktif',
        ]);
        $user->assignRole($roleName);

        return $user;
    }

    protected function createGradeXIIClassroom(): Classroom
    {
        $level = ClassLevel::firstOrCreate(['name' => 'XII'], ['level' => 12]);
        $major = Major::firstOrCreate(['code' => 'RPL'], ['name' => 'Rekayasa Perangkat Lunak']);
        $rombel = Rombel::firstOrCreate(['number' => 1], ['name' => '1']);

        return Classroom::create([
            'name' => 'XII RPL 1',
            'class_level_id' => $level->id,
            'major_id' => $major->id,
            'rombel_id' => $rombel->id,
        ]);
    }

    public function test_navigation_labels_renamed_and_two_journal_menus_exist(): void
    {
        $this->assertSame('Dashboard PKL', PklMonitoring::getNavigationLabel());
        $this->assertSame('Manajemen PKL', PklMonitoring::getNavigationGroup());

        $this->assertSame('Jurnal Siswa PKL', PklJournalResource::getNavigationLabel());
        $this->assertSame('Manajemen PKL', PklJournalResource::getNavigationGroup());

        $this->assertSame('Jurnal Guru PKL', PklMonitoringReportResource::getNavigationLabel());
        $this->assertSame('Manajemen PKL', PklMonitoringReportResource::getNavigationGroup());
    }

    public function test_only_industry_mentor_can_approve_student_pkl_journal_including_leave_entries(): void
    {
        $classroom = $this->createGradeXIIClassroom();
        $student = $this->createUser('Siswa', 'siswa_dudi_only', $classroom->id);
        $guru = $this->createUser('Guru', 'guru_pembimbing_no_approve');
        $waka = $this->createUser('Waka Kurikulum', 'waka_no_approve');
        $dudi = Dudi::create(['name' => 'PT Khusus DUDI']);
        $mentor = app(DudiAccountService::class)->ensureIndustryMentorAccount($dudi)['user'];

        $placement = PklPlacement::create([
            'student_id' => $student->id,
            'dudi_id' => $dudi->id,
            'supervisor_teacher_id' => $guru->id,
            'status' => 'Aktif',
        ]);

        $journal = PklJournal::create([
            'student_id' => $student->id,
            'classroom_id' => $classroom->id,
            'dudi_id' => $dudi->id,
            'pkl_placement_id' => $placement->id,
            'date' => '2027-01-02',
            'status' => 'Izin',
            'workplace_name' => $dudi->name,
            'activity_description' => 'Izin keperluan keluarga',
        ]);

        // Guru Pembimbing tidak bisa menyetujui jurnal siswa
        $this->actingAs($guru);
        Livewire::test(ViewPklJournal::class, ['record' => $journal->getRouteKey()])
            ->assertOk()
            ->assertActionHidden('approve_journal')
            ->assertActionHidden('reject_journal');

        // Waka Kurikulum tidak bisa menyetujui jurnal siswa
        $this->actingAs($waka);
        Livewire::test(ViewPklJournal::class, ['record' => $journal->getRouteKey()])
            ->assertOk()
            ->assertActionHidden('approve_journal');

        // Pembimbing Industri (DUDI) bisa menyetujui baik dari tabel maupun detail
        $this->actingAs($mentor);
        $this->assertFalse(\App\Filament\Resources\LeaveRequests\LeaveRequestResource::shouldRegisterNavigation());
        $this->assertFalse($mentor->can('viewAny', LeaveRequest::class));

        Livewire::test(ListPklJournals::class)
            ->assertOk()
            ->assertTableActionVisible('approve_journal', $journal)
            ->callTableAction('approve_journal', $journal);

        $this->assertSame('approved', $journal->fresh()->validation_status);
        $this->assertSame($mentor->id, $journal->fresh()->validated_by);
    }

    public function test_teacher_monitoring_journal_crud_print_sheet_and_monthly_reminder(): void
    {
        $year = AcademicYear::create([
            'name' => '2026/2027 - Genap',
            'start_date' => '2026-12-01',
            'end_date' => '2027-06-30',
            'is_active' => true,
        ]);

        $classroom = $this->createGradeXIIClassroom();
        $student = $this->createUser('Siswa', 'siswa_mon_guru', $classroom->id);
        $guru = $this->createUser('Guru', 'guru_mon_pkl');
        $guru->update(['full_name' => 'Widodo, S.Pd']);

        $otherGuru = $this->createUser('Guru', 'guru_mon_other');
        $dudi = Dudi::create(['name' => 'PT Nusantara Kode', 'address' => 'Bantul, DIY']);

        PklPlacement::create([
            'student_id' => $student->id,
            'dudi_id' => $dudi->id,
            'supervisor_teacher_id' => $guru->id,
            'academic_year_id' => $year->id,
            'start_date' => '2026-12-14',
            'end_date' => '2027-04-23',
            'status' => 'Aktif',
        ]);

        // Pada hari Sabtu (2 Jan 2027) & Minggu (3 Jan 2027): tidak ada notifikasi/alert isi jurnal
        $this->actingAs($guru);
        Carbon::setTestNow(Carbon::parse('2027-01-02 09:00:00', 'Asia/Jakarta'));
        $this->assertFalse(UnfilledTeacherMonitoringAlertWidget::canView());
        Artisan::call('pkl:send-teacher-monitoring-reminders');
        $this->assertSame(0, DB::table('notifications')->where('notifiable_id', $guru->id)->count());

        Carbon::setTestNow(Carbon::parse('2027-01-03 09:00:00', 'Asia/Jakarta'));
        $this->assertFalse(UnfilledTeacherMonitoringAlertWidget::canView());
        Artisan::call('pkl:send-teacher-monitoring-reminders');
        $this->assertSame(0, DB::table('notifications')->where('notifiable_id', $guru->id)->count());

        // Awal bulan di hari kerja (Jumat, 1 Jan 2027) sebelum guru mengisi laporan monitoring: widget alert tampil & command mengirim 1 notifikasi
        Carbon::setTestNow(Carbon::parse('2027-01-01 09:00:00', 'Asia/Jakarta'));
        $this->assertTrue(UnfilledTeacherMonitoringAlertWidget::canView());

        Artisan::call('pkl:send-teacher-monitoring-reminders');
        $this->assertSame(1, DB::table('notifications')->where('notifiable_id', $guru->id)->count());

        // Jalankan ulang di bulan sama: tidak duplikat
        Artisan::call('pkl:send-teacher-monitoring-reminders');
        $this->assertSame(1, DB::table('notifications')->where('notifiable_id', $guru->id)->count());

        // Guru Pembimbing mengisi Jurnal Guru PKL dengan pilihan tahap (Penyerahan / Monitoring 1-3 / Penarikan PKL)
        Livewire::test(CreatePklMonitoringReport::class)
            ->fillForm([
                'dudi_id' => $dudi->id,
                'stage' => 'Monitoring 1',
                'date' => '2027-01-01',
                'notes' => 'Siswa aktif dan disiplin mengikuti jam kerja industri.',
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $report = PklMonitoringReport::where('teacher_id', $guru->id)->firstOrFail();
        $this->assertSame('Monitoring 1', $report->stage);
        $this->assertSame($dudi->id, $report->dudi_id);

        // Setelah diisi pada bulan berjalan, alert awal bulan hilang
        $this->assertFalse(UnfilledTeacherMonitoringAlertWidget::canView());

        // Cetak paper-based Lembar Monitoring Pembimbing Sekolah berhasil & sesuai format
        $this->get(route('pkl-monitoring-reports.print', ['dudi_id' => $dudi->id]))
            ->assertOk()
            ->assertSee('LEMBAR MONITORING PEMBIMBING SEKOLAH')
            ->assertSee('PT Nusantara Kode')
            ->assertSee('Widodo, S.Pd')
            ->assertSee('[Monitoring 1]')
            ->assertSee('Siswa aktif dan disiplin mengikuti jam kerja industri.');

        // Guru lain yang bukan pembimbing DUDI tersebut dilarang mencetak (403)
        $this->actingAs($otherGuru);
        $this->get(route('pkl-monitoring-reports.print', ['dudi_id' => $dudi->id]))
            ->assertForbidden();
    }

    public function test_approved_leave_requests_sync_into_raport_pkl_and_dashboard_without_double_counting(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-18 10:00:00', 'Asia/Jakarta'));

        $year = AcademicYear::create([
            'name' => '2026/2027 - Ganjil',
            'start_date' => '2026-07-01',
            'end_date' => '2026-12-31',
            'is_active' => true,
        ]);

        AcademicEvent::create([
            'academic_year_id' => $year->id,
            'title' => 'Pelaksanaan PKL Kelas XII',
            'category' => AcademicEventCategory::PKL,
            'target_grades' => ['XII'],
            'is_holiday' => false,
            'disable_kbm' => true,
            'requires_attendance' => false,
            'start_date' => '2026-12-14',
            'end_date' => '2026-12-18',
            'is_all_day' => true,
        ]);

        $classroom = $this->createGradeXIIClassroom();
        $student = $this->createUser('Siswa', 'siswa_sync_izin', $classroom->id);
        $dudi = Dudi::create(['name' => 'PT Sync Izin']);
        $mentor = app(DudiAccountService::class)->ensureIndustryMentorAccount($dudi)['user'];

        $placement = PklPlacement::create([
            'student_id' => $student->id,
            'dudi_id' => $dudi->id,
            'academic_year_id' => $year->id,
            'start_date' => '2026-12-14',
            'end_date' => '2026-12-18',
            'status' => 'Aktif',
        ]);

        // Senin 14 Des: Hadir (via Jurnal PKL)
        PklJournal::create([
            'student_id' => $student->id,
            'classroom_id' => $classroom->id,
            'dudi_id' => $dudi->id,
            'pkl_placement_id' => $placement->id,
            'date' => '2026-12-14',
            'status' => 'Hadir',
            'work_mode' => 'WFO',
            'workplace_name' => $dudi->name,
            'activity_description' => 'Orientasi DUDI',
        ]);

        // Selasa 15 Des: Sakit via LeaveRequest Approved (tanpa jurnal PKL)
        LeaveRequest::create([
            'student_id' => $student->id,
            'submitted_by' => $student->id,
            'start_date' => '2026-12-15',
            'end_date' => '2026-12-15',
            'reason_type' => 'Sakit',
            'description' => 'Demam tinggi',
            'status' => 'Approved',
        ]);

        // Rabu 16 Des: Izin via LeaveRequest Approved DAN siswa juga mengisi jurnal status Izin (harus terhitung 1 hari, bukan 2)
        LeaveRequest::create([
            'student_id' => $student->id,
            'submitted_by' => $student->id,
            'start_date' => '2026-12-16',
            'end_date' => '2026-12-16',
            'reason_type' => 'Izin',
            'description' => 'Keperluan keluarga',
            'status' => 'Approved',
        ]);
        $existingDec16 = PklJournal::where('student_id', $student->id)
            ->whereDate('date', '2026-12-16')
            ->first();
        if ($existingDec16) {
            $existingDec16->update([
                'status' => 'Izin',
                'workplace_name' => $dudi->name,
                'activity_description' => 'Izin acara keluarga',
            ]);
        } else {
            PklJournal::create([
                'student_id' => $student->id,
                'classroom_id' => $classroom->id,
                'dudi_id' => $dudi->id,
                'pkl_placement_id' => $placement->id,
                'date' => '2026-12-16',
                'status' => 'Izin',
                'workplace_name' => $dudi->name,
                'activity_description' => 'Izin acara keluarga',
            ]);
        }

        // Kamis 17 Des: tidak ada jurnal dan tidak ada izin (1 hari Tanpa Keterangan / Alpa)
        // Jumat 18 Des (hari ini): Izin via LeaveRequest Approved
        LeaveRequest::create([
            'student_id' => $student->id,
            'submitted_by' => $student->id,
            'start_date' => '2026-12-18',
            'end_date' => '2026-12-18',
            'reason_type' => 'Izin',
            'description' => 'Urusan administrasi',
            'status' => 'Approved',
        ]);

        // Izin Rejected tidak boleh masuk raport
        LeaveRequest::create([
            'student_id' => $student->id,
            'submitted_by' => $student->id,
            'start_date' => '2026-12-17',
            'end_date' => '2026-12-17',
            'reason_type' => 'Izin',
            'description' => 'Ditolak',
            'status' => 'Rejected',
        ]);

        $assessment = PklAssessment::create([
            'pkl_placement_id' => $placement->id,
            'graded_by' => $mentor->id,
            'instructor_name' => 'Pak Hendra',
            'discipline_score' => 85,
            'teamwork_score' => 85,
            'initiative_score' => 85,
            'responsibility_score' => 85,
            'technical_score' => 85,
        ]);

        $this->actingAs($mentor);
        $this->get(route('pkl-assessments.print', $assessment))
            ->assertOk()
            ->assertSee('1 hari') // Hadir (14 Des) & Sakit (15 Des) & Tanpa Keterangan (17 Des)
            ->assertSee('2 hari') // Izin (16 Des + 18 Des, tidak double count 16 Des)
            ->assertSee('4 hari'); // Total Tercatat (1 Hadir + 1 Sakit + 2 Izin)

        // Di Dashboard PKL pada 18 Des, status siswa terbaca Izin (bukan badge danger Belum Isi)
        Livewire::test(PklMonitoring::class)
            ->assertSee($student->full_name)
            ->assertSee('Izin')
            ->assertDontSeeHtml('scp-pct-danger');

        // Skenario event PKL tambahan di luar rentang utama (mis. 9 Des) + jurnal terhubung ke placement
        AcademicEvent::create([
            'academic_year_id' => $year->id,
            'title' => 'PKL',
            'category' => AcademicEventCategory::PKL,
            'target_grades' => ['XII'],
            'is_holiday' => false,
            'disable_kbm' => true,
            'requires_attendance' => false,
            'start_date' => '2026-12-09',
            'end_date' => '2026-12-09',
            'is_all_day' => true,
        ]);

        PklJournal::create([
            'student_id' => $student->id,
            'classroom_id' => $classroom->id,
            'dudi_id' => $dudi->id,
            'pkl_placement_id' => $placement->id,
            'date' => '2026-12-09',
            'status' => 'Sakit',
            'validation_status' => 'approved',
            'workplace_name' => $dudi->name,
            'activity_description' => 'Sakit pada event PKL tambahan',
        ]);

        $updatedSummary = app(\App\Services\PklService::class)->resolveAttendanceSummaryForPlacement($placement);
        $this->assertSame(1, $updatedSummary['hadir']);
        $this->assertSame(2, $updatedSummary['sakit']);
        $this->assertSame(2, $updatedSummary['izin']);
    }

    public function test_raport_competency_score_ranges_and_guide_display(): void
    {
        $this->assertSame('Sangat Kompeten', PklAssessment::resolvePredicate(100));
        $this->assertSame('Sangat Kompeten', PklAssessment::resolvePredicate(91));
        $this->assertSame('Kompeten', PklAssessment::resolvePredicate(90.8));
        $this->assertSame('Kompeten', PklAssessment::resolvePredicate(90));
        $this->assertSame('Kompeten', PklAssessment::resolvePredicate(75));
        $this->assertSame('Cukup Kompeten', PklAssessment::resolvePredicate(74));
        $this->assertSame('Cukup Kompeten', PklAssessment::resolvePredicate(61));
        $this->assertSame('Belum Kompeten', PklAssessment::resolvePredicate(60));
        $this->assertSame('Belum Kompeten', PklAssessment::resolvePredicate(0));

        $classroom = $this->createGradeXIIClassroom();
        $student = $this->createUser('Siswa', 'siswa_score_comp', $classroom->id);
        $dudi = Dudi::create(['name' => 'PT Kompetensi']);
        $mentor = app(DudiAccountService::class)->ensureIndustryMentorAccount($dudi)['user'];

        $placement = PklPlacement::create([
            'student_id' => $student->id,
            'dudi_id' => $dudi->id,
            'status' => 'Aktif',
        ]);

        // Form CreatePklAssessment menampilkan tabel Konversi Nilai tanpa background kuning di bawah Penilaian Tujuan Pembelajaran PKL
        // serta seluruh 5 Tujuan Pembelajaran memiliki skor default 100 (Sangat Kompeten)
        $this->actingAs($mentor);
        Livewire::test(CreatePklAssessment::class)
            ->assertOk()
            ->assertFormSet([
                'discipline_score' => 100,
                'teamwork_score' => 100,
                'initiative_score' => 100,
                'responsibility_score' => 100,
                'technical_score' => 100,
            ])
            ->assertSee('100.00')
            ->assertSee('Penilaian Tujuan Pembelajaran PKL')
            ->assertSee('Kesimpulan')
            ->assertSee('Kriteria')
            ->assertSee('Konversi Nilai')
            ->assertSee('Sangat Kompeten')
            ->assertSee('91 - 100')
            ->assertSee('Kompeten')
            ->assertSee('75 - 90')
            ->assertSee('Cukup Kompeten')
            ->assertSee('61 - 74')
            ->assertSee('Belum Kompeten')
            ->assertSee('<61')
            ->assertDontSeeHtml('#fef9c3');

        // Simpan nilai dengan skor < 61 -> tersimpan predikat "Belum Kompeten" & tampil di cetak raport tanpa background kuning
        $assessment = PklAssessment::create([
            'pkl_placement_id' => $placement->id,
            'graded_by' => $mentor->id,
            'instructor_name' => 'Bu Rina',
            'discipline_score' => 50,
            'teamwork_score' => 55,
            'initiative_score' => 58,
            'responsibility_score' => 52,
            'technical_score' => 55,
        ]);

        $this->assertSame('Belum Kompeten', $assessment->predicate);

        $this->get(route('pkl-assessments.print', $assessment))
            ->assertOk()
            ->assertSee('Belum Kompeten')
            ->assertSee('Peserta didik <strong>belum kompeten</strong> dalam menerapkan soft skills', false)
            ->assertSee('Konversi Nilai')
            ->assertSee('91 - 100')
            ->assertSee('<61')
            ->assertDontSee('#fef9c3', false);
    }
}
