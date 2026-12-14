<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\ClassLevel;
use App\Models\Classroom;
use App\Models\Major;
use App\Models\Role;
use App\Models\Rombel;
use App\Models\Room;
use App\Models\Schedule;
use App\Models\Subject;
use App\Models\SystemConfiguration;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ScheduleStudentsRosterTest extends TestCase
{
    use RefreshDatabase;

    public function test_schedule_students_endpoint_supports_spatie_roles_and_excludes_inactive_memberships(): void
    {
        $guruRole = Role::firstOrCreate(['name' => 'Guru', 'guard_name' => 'web']);
        $siswaRole = Role::firstOrCreate(['name' => 'Siswa', 'guard_name' => 'web']);

        $teacher = User::factory()->create(['role_id' => $guruRole->id]);
        $teacher->assignRole('Guru');

        $year = AcademicYear::create([
            'name' => '2026/2027',
            'is_active' => true,
            'start_date' => '2026-07-01',
            'end_date' => '2027-06-30',
        ]);

        SystemConfiguration::firstOrCreate([], [
            'active_cycle' => 'Putaran 1',
            'is_schedule_locked' => false,
        ]);

        $level = ClassLevel::firstOrCreate(['level' => 12, 'name' => 'XII']);
        $major = Major::firstOrCreate(['code' => 'RPL', 'name' => 'Rekayasa Perangkat Lunak']);
        $rombel = Rombel::firstOrCreate(['name' => '1', 'number' => 1]);
        $classroom = Classroom::create([
            'name' => 'XII RPL 1',
            'class_level_id' => $level->id,
            'major_id' => $major->id,
            'rombel_id' => $rombel->id,
        ]);

        // 1. Active student with Spatie role ONLY (role_id = null)
        $spatieOnlyStudent = User::factory()->create([
            'full_name' => 'Aisyah Spatie',
            'role_id' => null,
            'status' => 'Aktif',
        ]);
        $spatieOnlyStudent->assignRole('Siswa');
        $spatieOnlyStudent->classrooms()->attach($classroom->id, ['status' => 'Aktif']);

        // 2. Active legacy student (classroom_id set, no pivot row)
        $legacyStudent = User::factory()->create([
            'full_name' => 'Budi Legacy',
            'role_id' => $siswaRole->id,
            'classroom_id' => $classroom->id,
            'status' => 'Aktif',
        ]);

        // 3. Mutated student (pivot status = Mutasi) - must be excluded
        $mutatedStudent = User::factory()->create([
            'full_name' => 'Citra Mutasi',
            'role_id' => $siswaRole->id,
            'status' => 'Aktif',
        ]);
        $mutatedStudent->assignRole('Siswa');
        $mutatedStudent->classrooms()->attach($classroom->id, ['status' => 'Mutasi']);

        // 4. Graduated student (user status = Lulus) - must be excluded
        $alumniStudent = User::factory()->create([
            'full_name' => 'Dedi Lulus',
            'role_id' => $siswaRole->id,
            'status' => 'Lulus',
        ]);
        $alumniStudent->assignRole('Siswa');
        $alumniStudent->classrooms()->attach($classroom->id, ['status' => 'Aktif']);

        // 5. Homeroom teacher attached to classroom - must be excluded
        $teacher->classrooms()->attach($classroom->id, ['status' => 'Aktif']);

        $subject = Subject::create(['name' => 'Pemrograman Mobile', 'code' => 'PM']);
        $room = Room::create(['name' => 'Lab RPL', 'code' => 'LAB-RPL']);

        $schedule = Schedule::create([
            'academic_year_id' => $year->id,
            'teacher_id' => $teacher->id,
            'classroom_id' => $classroom->id,
            'subject_id' => $subject->id,
            'room_id' => $room->id,
            'day_of_week' => 'Senin',
            'start_time' => '07:15',
            'end_time' => '08:35',
            'start_session' => 1,
            'end_session' => 2,
            'cycle_type' => 'Putaran 1',
        ]);

        Sanctum::actingAs($teacher);

        $response = $this->getJson("/api/teacher/schedules/{$schedule->id}/students");

        $response->assertOk();
        $returnedNames = collect($response->json('data.students'))->pluck('full_name')->all();

        $this->assertSame(['Aisyah Spatie', 'Budi Legacy'], $returnedNames);
    }
}
