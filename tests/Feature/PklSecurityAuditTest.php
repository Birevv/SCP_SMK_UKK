<?php

namespace Tests\Feature;

use App\Enums\AcademicEventCategory;
use App\Filament\Pages\PklMonitoring;
use App\Filament\Resources\Dudis\Pages\EditDudi;
use App\Filament\Resources\Dudis\Pages\ListDudis;
use App\Filament\Resources\PklAssessments\Pages\CreatePklAssessment;
use App\Filament\Resources\PklAssessments\Pages\ListPklAssessments;
use App\Filament\Resources\PklAssessments\PklAssessmentResource;
use App\Filament\Resources\PklJournals\Pages\CreatePklJournal;
use App\Filament\Resources\PklJournals\Pages\EditPklJournal;
use App\Filament\Resources\PklJournals\Pages\ListPklJournals;
use App\Filament\Resources\PklJournals\Pages\ViewPklJournal;
use App\Filament\Resources\PklJournals\PklJournalResource;
use App\Filament\Resources\PklPlacements\Pages\CreatePklPlacement;
use App\Filament\Resources\PklPlacements\Pages\ListPklPlacements;
use App\Models\AcademicEvent;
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
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class PklSecurityAuditTest extends TestCase
{
    use LazilyRefreshDatabase;

    private const VALID_1X1_PNG_BASE64 = 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII=';

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');

        foreach (['Super Admin', 'Waka Kurikulum', 'Guru', 'Wali Kelas', 'Guru BK', 'Siswa', 'Pembimbing Industri'] as $role) {
            Role::firstOrCreate(['name' => $role, 'guard_name' => 'web']);
        }
    }

    protected function createUser(string $roleName, string $username): User
    {
        $role = Role::where('name', $roleName)->firstOrFail();
        $user = User::factory()->create([
            'role_id' => $role->id,
            'username' => $username,
            'status' => 'Aktif',
        ]);
        $user->assignRole($roleName);

        return $user;
    }

    public function test_sec_01_rejects_non_image_base64_payload(): void
    {
        $student = $this->createUser('Siswa', 'siswa_sec01_b64');

        $response = $this->actingAs($student)
            ->postJson(route('admin.journals.upload-realtime-photo'), [
                'photo_base64' => 'data:image/jpeg;base64,'.base64_encode('<script>alert(1)</script>'),
                'folder' => 'pkl_journal_photos',
            ]);

        $response->assertStatus(422)
            ->assertJsonPath('success', false);
    }

    public function test_sec_01_rejects_disguised_dangerous_extension_even_with_valid_image_bytes(): void
    {
        $student = $this->createUser('Siswa', 'siswa_sec01_ext');

        $validPngBytes = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII=');
        $disguisedHtml = UploadedFile::fake()->createWithContent('payload.html', $validPngBytes);
        $disguisedPhp = UploadedFile::fake()->createWithContent('shell.php', $validPngBytes);

        $this->actingAs($student)
            ->postJson(route('admin.journals.upload-realtime-photo'), [
                'photo' => $disguisedHtml,
                'folder' => 'pkl_journal_photos',
            ])
            ->assertStatus(422)
            ->assertJsonPath('success', false);

        $this->actingAs($student)
            ->postJson(route('admin.journals.upload-realtime-photo'), [
                'photo' => $disguisedPhp,
                'folder' => 'pkl_journal_photos',
            ])
            ->assertStatus(422)
            ->assertJsonPath('success', false);
    }

    public function test_sec_01_enforces_folder_role_authorization(): void
    {
        $student = $this->createUser('Siswa', 'siswa_sec01_role');
        $mentor = $this->createUser('Pembimbing Industri', 'mentor_sec01_role');

        // Siswa tidak boleh upload ke folder jurnal mengajar guru
        $this->actingAs($student)
            ->postJson(route('admin.journals.upload-realtime-photo'), [
                'photo_base64' => self::VALID_1X1_PNG_BASE64,
                'folder' => 'journal_photos',
            ])
            ->assertForbidden();

        // Pembimbing Industri tidak boleh upload ke pkl_journal_photos
        $this->actingAs($mentor)
            ->postJson(route('admin.journals.upload-realtime-photo'), [
                'photo_base64' => self::VALID_1X1_PNG_BASE64,
                'folder' => 'pkl_journal_photos',
            ])
            ->assertForbidden();

        // Siswa boleh upload gambar valid ke pkl_journal_photos
        $okResp = $this->actingAs($student)
            ->postJson(route('admin.journals.upload-realtime-photo'), [
                'photo_base64' => self::VALID_1X1_PNG_BASE64,
                'folder' => 'pkl_journal_photos',
            ]);

        $okResp->assertOk()
            ->assertJsonPath('success', true);

        $savedPath = (string) $okResp->json('path');
        $this->assertStringStartsWith('pkl_journal_photos/pkl_realtime_', $savedPath);
        $this->assertStringEndsWith('.png', $savedPath);
        Storage::disk('public')->assertExists($savedPath);
    }

    public function test_sec_02_industry_mentor_cannot_resolve_or_grade_other_dudi_placement(): void
    {
        $studentA = $this->createUser('Siswa', 'siswa_sec02_a');
        $studentB = $this->createUser('Siswa', 'siswa_sec02_b');

        $dudiA = Dudi::create(['name' => 'PT Audit A', 'contact_person' => 'Pak A']);
        $dudiB = Dudi::create(['name' => 'PT Audit B', 'contact_person' => 'Pak B']);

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

        $this->actingAs($mentorA);

        // 1. resolvePlacementForForm tidak boleh membocorkan penempatan DUDI lain
        $this->assertNotNull(PklAssessmentResource::resolvePlacementForForm($placementA->id));
        $this->assertNull(PklAssessmentResource::resolvePlacementForForm($placementB->id));

        // 2. Submit pkl_placement_id milik DUDI B via Livewire harus ditolak validasi server
        Livewire::test(CreatePklAssessment::class)
            ->set('data.pkl_placement_id', $placementB->id)
            ->set('data.instructor_name', 'Instruktur A')
            ->set('data.discipline_score', 90)
            ->set('data.teamwork_score', 90)
            ->set('data.initiative_score', 90)
            ->set('data.responsibility_score', 90)
            ->set('data.technical_score', 90)
            ->call('create')
            ->assertHasFormErrors(['pkl_placement_id']);

        $this->assertDatabaseMissing('pkl_assessments', [
            'pkl_placement_id' => $placementB->id,
        ]);

        // 3. Submit penempatan milik sendiri berhasil, lalu duplikasi harus gagal validasi (bukan 500)
        Livewire::test(CreatePklAssessment::class)
            ->fillForm([
                'pkl_placement_id' => $placementA->id,
                'instructor_name' => 'Pak A',
                'discipline_score' => 90,
                'teamwork_score' => 90,
                'initiative_score' => 90,
                'responsibility_score' => 90,
                'technical_score' => 90,
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        Livewire::test(CreatePklAssessment::class)
            ->set('data.pkl_placement_id', $placementA->id)
            ->set('data.instructor_name', 'Pak A')
            ->set('data.discipline_score', 85)
            ->set('data.teamwork_score', 85)
            ->set('data.initiative_score', 85)
            ->set('data.responsibility_score', 85)
            ->set('data.technical_score', 85)
            ->call('create')
            ->assertHasFormErrors(['pkl_placement_id']);
    }

    public function test_sec_02_shield_permissions_cannot_bypass_dudi_or_supervisor_assessment_scope(): void
    {
        $studentA = $this->createUser('Siswa', 'siswa_sec02_sc_a');
        $studentB = $this->createUser('Siswa', 'siswa_sec02_sc_b');
        $guruA = $this->createUser('Guru', 'guru_sec02_sc_a');
        $guruB = $this->createUser('Guru', 'guru_sec02_sc_b');

        $dudiA = Dudi::create(['name' => 'PT Scope A']);
        $dudiB = Dudi::create(['name' => 'PT Scope B']);
        $mentorA = app(DudiAccountService::class)->ensureIndustryMentorAccount($dudiA)['user'];

        $placementA = PklPlacement::create([
            'student_id' => $studentA->id,
            'dudi_id' => $dudiA->id,
            'supervisor_teacher_id' => $guruA->id,
            'status' => 'Aktif',
        ]);
        $placementB = PklPlacement::create([
            'student_id' => $studentB->id,
            'dudi_id' => $dudiB->id,
            'supervisor_teacher_id' => $guruB->id,
            'status' => 'Aktif',
        ]);

        $assessmentA = PklAssessment::create([
            'pkl_placement_id' => $placementA->id,
            'discipline_score' => 88,
            'teamwork_score' => 88,
            'initiative_score' => 88,
            'responsibility_score' => 88,
            'technical_score' => 88,
        ]);
        $assessmentB = PklAssessment::create([
            'pkl_placement_id' => $placementB->id,
            'discipline_score' => 92,
            'teamwork_score' => 92,
            'initiative_score' => 92,
            'responsibility_score' => 92,
            'technical_score' => 92,
        ]);

        $viewAnyPerm = Permission::firstOrCreate(['name' => 'ViewAny:PklAssessment', 'guard_name' => 'web']);
        $viewPerm = Permission::firstOrCreate(['name' => 'View:PklAssessment', 'guard_name' => 'web']);
        $mentorA->givePermissionTo([$viewAnyPerm, $viewPerm]);
        $guruA->givePermissionTo([$viewAnyPerm, $viewPerm]);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        // Pembimbing Industri A tetap hanya melihat assessment DUDI A
        $this->actingAs($mentorA->fresh());
        $mentorIds = PklAssessmentResource::getEloquentQuery()->pluck('id')->all();
        $this->assertSame([$assessmentA->id], $mentorIds);
        $this->assertFalse($mentorA->fresh()->can('view', $assessmentB));

        // Guru Pembimbing A tetap hanya melihat assessment siswa bimbingannya
        $this->actingAs($guruA->fresh());
        $guruIds = PklAssessmentResource::getEloquentQuery()->pluck('id')->all();
        $this->assertSame([$assessmentA->id], $guruIds);
        $this->assertFalse($guruA->fresh()->can('view', $assessmentB));
    }

    public function test_sec_03_industry_mentor_table_filters_do_not_leak_other_dudis_users_or_classrooms(): void
    {
        $level = ClassLevel::firstOrCreate(['name' => 'XII'], ['level' => 12]);
        $major = Major::firstOrCreate(['code' => 'RPL'], ['name' => 'Rekayasa Perangkat Lunak']);
        $rombel1 = Rombel::firstOrCreate(['number' => 1], ['name' => '1']);
        $rombel2 = Rombel::firstOrCreate(['number' => 2], ['name' => '2']);

        $classA = Classroom::create([
            'name' => 'XII RPL 1',
            'class_level_id' => $level->id,
            'major_id' => $major->id,
            'rombel_id' => $rombel1->id,
        ]);
        $classB = Classroom::create([
            'name' => 'XII AKL 9 Rahasia',
            'class_level_id' => $level->id,
            'major_id' => $major->id,
            'rombel_id' => $rombel2->id,
        ]);

        $studentA = $this->createUser('Siswa', 'siswa_sec03_a');
        $studentA->update(['full_name' => 'Siswa Milik Dudi A', 'classroom_id' => $classA->id]);

        $studentOther = $this->createUser('Siswa', 'siswa_sec03_b');
        $studentOther->update(['full_name' => 'Siswa Rahasia Sekolah Lain', 'classroom_id' => $classB->id]);

        $guruA = $this->createUser('Guru', 'guru_sec03_a');
        $guruA->update(['full_name' => 'Guru Pembimbing A']);

        $guruOther = $this->createUser('Guru', 'guru_sec03_b');
        $guruOther->update(['full_name' => 'Guru Rahasia Dudi B']);

        $dudiA = Dudi::create(['name' => 'PT Filter Aman A']);
        $dudiB = Dudi::create(['name' => 'PT Kompetitor Rahasia B']);

        $mentorA = app(DudiAccountService::class)->ensureIndustryMentorAccount($dudiA)['user'];

        PklPlacement::create([
            'student_id' => $studentA->id,
            'dudi_id' => $dudiA->id,
            'supervisor_teacher_id' => $guruA->id,
            'status' => 'Aktif',
        ]);
        PklPlacement::create([
            'student_id' => $studentOther->id,
            'dudi_id' => $dudiB->id,
            'supervisor_teacher_id' => $guruOther->id,
            'status' => 'Aktif',
        ]);

        $this->actingAs($mentorA);

        // 1. Penempatan PKL: tidak boleh membocorkan PT Kompetitor B, Guru Rahasia B, atau Siswa Rahasia
        Livewire::test(ListPklPlacements::class)
            ->assertOk()
            ->assertDontSee('PT Kompetitor Rahasia B')
            ->assertDontSee('Guru Rahasia Dudi B')
            ->assertDontSee('Siswa Rahasia Sekolah Lain');

        // 2. Jurnal PKL: tidak boleh membocorkan kelas lain atau DUDI kompetitor
        Livewire::test(ListPklJournals::class)
            ->assertOk()
            ->assertDontSee('PT Kompetitor Rahasia B')
            ->assertDontSee('XII AKL 9 Rahasia');

        // 3. Raport PKL: tidak boleh membocorkan DUDI kompetitor
        Livewire::test(ListPklAssessments::class)
            ->assertOk()
            ->assertDontSee('PT Kompetitor Rahasia B');
    }

    public function test_sec_04_student_cannot_tamper_student_id_or_workplace_name_on_journal_edit(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-15 10:00:00', 'Asia/Jakarta'));

        try {
            $level = ClassLevel::firstOrCreate(['name' => 'XII'], ['level' => 12]);
            $major = Major::firstOrCreate(['code' => 'RPL'], ['name' => 'Rekayasa Perangkat Lunak']);
            $rombel = Rombel::firstOrCreate(['number' => 1], ['name' => '1']);
            $classroom = Classroom::create([
                'name' => 'XII RPL 1',
                'class_level_id' => $level->id,
                'major_id' => $major->id,
                'rombel_id' => $rombel->id,
            ]);

            AcademicEvent::create([
                'title' => 'Pelaksanaan PKL',
                'category' => AcademicEventCategory::PKL,
                'target_grades' => ['XII'],
                'is_holiday' => false,
                'disable_kbm' => true,
                'requires_attendance' => false,
                'start_date' => '2026-12-14',
                'end_date' => '2027-04-23',
                'is_all_day' => true,
            ]);

            $studentA = $this->createUser('Siswa', 'siswa_sec04_a');
            $studentA->update(['classroom_id' => $classroom->id]);

            $studentB = $this->createUser('Siswa', 'siswa_sec04_b');
            $studentB->update(['classroom_id' => $classroom->id]);

            $dudi = Dudi::create(['name' => 'PT Resmi Penempatan A']);
            $placement = PklPlacement::create([
                'student_id' => $studentA->id,
                'dudi_id' => $dudi->id,
                'status' => 'Aktif',
            ]);

            $journal = PklJournal::create([
                'student_id' => $studentA->id,
                'classroom_id' => $classroom->id,
                'dudi_id' => $dudi->id,
                'pkl_placement_id' => $placement->id,
                'date' => '2026-12-15',
                'status' => 'Hadir',
                'work_mode' => 'WFO',
                'workplace_name' => $dudi->name,
                'activity_description' => 'Kegiatan awal',
            ]);

            // 1. Web Filament EditPklJournal: manipulasi student_id & workplace_name harus diabaikan/dikunci
            $this->actingAs($studentA);
            Livewire::test(EditPklJournal::class, ['record' => $journal->getRouteKey()])
                ->set('data.student_id', $studentB->id)
                ->set('data.workplace_name', 'PT Palsu Hasil Tamper')
                ->set('data.activity_description', 'Kegiatan revisi web')
                ->call('save')
                ->assertHasNoFormErrors();

            $journal->refresh();
            $this->assertSame($studentA->id, $journal->student_id);
            $this->assertSame('PT Resmi Penempatan A', $journal->workplace_name);
            $this->assertSame('Kegiatan revisi web', $journal->activity_description);

            // 2. API PUT /api/student/pkl-journals/{id}: manipulasi workplace_name tetap dikunci ke DUDI penempatan
            Sanctum::actingAs($studentA);
            $this->putJson("/api/student/pkl-journals/{$journal->id}", [
                'status' => 'Hadir',
                'work_mode' => 'WFO',
                'workplace_name' => 'PT Palsu API',
                'activity_description' => 'Kegiatan revisi API',
            ])
                ->assertOk()
                ->assertJsonPath('data.workplace_name', 'PT Resmi Penempatan A');

            $this->assertSame('PT Resmi Penempatan A', $journal->fresh()->workplace_name);
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_sec_05_and_bug_03_journal_validation_and_cancelled_dudi_access(): void
    {
        $level = ClassLevel::firstOrCreate(['name' => 'XII'], ['level' => 12]);
        $major = Major::firstOrCreate(['code' => 'RPL'], ['name' => 'Rekayasa Perangkat Lunak']);
        $rombel = Rombel::firstOrCreate(['number' => 1], ['name' => '1']);
        $classroom = Classroom::create([
            'name' => 'XII RPL 1',
            'class_level_id' => $level->id,
            'major_id' => $major->id,
            'rombel_id' => $rombel->id,
        ]);

        // Wali Kelas yang juga menjadi Guru Pembimbing untuk studentA (BUKAN studentB)
        $waliSupervisor = $this->createUser('Wali Kelas', 'wali_sec05');
        $waliSupervisor->update(['classroom_id' => $classroom->id]);
        $otherGuru = $this->createUser('Guru', 'guru_other_sec05');

        $studentA = $this->createUser('Siswa', 'siswa_sec05_a');
        $studentA->update(['classroom_id' => $classroom->id]);

        $studentB = $this->createUser('Siswa', 'siswa_sec05_b');
        $studentB->update(['classroom_id' => $classroom->id]);

        $dudiA = Dudi::create(['name' => 'PT Validasi A']);
        $dudiB = Dudi::create(['name' => 'PT Validasi B']);
        $mentorA = app(DudiAccountService::class)->ensureIndustryMentorAccount($dudiA)['user'];
        $mentorB = app(DudiAccountService::class)->ensureIndustryMentorAccount($dudiB)['user'];

        $placementA = PklPlacement::create([
            'student_id' => $studentA->id,
            'dudi_id' => $dudiA->id,
            'supervisor_teacher_id' => $waliSupervisor->id,
            'status' => 'Aktif',
        ]);
        $placementB = PklPlacement::create([
            'student_id' => $studentB->id,
            'dudi_id' => $dudiB->id,
            'supervisor_teacher_id' => $otherGuru->id,
            'status' => 'Aktif',
        ]);
        // Penempatan lama studentB di DUDI A yang sudah DIBATALKAN
        PklPlacement::create([
            'student_id' => $studentB->id,
            'dudi_id' => $dudiA->id,
            'supervisor_teacher_id' => $otherGuru->id,
            'status' => 'Dibatalkan',
        ]);

        $journalA = PklJournal::create([
            'student_id' => $studentA->id,
            'classroom_id' => $classroom->id,
            'dudi_id' => $dudiA->id,
            'pkl_placement_id' => $placementA->id,
            'date' => '2026-12-15',
            'status' => 'Hadir',
            'work_mode' => 'WFO',
            'workplace_name' => $dudiA->name,
            'activity_description' => 'Jurnal siswa A',
        ]);
        $journalB = PklJournal::create([
            'student_id' => $studentB->id,
            'classroom_id' => $classroom->id,
            'dudi_id' => $dudiB->id,
            'pkl_placement_id' => $placementB->id,
            'date' => '2026-12-15',
            'status' => 'Hadir',
            'work_mode' => 'WFO',
            'workplace_name' => $dudiB->name,
            'activity_description' => 'Jurnal siswa B',
        ]);

        // 1. Guru Pembimbing / Wali Kelas TIDAK boleh mengakses jurnal siswa yang tidak dibimbing (journalB)
        // dan TIDAK boleh menyetujui jurnal siswa bimbingannya (journalA; hanya pihak DUDI yang berhak)
        $this->actingAs($waliSupervisor);
        $this->assertFalse($waliSupervisor->can('view', $journalB));
        $this->assertTrue($waliSupervisor->can('view', $journalA));

        $visibleIds = PklJournalResource::getEloquentQuery()->pluck('id')->all();
        $this->assertContains($journalA->id, $visibleIds);
        $this->assertNotContains($journalB->id, $visibleIds);

        Livewire::test(ViewPklJournal::class, ['record' => $journalA->getRouteKey()])
            ->assertOk()
            ->assertActionHidden('approve_journal')
            ->assertActionHidden('reject_journal');

        $this->assertSame('pending', $journalA->fresh()->validation_status);

        // Pembimbing Industri A BOLEH memvalidasi journalA (siswa DUDI A miliknya)
        $this->actingAs($mentorA);
        Livewire::test(ViewPklJournal::class, ['record' => $journalA->getRouteKey()])
            ->assertOk()
            ->assertActionVisible('approve_journal')
            ->callAction('approve_journal');

        $this->assertSame('approved', $journalA->fresh()->validation_status);
        $this->assertSame($mentorA->id, $journalA->fresh()->validated_by);

        // 2. BUG-03: Pembimbing Industri B BOLEH memvalidasi jurnal siswa DUDI B miliknya
        $this->actingAs($mentorB);
        Livewire::test(ViewPklJournal::class, ['record' => $journalB->getRouteKey()])
            ->assertOk()
            ->assertActionVisible('approve_journal')
            ->callAction('approve_journal');

        $this->assertSame('approved', $journalB->fresh()->validation_status);
        $this->assertSame($mentorB->id, $journalB->fresh()->validated_by);

        // 3. SEC-05: Pembimbing Industri A TIDAK boleh melihat atau export jurnal studentB (penempatannya di DUDI A sudah Dibatalkan)
        $this->actingAs($mentorA);
        $this->assertFalse($mentorA->can('view', $journalB));
        $this->get(route('pkl-journals.export-monthly-print', [
            'student_id' => $studentB->id,
            'month' => 12,
            'year' => 2026,
        ]))->assertForbidden();
    }

    public function test_sec_06_excel_export_neutralizes_formula_injection(): void
    {
        $student = $this->createUser('Siswa', 'siswa_sec06_excel');
        $dudi = Dudi::create(['name' => 'PT Excel Aman']);
        $placement = PklPlacement::create([
            'student_id' => $student->id,
            'dudi_id' => $dudi->id,
            'status' => 'Aktif',
        ]);

        PklJournal::create([
            'student_id' => $student->id,
            'dudi_id' => $dudi->id,
            'pkl_placement_id' => $placement->id,
            'date' => '2026-12-15',
            'status' => 'Hadir',
            'work_mode' => 'WFO',
            'workplace_name' => $dudi->name,
            'activity_description' => '=CMD|\' /C calc\'!A0',
            'notes' => '+SUM(1,2)',
        ]);

        $this->actingAs($student);
        $response = $this->get(route('pkl-journals.export-monthly-excel', [
            'month' => 12,
            'year' => 2026,
        ]));

        $response->assertOk();
        $binary = $response->streamedContent();
        $tmpBase = tempnam(sys_get_temp_dir(), 'sec06_');
        $tmpXlsx = $tmpBase.'.xlsx';
        @unlink($tmpBase);
        file_put_contents($tmpXlsx, $binary);

        try {
            $spreadsheet = \PhpOffice\PhpSpreadsheet\IOFactory::load($tmpXlsx);
            $sheet = $spreadsheet->getActiveSheet();

            $activityCell = $sheet->getCell('F8');
            $notesCell = $sheet->getCell('G8');

            $this->assertSame(\PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING, $activityCell->getDataType());
            $this->assertSame("'=CMD|' /C calc'!A0", $activityCell->getValue());

            $this->assertSame(\PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING, $notesCell->getDataType());
            $this->assertSame("'+SUM(1,2)", $notesCell->getValue());

            $spreadsheet->disconnectWorksheets();
            unset($spreadsheet);
        } finally {
            @unlink($tmpXlsx);
        }
    }

    public function test_sec_08_pkl_web_routes_enforce_idle_timeout_and_disable_browser_cache(): void
    {
        $student = $this->createUser('Siswa', 'siswa_sec08');

        // 1. Sesi aktif mendapatkan header Cache-Control: no-store
        $okRes = $this->actingAs($student, 'web')
            ->get(route('pkl-journals.export-monthly-print', ['month' => 12, 'year' => 2026]));

        $okRes->assertOk();
        $this->assertStringContainsString('no-store', (string) $okRes->headers->get('Cache-Control'));

        // 2. Sesi idle > 60 menit pada route print otomatis logout & redirect ke login
        $this->actingAs($student, 'web')
            ->withSession(['last_activity_at' => now()->subMinutes(90)->timestamp])
            ->get(route('pkl-journals.export-monthly-print', ['month' => 12, 'year' => 2026]))
            ->assertRedirect();

        $this->assertGuest('web');

        // 3. Sesi idle > 60 menit pada AJAX upload mengembalikan 401 JSON
        $this->actingAs($student, 'web')
            ->withSession(['last_activity_at' => now()->subMinutes(90)->timestamp])
            ->postJson(route('admin.journals.upload-realtime-photo'), [
                'photo_base64' => self::VALID_1X1_PNG_BASE64,
                'folder' => 'pkl_journal_photos',
            ])
            ->assertUnauthorized()
            ->assertJsonPath('session_expired', true);
    }

    public function test_sec_09_bulk_photo_download_limit_and_api_per_page_clamping(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-15 10:00:00', 'Asia/Jakarta'));

        try {
            $admin = $this->createUser('Super Admin', 'admin_sec09');
            $this->actingAs($admin);

            // 1. Bulk download > 50 IDs harus ditolak 422
            $tooManyIds = implode(',', range(1, 51));
            $this->get(route('pkl-journals.download-photos-bulk', ['ids' => $tooManyIds]))
                ->assertStatus(422);

            // 2. API per_page ekstrem (999999 & -5) harus di-clamp ke [1..100]
            $level = ClassLevel::firstOrCreate(['name' => 'XII'], ['level' => 12]);
            $major = Major::firstOrCreate(['code' => 'RPL'], ['name' => 'Rekayasa Perangkat Lunak']);
            $rombel = Rombel::firstOrCreate(['number' => 1], ['name' => '1']);
            $classroom = Classroom::create([
                'name' => 'XII RPL 1',
                'class_level_id' => $level->id,
                'major_id' => $major->id,
                'rombel_id' => $rombel->id,
            ]);

            AcademicEvent::create([
                'title' => 'Pelaksanaan PKL',
                'category' => AcademicEventCategory::PKL,
                'target_grades' => ['XII'],
                'is_holiday' => false,
                'disable_kbm' => true,
                'requires_attendance' => false,
                'start_date' => '2026-12-14',
                'end_date' => '2027-04-23',
                'is_all_day' => true,
            ]);

            $student = $this->createUser('Siswa', 'siswa_sec09_api');
            $student->update(['classroom_id' => $classroom->id]);

            Sanctum::actingAs($student);

            $this->getJson('/api/student/pkl-journals?per_page=999999')
                ->assertOk()
                ->assertJsonPath('data.journals.meta.per_page', 100);

            $this->getJson('/api/student/pkl-journals?per_page=-5')
                ->assertOk()
                ->assertJsonPath('data.journals.meta.per_page', 1);
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_bug_01_deleting_dudi_with_placements_cancels_gracefully_without_sql_error(): void
    {
        $admin = $this->createUser('Super Admin', 'admin_bug01');
        $student = $this->createUser('Siswa', 'siswa_bug01');
        $dudiWithPlacement = Dudi::create(['name' => 'PT Masih Ada Siswa']);
        $dudiEmpty = Dudi::create(['name' => 'PT Kosong Boleh Hapus']);

        PklPlacement::create([
            'student_id' => $student->id,
            'dudi_id' => $dudiWithPlacement->id,
            'status' => 'Aktif',
        ]);

        $this->actingAs($admin);

        // 1. Hapus dari tabel ListDudis: dibatalkan rapi dengan notifikasi danger, bukan SQL 500
        Livewire::test(ListDudis::class)
            ->callTableAction('delete', $dudiWithPlacement)
            ->assertNotified('DUDI Tidak Dapat Dihapus');

        $this->assertDatabaseHas('dudis', ['id' => $dudiWithPlacement->id]);

        // 2. Hapus dari halaman EditDudi: dibatalkan rapi
        Livewire::test(EditDudi::class, ['record' => $dudiWithPlacement->getRouteKey()])
            ->callAction('delete')
            ->assertNotified('DUDI Tidak Dapat Dihapus');

        $this->assertDatabaseHas('dudis', ['id' => $dudiWithPlacement->id]);

        // 3. DUDI tanpa penempatan tetap dapat dihapus normal
        Livewire::test(ListDudis::class)
            ->callTableAction('delete', $dudiEmpty);

        $this->assertDatabaseMissing('dudis', ['id' => $dudiEmpty->id]);
    }

    public function test_bug_02_super_admin_can_select_student_when_creating_pkl_journal(): void
    {
        $admin = $this->createUser('Super Admin', 'admin_bug02');
        $student = $this->createUser('Siswa', 'siswa_bug02');
        $dudi = Dudi::create(['name' => 'PT Admin Pilih Siswa']);
        PklPlacement::create([
            'student_id' => $student->id,
            'dudi_id' => $dudi->id,
            'status' => 'Aktif',
        ]);

        $this->actingAs($admin);

        // 1. Tanpa memilih student_id harus gagal validasi (bukan tersimpan atas nama Super Admin)
        Livewire::test(CreatePklJournal::class)
            ->fillForm([
                'date' => '2026-12-15',
                'status' => 'Hadir',
                'work_mode' => 'WFO',
                'workplace_name' => $dudi->name,
                'activity_description' => 'Tes tanpa siswa',
            ])
            ->call('create')
            ->assertHasFormErrors(['student_id']);

        // 2. Memilih siswa PKL otomatis mengisi workplace_name dan menyimpan atas nama siswa tersebut
        Livewire::test(CreatePklJournal::class)
            ->fillForm([
                'student_id' => $student->id,
                'date' => '2026-12-15',
                'status' => 'Hadir',
                'work_mode' => 'WFO',
                'activity_description' => 'Jurnal diinput oleh Super Admin untuk siswa',
            ])
            ->assertFormSet(['workplace_name' => 'PT Admin Pilih Siswa'])
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertDatabaseHas('pkl_journals', [
            'student_id' => $student->id,
            'workplace_name' => 'PT Admin Pilih Siswa',
        ]);
        $this->assertDatabaseMissing('pkl_journals', [
            'student_id' => $admin->id,
        ]);
    }

    public function test_bug_04_student_can_still_view_and_export_own_journals_after_pkl_ends(): void
    {
        Carbon::setTestNow(Carbon::parse('2027-05-10 10:00:00', 'Asia/Jakarta'));

        try {
            $student = $this->createUser('Siswa', 'siswa_bug04');
            $dudi = Dudi::create(['name' => 'PT Arsip PKL']);
            $journal = PklJournal::create([
                'student_id' => $student->id,
                'dudi_id' => $dudi->id,
                'date' => '2027-04-10',
                'status' => 'Hadir',
                'work_mode' => 'WFO',
                'workplace_name' => $dudi->name,
                'activity_description' => 'Arsip kegiatan PKL',
            ]);

            $this->actingAs($student);

            // Tetap boleh melihat & navigasi Jurnal PKL (read-only), tetapi tidak boleh membuat baru
            $this->assertTrue(PklJournalResource::shouldRegisterNavigation());
            $this->assertTrue($student->can('viewAny', PklJournal::class));
            $this->assertTrue($student->can('view', $journal));
            $this->assertFalse($student->can('create', PklJournal::class));
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_bug_05_wali_kelas_who_is_also_supervisor_sees_both_homeroom_and_supervised_students_in_export(): void
    {
        $level = ClassLevel::firstOrCreate(['name' => 'XII'], ['level' => 12]);
        $major = Major::firstOrCreate(['code' => 'RPL'], ['name' => 'Rekayasa Perangkat Lunak']);
        $rombel1 = Rombel::firstOrCreate(['number' => 1], ['name' => '1']);
        $rombel2 = Rombel::firstOrCreate(['number' => 2], ['name' => '2']);

        $classWali = Classroom::create([
            'name' => 'XII RPL 1',
            'class_level_id' => $level->id,
            'major_id' => $major->id,
            'rombel_id' => $rombel1->id,
        ]);
        $classOther = Classroom::create([
            'name' => 'XII RPL 2',
            'class_level_id' => $level->id,
            'major_id' => $major->id,
            'rombel_id' => $rombel2->id,
        ]);

        $waliSup = $this->createUser('Wali Kelas', 'wali_sup_bug05');
        $waliSup->update(['classroom_id' => $classWali->id]);
        $otherGuru = $this->createUser('Guru', 'guru_other_bug05');

        $studentHomeroom = $this->createUser('Siswa', 'siswa_homeroom_bug05');
        $studentHomeroom->update(['classroom_id' => $classWali->id]);

        $studentSupervised = $this->createUser('Siswa', 'siswa_sup_bug05');
        $studentSupervised->update(['classroom_id' => $classOther->id]);

        $dudi = Dudi::create(['name' => 'PT Wali Gabungan']);
        PklPlacement::create([
            'student_id' => $studentHomeroom->id,
            'dudi_id' => $dudi->id,
            'supervisor_teacher_id' => $otherGuru->id,
            'status' => 'Aktif',
        ]);
        PklPlacement::create([
            'student_id' => $studentSupervised->id,
            'dudi_id' => $dudi->id,
            'supervisor_teacher_id' => $waliSup->id,
            'status' => 'Aktif',
        ]);

        $options = ListPklJournals::getExportablePklStudentOptions($waliSup);

        // Wali Kelas yang menjadi Guru Pembimbing PKL hanya boleh melihat/export siswa bimbingannya sendiri
        $this->assertArrayNotHasKey($studentHomeroom->id, $options);
        $this->assertArrayHasKey($studentSupervised->id, $options);
    }

    public function test_bug_06_api_update_preserves_existing_photo_when_photo_not_uploaded(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-15 10:00:00', 'Asia/Jakarta'));

        try {
            $student = $this->createUser('Siswa', 'siswa_bug06');
            $dudi = Dudi::create(['name' => 'PT Foto Aman']);
            $placement = PklPlacement::create([
                'student_id' => $student->id,
                'dudi_id' => $dudi->id,
                'status' => 'Aktif',
            ]);

            $journal = PklJournal::create([
                'student_id' => $student->id,
                'dudi_id' => $dudi->id,
                'pkl_placement_id' => $placement->id,
                'date' => '2026-12-15',
                'status' => 'Hadir',
                'work_mode' => 'WFO',
                'workplace_name' => $dudi->name,
                'activity_description' => 'Kegiatan awal',
                'activity_photo' => 'pkl_journal_photos/existing_photo.jpg',
            ]);

            Sanctum::actingAs($student);
            $this->putJson("/api/student/pkl-journals/{$journal->id}", [
                'status' => 'Hadir',
                'work_mode' => 'WFO',
                'workplace_name' => $dudi->name,
                'activity_description' => 'Kegiatan revisi tanpa hapus foto',
                'activity_photo' => null,
            ])->assertOk();

            $this->assertSame('pkl_journal_photos/existing_photo.jpg', $journal->fresh()->activity_photo);
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_bug_07_cannot_create_duplicate_active_placement_for_same_student(): void
    {
        $admin = $this->createUser('Super Admin', 'admin_bug07');
        $student = $this->createUser('Siswa', 'siswa_bug07');
        $dudi1 = Dudi::create(['name' => 'PT Pertama']);
        $dudi2 = Dudi::create(['name' => 'PT Kedua']);

        PklPlacement::create([
            'student_id' => $student->id,
            'dudi_id' => $dudi1->id,
            'status' => 'Aktif',
        ]);

        $this->actingAs($admin);

        Livewire::test(CreatePklPlacement::class)
            ->fillForm([
                'student_id' => $student->id,
                'dudi_id' => $dudi2->id,
                'status' => 'Aktif',
            ])
            ->call('create')
            ->assertHasFormErrors(['student_id']);
    }

    public function test_bug_08_pkl_monitoring_handles_invalid_date_and_soft_deleted_student(): void
    {
        $admin = $this->createUser('Super Admin', 'admin_bug08');
        $activeStudent = $this->createUser('Siswa', 'siswa_aktif_bug08');
        $deletedStudent = $this->createUser('Siswa', 'siswa_hapus_bug08');
        $dudi = Dudi::create(['name' => 'PT Monitor Bug08']);

        PklPlacement::create([
            'student_id' => $activeStudent->id,
            'dudi_id' => $dudi->id,
            'status' => 'Aktif',
        ]);
        PklPlacement::create([
            'student_id' => $deletedStudent->id,
            'dudi_id' => $dudi->id,
            'status' => 'Aktif',
        ]);
        $deletedStudent->delete();

        $this->actingAs($admin);

        $page = new PklMonitoring;
        $page->selectedDate = 'bukan-tanggal-valid';
        $data = $page->monitoringData;

        $this->assertSame(1, $data['stats']['total']);
        $this->assertCount(1, $data['rows']);
    }

    public function test_ux_01_create_pkl_assessment_preselects_owned_placement_from_query_and_ignores_foreign(): void
    {
        $studentA = $this->createUser('Siswa', 'siswa_ux01_a');
        $studentB = $this->createUser('Siswa', 'siswa_ux01_b');
        $dudiA = Dudi::create(['name' => 'PT Preselect A', 'contact_person' => 'Pak Preselect A']);
        $dudiB = Dudi::create(['name' => 'PT Preselect B', 'contact_person' => 'Pak Preselect B']);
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

        $this->actingAs($mentorA);

        // 1. placement_id milik sendiri -> terisi otomatis
        Livewire::withQueryParams(['placement_id' => $placementA->id])
            ->test(CreatePklAssessment::class)
            ->assertFormSet([
                'pkl_placement_id' => $placementA->id,
                'instructor_name' => 'Pak Preselect A',
            ]);

        // 2. placement_id milik DUDI lain -> diabaikan (tidak bocor)
        Livewire::withQueryParams(['placement_id' => $placementB->id])
            ->test(CreatePklAssessment::class)
            ->assertFormSet([
                'pkl_placement_id' => null,
                'instructor_name' => null,
            ]);
    }
}
