<?php

namespace Tests\Feature;

use App\Filament\Pages\PklGuide;
use App\Models\Dudi;
use App\Models\PklPlacement;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class PklGuidePageTest extends TestCase
{
    use RefreshDatabase;

    public function test_pkl_guide_resolves_adaptive_tab_for_each_role(): void
    {
        $adminRole = Role::firstOrCreate(['name' => 'Super Admin', 'guard_name' => 'web']);
        $studentRole = Role::firstOrCreate(['name' => 'Siswa', 'guard_name' => 'web']);
        $teacherRole = Role::firstOrCreate(['name' => 'Guru', 'guard_name' => 'web']);
        $dudiRole = Role::firstOrCreate(['name' => 'Pembimbing Industri', 'guard_name' => 'web']);

        $admin = User::factory()->create(['role_id' => $adminRole->id]);
        $admin->assignRole('Super Admin');

        $student = User::factory()->create(['role_id' => $studentRole->id]);
        $student->assignRole('Siswa');

        $teacher = User::factory()->create(['role_id' => $teacherRole->id]);
        $teacher->assignRole('Guru');

        $mentor = User::factory()->create(['role_id' => $dudiRole->id]);
        $mentor->assignRole('Pembimbing Industri');

        $dudi = Dudi::create([
            'name' => 'PT Gamatechno Indonesia',
            'is_active' => true,
            'industry_mentor_id' => $mentor->id,
        ]);

        PklPlacement::create([
            'student_id' => $student->id,
            'dudi_id' => $dudi->id,
            'supervisor_teacher_id' => $teacher->id,
            'status' => 'Aktif',
        ]);

        User::clearPklMemoCache();

        $this->assertSame(['admin', 'Admin & Waka Kurikulum'], PklGuide::resolveRoleContext($admin));
        $this->assertSame(['siswa', 'Siswa PKL'], PklGuide::resolveRoleContext($student));
        $this->assertSame(['dudi', 'Pembimbing DUDI'], PklGuide::resolveRoleContext($mentor));
        $this->assertSame(['guru', 'Guru Pembimbing PKL'], PklGuide::resolveRoleContext($teacher));
    }

    public function test_student_can_open_pkl_guide_and_defaults_to_siswa_tab(): void
    {
        $studentRole = Role::firstOrCreate(['name' => 'Siswa', 'guard_name' => 'web']);
        $student = User::factory()->create(['role_id' => $studentRole->id]);
        $student->assignRole('Siswa');

        $this->actingAs($student);

        $this->assertTrue(PklGuide::canAccess());

        Livewire::test(PklGuide::class)
            ->assertSuccessful()
            ->assertSet('activeTab', 'siswa')
            ->assertSet('detectedRoleKey', 'siswa')
            ->assertSee('Panduan untuk Siswa PKL')
            ->assertSee('Panduan untuk Pembimbing Industri (DUDI)')
            ->assertSee('Panduan untuk Guru Pembimbing PKL')
            ->assertSee('Panduan untuk Admin')
            ->assertDontSee('Cetak / Simpan PDF');
    }

    public function test_super_admin_opens_pkl_guide_defaulting_to_admin_tab(): void
    {
        $adminRole = Role::firstOrCreate(['name' => 'Super Admin', 'guard_name' => 'web']);
        $admin = User::factory()->create(['role_id' => $adminRole->id]);
        $admin->assignRole('Super Admin');

        $this->actingAs($admin);

        $this->assertTrue(PklGuide::canAccess());

        Livewire::test(PklGuide::class)
            ->assertSuccessful()
            ->assertSet('activeTab', 'admin')
            ->assertSet('detectedRoleKey', 'admin')
            ->assertSee('Urutan Setup yang Disarankan');
    }
}
