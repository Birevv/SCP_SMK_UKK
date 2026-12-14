<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\Attendance;
use App\Models\ClassLevel;
use App\Models\Classroom;
use App\Models\Journal;
use App\Models\Major;
use App\Models\Role;
use App\Models\Rombel;
use App\Models\Room;
use App\Models\Schedule;
use App\Models\Subject;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class HomeroomDashboardAttendanceAccuracyTest extends TestCase
{
    use RefreshDatabase;

    public function test_homeroom_dashboard_counts_unique_students_across_multiple_subjects_and_uses_wib_date(): void
    {
        // 2026-12-13 18:30 UTC == 2026-12-14 01:30 Asia/Jakarta (Senin)
        Carbon::setTestNow(Carbon::create(2026, 12, 13, 18, 30, 0, 'UTC'));

        try {
            $waliRole = Role::firstOrCreate(['name' => 'Wali Kelas', 'guard_name' => 'web']);
            $guruRole = Role::firstOrCreate(['name' => 'Guru', 'guard_name' => 'web']);
            $siswaRole = Role::firstOrCreate(['name' => 'Siswa', 'guard_name' => 'web']);

            $year = AcademicYear::create([
                'name' => '2026/2027',
                'is_active' => true,
                'start_date' => '2026-07-01',
                'end_date' => '2027-06-30',
            ]);

            $level12 = ClassLevel::firstOrCreate(['level' => 12, 'name' => 'XII']);
            $major = Major::firstOrCreate(['code' => 'RPL', 'name' => 'Rekayasa Perangkat Lunak']);
            $rombel = Rombel::firstOrCreate(['name' => '1', 'number' => 1]);
            $classroom = Classroom::create([
                'name' => 'XII RPL 1',
                'class_level_id' => $level12->id,
                'major_id' => $major->id,
                'rombel_id' => $rombel->id,
            ]);

            $wali = User::factory()->create(['role_id' => $waliRole->id]);
            $wali->assignRole('Wali Kelas');
            $wali->classrooms()->attach($classroom->id, ['status' => 'Aktif']);

            $teacher = User::factory()->create(['role_id' => $guruRole->id]);
            $teacher->assignRole('Guru');

            // Active student 1 (Spatie-only role, role_id = null)
            $student1 = User::factory()->create(['role_id' => null, 'status' => 'Aktif']);
            $student1->assignRole('Siswa');
            $student1->classrooms()->attach($classroom->id, ['status' => 'Aktif']);

            // Active student 2
            $student2 = User::factory()->create(['role_id' => $siswaRole->id, 'status' => 'Aktif']);
            $student2->assignRole('Siswa');
            $student2->classrooms()->attach($classroom->id, ['status' => 'Aktif']);

            // Mutated student (must be excluded from total_students)
            $mutated = User::factory()->create(['role_id' => $siswaRole->id, 'status' => 'Aktif']);
            $mutated->assignRole('Siswa');
            $mutated->classrooms()->attach($classroom->id, ['status' => 'Mutasi']);

            $room = Room::create(['name' => 'Lab RPL', 'code' => 'LAB-RPL']);
            $subjects = [
                Subject::create(['name' => 'Pemrograman Web', 'code' => 'PW']),
                Subject::create(['name' => 'Basis Data', 'code' => 'BD']),
                Subject::create(['name' => 'Pemrograman Mobile', 'code' => 'PM']),
            ];

            // Create 3 journals on WIB date 2026-12-14 -> 3 attendance rows per student!
            foreach ($subjects as $idx => $subject) {
                $schedule = Schedule::create([
                    'academic_year_id' => $year->id,
                    'teacher_id' => $teacher->id,
                    'classroom_id' => $classroom->id,
                    'subject_id' => $subject->id,
                    'room_id' => $room->id,
                    'day_of_week' => 'Senin',
                    'start_time' => sprintf('0%d:15', 7 + $idx),
                    'end_time' => sprintf('0%d:00', 8 + $idx),
                    'cycle_type' => 'Putaran 1',
                ]);

                $journal = Journal::create([
                    'schedule_id' => $schedule->id,
                    'teacher_id' => $teacher->id,
                    'date' => '2026-12-14',
                    'teaching_material' => "Materi {$subject->name}",
                    'notes' => 'Baik',
                ]);

                Attendance::updateOrCreate(
                    [
                        'journal_id' => $journal->id,
                        'student_id' => $student1->id,
                    ],
                    [
                        'date' => '2026-12-14',
                        'status' => 'Hadir',
                    ]
                );
                Attendance::updateOrCreate(
                    [
                        'journal_id' => $journal->id,
                        'student_id' => $student2->id,
                    ],
                    [
                        'date' => '2026-12-14',
                        'status' => 'Sakit',
                    ]
                );
            }

            Sanctum::actingAs($wali);

            $res = $this->getJson('/api/homeroom/dashboard');
            $res->assertOk()
                ->assertJsonPath('data.attendance_today.total_students', 2)
                ->assertJsonPath('data.attendance_today.hadir', 1)
                ->assertJsonPath('data.attendance_today.sakit', 1)
                ->assertJsonPath('data.attendance_today.izin', 0)
                ->assertJsonPath('data.attendance_today.alpa', 0)
                ->assertJsonPath('data.attendance_today.percentage', 50);
        } finally {
            Carbon::setTestNow();
        }
    }
}
