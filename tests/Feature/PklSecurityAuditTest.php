<?php

namespace Tests\Feature;

use App\Filament\Resources\PklAssessments\Pages\CreatePklAssessment;
use App\Filament\Resources\PklAssessments\Pages\ListPklAssessments;
use App\Filament\Resources\PklAssessments\PklAssessmentResource;
use App\Filament\Resources\PklJournals\Pages\ListPklJournals;
use App\Filament\Resources\PklPlacements\Pages\ListPklPlacements;
use App\Models\ClassLevel;
use App\Models\Classroom;
use App\Models\Dudi;
use App\Models\Major;
use App\Models\PklAssessment;
use App\Models\PklPlacement;
use App\Models\Role;
use App\Models\Rombel;
use App\Models\User;
use App\Services\DudiAccountService;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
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
}
