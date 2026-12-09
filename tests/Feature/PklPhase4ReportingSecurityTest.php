<?php

namespace Tests\Feature;

use App\Enums\AcademicEventCategory;
use App\Filament\Resources\PklAssessments\Pages\CreatePklAssessment;
use App\Filament\Resources\PklAssessments\PklAssessmentResource;
use App\Filament\Resources\PklJournals\Pages\ListPklJournals;
use App\Filament\Widgets\DudiStatsWidget;
use App\Filament\Widgets\DudiStudentsWidget;
use App\Models\AcademicEvent;
use App\Models\AcademicYear;
use App\Services\PklService;
use Livewire\Livewire;
use App\Models\ClassLevel;
use App\Models\Classroom;
use App\Models\Dudi;
use App\Models\Major;
use App\Models\PklAssessment;
use App\Models\PklJournal;
use App\Models\PklPlacement;
use App\Models\Role;
use App\Models\Rombel;
use App\Models\User;
use App\Services\DudiAccountService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\TestCase;

class PklPhase4ReportingSecurityTest extends TestCase
{
    use LazilyRefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-12-15 10:00:00', 'Asia/Jakarta'));
        Role::firstOrCreate(['name' => 'Super Admin', 'guard_name' => 'web']);
        Role::firstOrCreate(['name' => 'Waka Kurikulum', 'guard_name' => 'web']);
        Role::firstOrCreate(['name' => 'Guru', 'guard_name' => 'web']);
        Role::firstOrCreate(['name' => 'Siswa', 'guard_name' => 'web']);
        Role::firstOrCreate(['name' => 'Pembimbing Industri', 'guard_name' => 'web']);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    protected function createUserWithRole(string $roleName, string $username, ?int $classroomId = null): User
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

    public function test_pkl_01_monthly_journal_print_and_excel_export_with_role_authorization(): void
    {
        $classroom = $this->createGradeXIIClassroom();
        $student = $this->createUserWithRole('Siswa', 'siswa_exp_1', $classroom->id);
        $guruAssigned = $this->createUserWithRole('Guru', 'guru_exp_1');
        $guruOther = $this->createUserWithRole('Guru', 'guru_exp_other');
        $dudi = Dudi::create(['name' => 'PT Ekspor Nusantara', 'contact_person' => 'Pak Hendra']);

        $placement = PklPlacement::create([
            'student_id' => $student->id,
            'dudi_id' => $dudi->id,
            'supervisor_teacher_id' => $guruAssigned->id,
            'status' => 'Aktif',
        ]);

        PklJournal::create([
            'student_id' => $student->id,
            'classroom_id' => $classroom->id,
            'dudi_id' => $dudi->id,
            'pkl_placement_id' => $placement->id,
            'date' => '2026-12-15',
            'status' => 'Hadir',
            'work_mode' => 'WFO',
            'workplace_name' => $dudi->name,
            'activity_description' => 'Integrasi modul API PKL',
        ]);

        // Siswa export jurnal bulanannya sendiri (Print & Excel)
        $this->actingAs($student);
        $printRes = $this->get(route('pkl-journals.export-monthly-print', ['month' => 12, 'year' => 2026]));
        $printRes->assertOk()
            ->assertSee($student->full_name)
            ->assertSee('PT Ekspor Nusantara')
            ->assertSee('Integrasi modul API PKL');

        $excelRes = $this->get(route('pkl-journals.export-monthly-excel', ['month' => 12, 'year' => 2026]));
        $excelRes->assertOk();
        $this->assertStringContainsString(
            'spreadsheetml.sheet',
            (string) $excelRes->headers->get('Content-Type')
        );

        // Guru pembimbing bisa export siswa bimbingannya
        $this->actingAs($guruAssigned);
        $this->get(route('pkl-journals.export-monthly-print', [
            'student_id' => $student->id,
            'month' => 12,
            'year' => 2026,
        ]))->assertOk();

        // Guru lain yang bukan pembimbing ditolak (403)
        $this->actingAs($guruOther);
        $this->get(route('pkl-journals.export-monthly-print', [
            'student_id' => $student->id,
            'month' => 12,
            'year' => 2026,
        ]))->assertForbidden();
    }

    public function test_pkl_10_industry_raport_assessment_auto_calculation_scoping_and_print(): void
    {
        $this->assertSame('Manajemen PKL', PklAssessmentResource::getNavigationGroup());

        $classroom = $this->createGradeXIIClassroom();
        $studentA = $this->createUserWithRole('Siswa', 'siswa_raport_a', $classroom->id);
        $studentB = $this->createUserWithRole('Siswa', 'siswa_raport_b', $classroom->id);

        $dudiA = Dudi::create(['name' => 'PT Raport A', 'contact_person' => 'Bu Sari']);
        $dudiB = Dudi::create(['name' => 'PT Raport B', 'contact_person' => 'Pak Joko']);

        $mentorA = app(DudiAccountService::class)->ensureIndustryMentorAccount($dudiA)['user'];

        $placementA = PklPlacement::create([
            'student_id' => $studentA->id,
            'dudi_id' => $dudiA->id,
            'status' => 'Aktif',
        ]);
        $placementB = PklPlacement::create([
            'student_id' => $studentB->id,
            'dudi_id' => $dudiB->id,
            'status' => 'Aktif',
        ]);

        $assessmentA = PklAssessment::create([
            'pkl_placement_id' => $placementA->id,
            'graded_by' => $mentorA->id,
            'discipline_score' => 92,
            'teamwork_score' => 90,
            'initiative_score' => 88,
            'responsibility_score' => 94,
            'technical_score' => 91,
            'industry_notes' => 'Sangat disiplin dan cepat beradaptasi.',
        ]);

        $assessmentB = PklAssessment::create([
            'pkl_placement_id' => $placementB->id,
            'discipline_score' => 80,
            'teamwork_score' => 80,
            'initiative_score' => 80,
            'responsibility_score' => 80,
            'technical_score' => 80,
        ]);

        // Nilai akhir & predikat dihitung otomatis (4 tingkat kompetensi)
        $this->assertEquals(91.0, (float) $assessmentA->final_score);
        $this->assertSame('Sangat Kompeten', $assessmentA->predicate);
        $this->assertEquals(80.0, (float) $assessmentB->final_score);
        $this->assertSame('Kompeten', $assessmentB->predicate);

        // Pembimbing Industri A bisa lihat, ubah, dan cetak Raport A, tetapi dilarang akses Raport B
        $this->actingAs($mentorA);
        $this->assertTrue($mentorA->can('view', $assessmentA));
        $this->assertTrue($mentorA->can('update', $assessmentA));
        $this->assertFalse($mentorA->can('view', $assessmentB));
        $this->assertFalse($mentorA->can('update', $assessmentB));

        $this->get(route('pkl-assessments.print', $assessmentA))
            ->assertOk()
            ->assertSee($studentA->full_name)
            ->assertSee('Sangat Kompeten')
            ->assertSee('Sangat disiplin dan cepat beradaptasi.');

        $this->get(route('pkl-assessments.print', $assessmentB))->assertForbidden();
    }

    public function test_digitalized_raport_pkl_autofills_biodata_and_saves_instructor_and_five_tp_descriptions(): void
    {
        $level = ClassLevel::firstOrCreate(['name' => 'XII'], ['level' => 12]);
        $major = Major::firstOrCreate(
            ['code' => 'RPL'],
            [
                'name' => 'Rekayasa Perangkat Lunak',
                'description' => 'Program Keahlian Pengembangan Perangkat Lunak dan Gim',
            ]
        );
        $major->update(['description' => 'Program Keahlian Pengembangan Perangkat Lunak dan Gim']);
        $rombel = Rombel::firstOrCreate(['number' => 1], ['name' => '1']);

        $classroom = Classroom::create([
            'name' => 'XII RPL 1',
            'class_level_id' => $level->id,
            'major_id' => $major->id,
            'rombel_id' => $rombel->id,
        ]);

        $student = $this->createUserWithRole('Siswa', 'siswa_digital_raport', $classroom->id);
        $student->update([
            'full_name' => 'Aulia Rahman',
            'identity_number' => '0081234567',
        ]);

        $supervisor = $this->createUserWithRole('Guru', 'guru_digital_raport');
        $supervisor->update(['full_name' => 'Widodo, S.Pd']);

        $dudi = Dudi::create([
            'name' => 'PT Digital Nusantara',
            'contact_person' => 'Pak Hendra',
        ]);

        $mentor = app(DudiAccountService::class)->ensureIndustryMentorAccount($dudi)['user'];

        $placement = PklPlacement::create([
            'student_id' => $student->id,
            'dudi_id' => $dudi->id,
            'supervisor_teacher_id' => $supervisor->id,
            'start_date' => '2026-12-14',
            'end_date' => '2027-04-23',
            'status' => 'Aktif',
        ]);

        $this->actingAs($mentor);

        Livewire::test(CreatePklAssessment::class)
            ->fillForm([
                'pkl_placement_id' => $placement->id,
                'instructor_name' => 'Budi Santoso, S.T.',
                'discipline_score' => 92,
                'tp1_description' => 'Mampu berkomunikasi efektif dan disiplin mengikuti jam kerja.',
                'teamwork_score' => 90,
                'tp2_description' => 'Mematuhi POS laboratorium dan standar K3LH dengan baik.',
                'initiative_score' => 88,
                'tp3_description' => 'Menerapkan Laravel dan Git yang dipelajari di sekolah secara tepat.',
                'responsibility_score' => 94,
                'tp4_description' => 'Cepat mempelajari deployment CI/CD dan pengujian otomatis.',
                'technical_score' => 91,
                'tp5_description' => 'Memahami alur proyek dari analisis kebutuhan hingga serah terima klien.',
                'industry_notes' => 'Peserta didik sangat proaktif dan siap memasuki dunia kerja.',
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $assessment = PklAssessment::where('pkl_placement_id', $placement->id)->firstOrFail();

        $this->assertSame('Budi Santoso, S.T.', $assessment->instructor_name);
        $this->assertSame(91.0, (float) $assessment->final_score);
        $this->assertSame('Sangat Kompeten', $assessment->predicate);

        $this->get(route('pkl-assessments.print', $assessment))
            ->assertOk()
            ->assertSee('Aulia Rahman')
            ->assertSee('0081234567')
            ->assertSee('XII RPL 1')
            ->assertSee('Pengembangan Perangkat Lunak dan Gim')
            ->assertSee('Rekayasa Perangkat Lunak')
            ->assertSee('PT Digital Nusantara')
            ->assertSee('Budi Santoso, S.T.')
            ->assertSee('Widodo, S.Pd')
            ->assertSee('Menerapkan soft skills yang dibutuhkan dalam dunia kerja (tempat PKL)')
            ->assertSee('Menerapkan norma, POS dan K3LH yang ada pada dunia kerja (tempat PKL)')
            ->assertSee('Memahami alur bisnis dunia kerja tempat PKL')
            ->assertSee('Mampu berkomunikasi efektif dan disiplin mengikuti jam kerja.')
            ->assertSee('Kolom Catatan dari Pembimbing Dunia Kerja')
            ->assertSee('Peserta didik sangat proaktif dan siap memasuki dunia kerja.');
    }

    public function test_pkl_16_sanctum_idle_timeout_and_web_idle_timeout_auto_logout(): void
    {
        $classroom = $this->createGradeXIIClassroom();
        $student = $this->createUserWithRole('Siswa', 'siswa_idle_test', $classroom->id);

        // 1. Sanctum token yang masih aktif berhasil akses /api/me
        $newToken = $student->createToken('android_test');
        $this->withToken($newToken->plainTextToken)
            ->getJson('/api/me')
            ->assertOk();

        // 2. Simulasikan token idle > 60 menit -> ditolak 401 & token dihapus
        $newToken->accessToken->forceFill([
            'last_used_at' => now()->subMinutes(65),
        ])->save();

        $this->withToken($newToken->plainTextToken)
            ->getJson('/api/me')
            ->assertUnauthorized()
            ->assertJsonPath('session_expired', true);

        $this->assertDatabaseMissing('personal_access_tokens', [
            'id' => $newToken->accessToken->id,
        ]);

        // 3. Web session idle > 60 menit -> otomatis logout & redirect ke login
        $waka = $this->createUserWithRole('Waka Kurikulum', 'waka_idle_test');
        $this->actingAs($waka, 'web')
            ->withSession(['last_activity_at' => now()->subMinutes(90)->timestamp])
            ->get('/app')
            ->assertRedirect();

        $this->assertGuest('web');
    }

    public function test_pkl_18_report_template_download_autofills_student_and_dudi_data(): void
    {
        $classroom = $this->createGradeXIIClassroom();
        $student = $this->createUserWithRole('Siswa', 'siswa_tpl_1', $classroom->id);
        $student->update(['full_name' => 'Rafi Pratama', 'identity_number' => '2024999']);
        $guru = $this->createUserWithRole('Guru', 'guru_tpl_1');
        $guru->update(['full_name' => 'Widodo, S.Pd']);
        $dudi = Dudi::create([
            'name' => 'PT Template Karya',
            'address' => 'Jl. Parangtritis KM 11, Bantul',
            'contact_person' => 'Pak Agus',
        ]);

        PklPlacement::create([
            'student_id' => $student->id,
            'dudi_id' => $dudi->id,
            'supervisor_teacher_id' => $guru->id,
            'status' => 'Aktif',
        ]);

        $this->actingAs($student);
        $res = $this->get(route('pkl.report-template.download'));

        $res->assertOk()
            ->assertSee('Rafi Pratama')
            ->assertSee('2024999')
            ->assertSee('PT Template Karya')
            ->assertSee('Widodo, S.Pd')
            ->assertSee('BAB I');
        $this->assertStringContainsString('application/msword', (string) $res->headers->get('Content-Type'));
    }

    public function test_export_monthly_journal_student_options_only_includes_pkl_students(): void
    {
        $classroomXii = $this->createGradeXIIClassroom();
        $levelX = ClassLevel::firstOrCreate(['name' => 'X'], ['level' => 10]);
        $major = Major::where('code', 'RPL')->firstOrFail();
        $rombel = Rombel::where('number', 1)->firstOrFail();
        $classroomX = Classroom::create([
            'name' => 'X RPL 1',
            'class_level_id' => $levelX->id,
            'major_id' => $major->id,
            'rombel_id' => $rombel->id,
        ]);

        $admin = $this->createUserWithRole('Super Admin', 'admin_export_opt');
        $studentActivePkl = $this->createUserWithRole('Siswa', 'siswa_pkl_aktif', $classroomXii->id);
        $studentActivePkl->update(['full_name' => 'Bima Pratama']);

        $studentCancelledPkl = $this->createUserWithRole('Siswa', 'siswa_pkl_batal', $classroomXii->id);
        $studentCancelledPkl->update(['full_name' => 'Citra Dibatalkan']);

        $studentNonPkl = $this->createUserWithRole('Siswa', 'siswa_kelas_x', $classroomX->id);
        $studentNonPkl->update(['full_name' => 'Aaliyah Non PKL']);

        $dudi = Dudi::create(['name' => 'PT Filter PKL']);

        PklPlacement::create([
            'student_id' => $studentActivePkl->id,
            'dudi_id' => $dudi->id,
            'status' => 'Aktif',
        ]);

        PklPlacement::create([
            'student_id' => $studentCancelledPkl->id,
            'dudi_id' => $dudi->id,
            'status' => 'Dibatalkan',
        ]);

        $options = ListPklJournals::getExportablePklStudentOptions($admin);

        $this->assertArrayHasKey($studentActivePkl->id, $options);
        $this->assertSame('Bima Pratama (XII RPL 1)', $options[$studentActivePkl->id]);
        $this->assertArrayNotHasKey($studentCancelledPkl->id, $options);
        $this->assertArrayNotHasKey($studentNonPkl->id, $options);
    }

    public function test_raport_pkl_dates_automatically_resolve_from_academic_calendar(): void
    {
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
            'end_date' => '2027-04-23',
            'is_all_day' => true,
        ]);

        $classroom = $this->createGradeXIIClassroom();
        $student = $this->createUserWithRole('Siswa', 'siswa_kal_pkl', $classroom->id);
        $dudi = Dudi::create(['name' => 'PT Kalender PKL']);
        $mentor = app(DudiAccountService::class)->ensureIndustryMentorAccount($dudi)['user'];

        $placement = PklPlacement::create([
            'student_id' => $student->id,
            'dudi_id' => $dudi->id,
            'academic_year_id' => $year->id,
            'start_date' => null,
            'end_date' => null,
            'status' => 'Aktif',
        ]);

        $period = app(PklService::class)->resolvePklPeriodForPlacement($placement);
        $this->assertSame('2026-12-14', $period['start_date']?->toDateString());
        $this->assertSame('2027-04-23', $period['end_date']?->toDateString());

        $assessment = PklAssessment::create([
            'pkl_placement_id' => $placement->id,
            'graded_by' => $mentor->id,
            'instructor_name' => 'Pak Suryo',
            'discipline_score' => 90,
            'teamwork_score' => 90,
            'initiative_score' => 90,
            'responsibility_score' => 90,
            'technical_score' => 90,
        ]);

        $this->actingAs($mentor);
        $this->get(route('pkl-assessments.print', $assessment))
            ->assertOk()
            ->assertSee('14 Desember 2026')
            ->assertSee('23 April 2027');
    }

    public function test_switching_student_placement_updates_instructor_name_automatically(): void
    {
        $classroom = $this->createGradeXIIClassroom();
        $studentA = $this->createUserWithRole('Siswa', 'siswa_inst_a', $classroom->id);
        $studentB = $this->createUserWithRole('Siswa', 'siswa_inst_b', $classroom->id);
        $studentC = $this->createUserWithRole('Siswa', 'siswa_inst_c', $classroom->id);

        $dudiA = Dudi::create(['name' => 'PT Instruktur A', 'contact_person' => 'Pak Andi']);
        $dudiB = Dudi::create(['name' => 'PT Instruktur B', 'contact_person' => 'Bu Dewi']);
        $dudiC = Dudi::create(['name' => 'PT Instruktur C', 'contact_person' => null]);

        $placementA = PklPlacement::create(['student_id' => $studentA->id, 'dudi_id' => $dudiA->id, 'status' => 'Aktif']);
        $placementB = PklPlacement::create(['student_id' => $studentB->id, 'dudi_id' => $dudiB->id, 'status' => 'Aktif']);
        $placementC = PklPlacement::create(['student_id' => $studentC->id, 'dudi_id' => $dudiC->id, 'status' => 'Aktif']);

        $admin = $this->createUserWithRole('Super Admin', 'admin_inst_switch');
        $this->actingAs($admin);

        // Pastikan Waka Kurikulum tidak bisa input nilai Raport PKL secara default, namun tetap dinamis via hak akses Shield
        $waka = $this->createUserWithRole('Waka Kurikulum', 'waka_cannot_create_raport');
        $this->assertFalse($waka->can('create', PklAssessment::class));
        $this->assertTrue($waka->can('viewAny', PklAssessment::class));

        $createPerm = \Spatie\Permission\Models\Permission::firstOrCreate(['name' => 'Create:PklAssessment', 'guard_name' => 'web']);
        $wakaRole = Role::where('name', 'Waka Kurikulum')->firstOrFail();
        $wakaRole->givePermissionTo($createPerm);
        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();

        $this->assertTrue($waka->fresh()->can('create', PklAssessment::class));

        $this->actingAs($admin);

        Livewire::test(CreatePklAssessment::class)
            ->fillForm(['pkl_placement_id' => $placementA->id])
            ->assertFormSet(['instructor_name' => 'Pak Andi'])
            ->fillForm(['pkl_placement_id' => $placementB->id])
            ->assertFormSet(['instructor_name' => 'Bu Dewi'])
            ->fillForm(['pkl_placement_id' => $placementC->id])
            ->assertFormSet(['instructor_name' => null]);
    }

    public function test_dudi_dashboard_widgets_are_scoped_to_industry_mentor_and_render_students(): void
    {
        $classroom = $this->createGradeXIIClassroom();
        $student = $this->createUserWithRole('Siswa', 'siswa_dudi_widget', $classroom->id);
        $student->update(['full_name' => 'Raka Pradana']);

        $otherStudent = $this->createUserWithRole('Siswa', 'siswa_dudi_other', $classroom->id);
        $otherStudent->update(['full_name' => 'Siswa DUDI Lain']);

        $guru = $this->createUserWithRole('Guru', 'guru_dudi_widget');
        $dudiA = Dudi::create(['name' => 'PT Widget Utama', 'contact_person' => 'Pak Budi']);
        $dudiB = Dudi::create(['name' => 'PT Widget Lain']);
        $mentor = app(DudiAccountService::class)->ensureIndustryMentorAccount($dudiA)['user'];

        PklPlacement::create([
            'student_id' => $student->id,
            'dudi_id' => $dudiA->id,
            'supervisor_teacher_id' => $guru->id,
            'status' => 'Aktif',
        ]);
        PklPlacement::create([
            'student_id' => $otherStudent->id,
            'dudi_id' => $dudiB->id,
            'status' => 'Aktif',
        ]);

        // Non-DUDI role tidak boleh melihat widget DUDI
        $this->actingAs($guru);
        $this->assertFalse(DudiStatsWidget::canView());
        $this->assertFalse(DudiStudentsWidget::canView());

        // Pembimbing Industri melihat widget DUDI beserta siswa penempatannya saja
        $this->actingAs($mentor);
        $this->assertTrue(DudiStatsWidget::canView());
        $this->assertTrue(DudiStudentsWidget::canView());

        Livewire::test(DudiStatsWidget::class)
            ->assertSee('Siswa PKL Aktif')
            ->assertSee('PT Widget Utama')
            ->assertSee('Belum Dimulai')
            ->assertSee('Raport PKL Dinilai');

        Livewire::test(DudiStudentsWidget::class)
            ->assertSee('Raka Pradana')
            ->assertSee('XII RPL 1')
            ->assertSee('Belum Dimulai')
            ->assertDontSee('Belum Isi')
            ->assertDontSee('Siswa DUDI Lain');

        // Setelah ada jadwal PKL aktif di Kalender Akademik untuk hari ini, status menjadi Belum Isi
        AcademicEvent::create([
            'title' => 'Pelaksanaan PKL Aktif',
            'category' => AcademicEventCategory::PKL,
            'target_grades' => ['XII'],
            'is_holiday' => false,
            'disable_kbm' => true,
            'requires_attendance' => false,
            'start_date' => '2026-12-14',
            'end_date' => '2027-04-23',
            'is_all_day' => true,
        ]);

        Livewire::test(DudiStudentsWidget::class)
            ->assertSee('Raka Pradana')
            ->assertSee('Belum Isi');
    }

    public function test_pkl_monitoring_shows_belum_dimulai_when_no_calendar_schedule_today(): void
    {
        $classroom = $this->createGradeXIIClassroom();
        $student = $this->createUserWithRole('Siswa', 'siswa_mon_cal', $classroom->id);
        $student->update(['full_name' => 'Siswa Monitoring Kal']);

        $waka = $this->createUserWithRole('Waka Kurikulum', 'waka_mon_cal');
        $dudi = Dudi::create(['name' => 'PT Monitoring Kal']);

        PklPlacement::create([
            'student_id' => $student->id,
            'dudi_id' => $dudi->id,
            'status' => 'Aktif',
        ]);

        $this->actingAs($waka);

        // Sebelum ada jadwal PKL aktif di kalender -> status "Belum Dimulai"
        Livewire::test(\App\Filament\Pages\PklMonitoring::class)
            ->assertSee('Siswa Monitoring Kal')
            ->assertSee('Belum Dimulai')
            ->assertDontSeeHtml('scp-pct-danger');

        // Setelah ada jadwal PKL aktif di kalender -> status "Belum Isi"
        AcademicEvent::create([
            'title' => 'Pelaksanaan PKL Aktif',
            'category' => AcademicEventCategory::PKL,
            'target_grades' => ['XII'],
            'is_holiday' => false,
            'disable_kbm' => true,
            'requires_attendance' => false,
            'start_date' => '2026-12-14',
            'end_date' => '2027-04-23',
            'is_all_day' => true,
        ]);

        Livewire::test(\App\Filament\Pages\PklMonitoring::class)
            ->assertSee('Siswa Monitoring Kal')
            ->assertSeeHtml('scp-pct-danger')
            ->assertSee('Belum Isi');
    }

    public function test_weekend_pkl_journal_status_shows_opsional_and_updates_when_filled(): void
    {
        // Sabtu, 19 Desember 2026
        Carbon::setTestNow(Carbon::parse('2026-12-19 10:00:00', 'Asia/Jakarta'));

        AcademicEvent::create([
            'title' => 'Pelaksanaan PKL Aktif',
            'category' => AcademicEventCategory::PKL,
            'target_grades' => ['XII'],
            'is_holiday' => false,
            'disable_kbm' => true,
            'requires_attendance' => false,
            'start_date' => '2026-12-14',
            'end_date' => '2027-04-23',
            'is_all_day' => true,
        ]);

        $classroom = $this->createGradeXIIClassroom();
        $student = $this->createUserWithRole('Siswa', 'siswa_sabtu_pkl', $classroom->id);
        $student->update(['full_name' => 'Siswa Masuk Sabtu']);

        $dudi = Dudi::create(['name' => 'PT Masuk Sabtu']);
        $mentor = app(DudiAccountService::class)->ensureIndustryMentorAccount($dudi)['user'];

        $placement = PklPlacement::create([
            'student_id' => $student->id,
            'dudi_id' => $dudi->id,
            'status' => 'Aktif',
        ]);

        // Sebelum diisi pada hari Sabtu -> badge Opsional
        $this->actingAs($mentor);
        Livewire::test(DudiStudentsWidget::class)
            ->assertSee('Siswa Masuk Sabtu')
            ->assertSee('Opsional')
            ->assertDontSee('Belum Isi');

        // Setelah siswa mengisi jurnal pada hari Sabtu -> terganti status terisi (Hadir)
        PklJournal::create([
            'student_id' => $student->id,
            'classroom_id' => $classroom->id,
            'dudi_id' => $dudi->id,
            'pkl_placement_id' => $placement->id,
            'date' => '2026-12-19',
            'status' => 'Hadir',
            'work_mode' => 'WFO',
            'workplace_name' => $dudi->name,
            'activity_description' => 'Shift Sabtu di industri',
        ]);

        Livewire::test(DudiStudentsWidget::class)
            ->assertSee('Siswa Masuk Sabtu')
            ->assertSee('Hadir')
            ->assertDontSee('Opsional');
    }
}
