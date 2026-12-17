<?php

namespace Tests\Feature;

use App\Models\Dudi;
use App\Models\PklJournal;
use App\Models\PklPlacement;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class IndustryMentorApiTest extends TestCase
{
    use LazilyRefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['Siswa', 'Guru', 'Pembimbing Industri'] as $role) {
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

    public function test_industry_mentor_can_access_dashboard_validate_journal_and_save_assessment(): void
    {
        $mentor = $this->createUser('Pembimbing Industri', 'mentor_dudi_1');
        $otherMentor = $this->createUser('Pembimbing Industri', 'mentor_dudi_2');
        $student = $this->createUser('Siswa', 'siswa_pkl_1');
        $teacher = $this->createUser('Guru', 'guru_pembimbing_1');

        $dudi = Dudi::create([
            'code' => 'DUDI-TEST-1',
            'name' => 'PT Solusi Digital Bantul',
            'address' => 'Jl. Parangtritis KM 10',
            'contact_person' => 'Budi Santoso',
            'industry_mentor_user_id' => $mentor->id,
            'is_active' => true,
        ]);

        $placement = PklPlacement::create([
            'student_id' => $student->id,
            'dudi_id' => $dudi->id,
            'supervisor_teacher_id' => $teacher->id,
            'start_date' => now()->subMonth()->toDateString(),
            'end_date' => now()->addMonths(2)->toDateString(),
            'status' => 'Aktif',
        ]);

        $journal = PklJournal::create([
            'student_id' => $student->id,
            'dudi_id' => $dudi->id,
            'pkl_placement_id' => $placement->id,
            'date' => now('Asia/Jakarta')->toDateString(),
            'status' => 'Hadir',
            'work_mode' => 'WFO',
            'workplace_name' => $dudi->name,
            'activity_description' => 'Membuat antarmuka mobile Flutter untuk role industri.',
            'validation_status' => 'pending',
            'submitted_at' => now('Asia/Jakarta'),
        ]);

        // 1. Dashboard returns summary & managed DUDI
        Sanctum::actingAs($mentor);
        $this->getJson('/api/industry/dashboard')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.summary.total_students', 1)
            ->assertJsonPath('data.summary.pending_journals', 1)
            ->assertJsonPath('data.dudis.0.name', 'PT Solusi Digital Bantul');

        // 2. Journals list returns pending journal
        $this->getJson('/api/industry/journals?validation_status=pending')
            ->assertOk()
            ->assertJsonPath('data.data.0.id', $journal->id);

        // 3. Validate journal (approve)
        $this->putJson("/api/industry/journals/{$journal->id}/validate", [
            'validation_status' => 'approved',
        ])
            ->assertOk()
            ->assertJsonPath('data.validation_status', 'approved');

        $this->assertDatabaseHas('pkl_journals', [
            'id' => $journal->id,
            'validation_status' => 'approved',
            'validated_by' => $mentor->id,
        ]);

        // 4. Placements list returns student placement
        $this->getJson('/api/industry/placements')
            ->assertOk()
            ->assertJsonPath('data.0.id', $placement->id)
            ->assertJsonPath('data.0.student_name', $student->full_name);

        // 5. Save Raport PKL assessment
        $this->putJson("/api/industry/placements/{$placement->id}/assessment", [
            'instructor_name' => 'Budi Santoso',
            'discipline_score' => 92,
            'teamwork_score' => 90,
            'initiative_score' => 94,
            'responsibility_score' => 91,
            'technical_score' => 93,
            'industry_notes' => 'Sangat disiplin dan cepat beradaptasi.',
        ])
            ->assertOk()
            ->assertJsonPath('data.final_score', 92)
            ->assertJsonPath('data.predicate', 'Sangat Kompeten');

        // 6. Another industry mentor cannot validate journal or grade placement
        Sanctum::actingAs($otherMentor);
        $this->putJson("/api/industry/journals/{$journal->id}/validate", [
            'validation_status' => 'rejected',
        ])->assertStatus(403);

        $this->putJson("/api/industry/placements/{$placement->id}/assessment", [
            'discipline_score' => 70,
            'teamwork_score' => 70,
            'initiative_score' => 70,
            'responsibility_score' => 70,
            'technical_score' => 70,
        ])->assertStatus(403);

        // 7. Non-industry role (Siswa) is rejected with 403
        Sanctum::actingAs($student);
        $this->getJson('/api/industry/dashboard')->assertStatus(403);
    }
}
