<?php

namespace Tests\Feature;

use App\Enums\AcademicEventCategory;
use App\Filament\Resources\Dudis\DudiResource;
use App\Filament\Resources\PklJournals\PklJournalResource;
use App\Filament\Resources\PklPlacements\PklPlacementResource;
use App\Models\AcademicEvent;
use App\Models\AcademicYear;
use App\Models\ClassLevel;
use App\Models\Classroom;
use App\Models\Dudi;
use App\Models\Major;
use App\Models\PklJournal;
use App\Models\PklPlacement;
use App\Models\Role;
use App\Models\Rombel;
use App\Models\User;
use App\Services\DudiAccountService;
use Carbon\Carbon;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class PklPhase2FoundationTest extends TestCase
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

    public function test_waka_has_dedicated_manajemen_pkl_navigation_group(): void
    {
        $this->assertSame('Manajemen PKL', DudiResource::getNavigationGroup());
        $this->assertSame('Manajemen PKL', PklPlacementResource::getNavigationGroup());
        $this->assertSame('Manajemen PKL', PklJournalResource::getNavigationGroup());

        $waka = $this->createUserWithRole('Waka Kurikulum', 'waka_pkl_test');
        $this->actingAs($waka);

        $this->assertTrue(DudiResource::shouldRegisterNavigation());
        $this->assertTrue(PklPlacementResource::shouldRegisterNavigation());
        $this->assertTrue(PklJournalResource::shouldRegisterNavigation());
    }

    public function test_pkl_11_auto_generates_unique_industry_mentor_credentials(): void
    {
        $service = app(DudiAccountService::class);

        $dudi1 = Dudi::create([
            'name' => 'PT Teknologi Nusantara',
            'contact_person' => 'Budi Santoso',
        ]);

        $res1 = $service->ensureIndustryMentorAccount($dudi1);
        $this->assertTrue($res1['created']);
        $this->assertSame('password', $res1['default_password']);
        $this->assertSame('pt_teknologi_nusantara', $res1['user']->username);
        $this->assertTrue(Hash::check('password', $res1['user']->password));
        $this->assertTrue($res1['user']->hasRole('Pembimbing Industri'));
        $this->assertTrue($res1['user']->canAccessPanel(Filament::getDefaultPanel()));
        $this->assertSame($res1['user']->id, $dudi1->fresh()->industry_mentor_user_id);

        // Jika nama/kode menghasilkan slug yang sama, otomatis tambahkan suffix unik
        $dudi2 = Dudi::create([
            'code' => 'PT Teknologi Nusantara',
            'name' => 'PT Teknologi Nusantara Cabang 2',
        ]);
        $res2 = $service->ensureIndustryMentorAccount($dudi2);
        $this->assertSame('pt_teknologi_nusantara_2', $res2['user']->username);

        // Jika DUDI dihapus lalu dibuat ulang, akun yatim ikut dibersihkan sehingga username tetap bersih tanpa _3
        $dudi2->delete();
        $dudi3 = Dudi::create([
            'code' => 'PT Teknologi Nusantara',
            'name' => 'PT Teknologi Nusantara Cabang 3',
        ]);
        $res3 = $service->ensureIndustryMentorAccount($dudi3);
        $this->assertSame('pt_teknologi_nusantara_2', $res3['user']->username);
    }

    public function test_pkl_07_master_dudi_name_automatically_syncs_to_journals(): void
    {
        $year = AcademicYear::create([
            'name' => '2026/2027 - Ganjil',
            'start_date' => '2026-07-01',
            'end_date' => '2026-12-31',
            'is_active' => true,
        ]);

        AcademicEvent::create([
            'academic_year_id' => $year->id,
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

        $classroom = $this->createGradeXIIClassroom();
        $student = $this->createUserWithRole('Siswa', 'siswa_dudi_sync', $classroom->id);
        $dudi = Dudi::create(['name' => 'PT Awal Teknologi']);

        $placement = PklPlacement::create([
            'student_id' => $student->id,
            'dudi_id' => $dudi->id,
            'academic_year_id' => $year->id,
            'status' => 'Aktif',
        ]);

        Sanctum::actingAs($student);
        $response = $this->postJson('/api/student/pkl-journals', [
            'date' => '2026-12-15',
            'status' => 'Sakit',
            'activity_description' => 'Izin sakit demam',
        ]);

        $response->assertCreated()
            ->assertJsonPath('data.dudi_id', $dudi->id)
            ->assertJsonPath('data.pkl_placement_id', $placement->id)
            ->assertJsonPath('data.workplace_name', 'PT Awal Teknologi');

        // Ubah nama DUDI di master -> jurnal otomatis tersinkron
        $dudi->update(['name' => 'PT Nusantara Digital Baru']);

        $journal = PklJournal::first();
        $this->assertSame('PT Nusantara Digital Baru', $journal->workplace_name);
        $this->assertSame('PT Nusantara Digital Baru', $journal->resolved_workplace_name);
    }

    public function test_pkl_06_and_pkl_09_supervisor_and_industry_mentor_scoping_and_read_only(): void
    {
        $classroom = $this->createGradeXIIClassroom();
        $studentA = $this->createUserWithRole('Siswa', 'siswa_a_pkl', $classroom->id);
        $studentB = $this->createUserWithRole('Siswa', 'siswa_b_pkl', $classroom->id);

        $guruA = $this->createUserWithRole('Guru', 'guru_pembimbing_a');
        $guruB = $this->createUserWithRole('Guru', 'guru_pembimbing_b');

        $dudiA = Dudi::create(['name' => 'PT Industri A']);
        $dudiB = Dudi::create(['name' => 'PT Industri B']);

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

        $journalA = PklJournal::create([
            'student_id' => $studentA->id,
            'classroom_id' => $classroom->id,
            'dudi_id' => $dudiA->id,
            'pkl_placement_id' => $placementA->id,
            'date' => '2026-12-15',
            'status' => 'Hadir',
            'workplace_name' => $dudiA->name,
            'activity_description' => 'Kegiatan di PT Industri A',
        ]);

        $journalB = PklJournal::create([
            'student_id' => $studentB->id,
            'classroom_id' => $classroom->id,
            'dudi_id' => $dudiB->id,
            'pkl_placement_id' => $placementB->id,
            'date' => '2026-12-15',
            'status' => 'Hadir',
            'workplace_name' => $dudiB->name,
            'activity_description' => 'Kegiatan di PT Industri B',
        ]);

        // 1. Cek Guru Pembimbing A hanya melihat jurnal siswa A & read-only
        $this->actingAs($guruA);
        $this->assertTrue(PklJournalResource::shouldRegisterNavigation());
        $guruJournalIds = PklJournalResource::getEloquentQuery()->pluck('id')->all();
        $this->assertSame([$journalA->id], $guruJournalIds);
        $this->assertTrue($guruA->can('view', $journalA));
        $this->assertFalse($guruA->can('view', $journalB));
        $this->assertFalse($guruA->can('create', PklJournal::class));
        $this->assertFalse($guruA->can('update', $journalA));
        $this->assertFalse($guruA->can('delete', $journalA));

        // 2. Cek Pembimbing Industri A hanya melihat jurnal siswa di PT A & strict read-only
        $this->actingAs($mentorA);
        $this->assertTrue(PklJournalResource::shouldRegisterNavigation());
        $this->assertTrue(PklPlacementResource::shouldRegisterNavigation());
        $this->assertFalse(DudiResource::shouldRegisterNavigation());

        $mentorJournalIds = PklJournalResource::getEloquentQuery()->pluck('id')->all();
        $this->assertSame([$journalA->id], $mentorJournalIds);
        $this->assertTrue($mentorA->can('view', $journalA));
        $this->assertFalse($mentorA->can('view', $journalB));
        $this->assertFalse($mentorA->can('create', PklJournal::class));
        $this->assertFalse($mentorA->can('update', $journalA));
        $this->assertFalse($mentorA->can('delete', $journalA));
    }
}
