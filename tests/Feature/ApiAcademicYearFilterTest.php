<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\Classroom;
use App\Models\Role;
use App\Models\Room;
use App\Models\Schedule;
use App\Models\Subject;
use App\Models\SystemConfiguration;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ApiAcademicYearFilterTest extends TestCase
{
    use RefreshDatabase;

    private AcademicYear $inactiveYear;

    private AcademicYear $activeYear;

    private User $teacher;

    private User $student;

    private Classroom $classroom;

    private Subject $subject;

    private Room $room;

    protected function setUp(): void
    {
        parent::setUp();

        Role::firstOrCreate(['name' => 'Guru', 'guard_name' => 'web']);
        Role::firstOrCreate(['name' => 'Siswa', 'guard_name' => 'web']);

        // Create active year first, then inactive year so AcademicYearObserver does not overwrite schedules
        $this->activeYear = AcademicYear::create([
            'name' => '2026/2027 - Ganjil',
            'is_active' => true,
        ]);
        $this->inactiveYear = AcademicYear::create([
            'name' => '2025/2026 - Genap',
            'is_active' => false,
        ]);

        SystemConfiguration::query()->delete();
        SystemConfiguration::create([
            'active_cycle' => 'Putaran 1',
            'is_schedule_locked' => false,
        ]);
        SystemConfiguration::clearCache();

        $this->classroom = Classroom::create(['name' => 'XII RPL 1']);
        $this->subject = Subject::create(['name' => 'Pemrograman Web']);
        $this->room = Room::create(['name' => 'Lab RPL 1']);

        $this->teacher = User::factory()->create(['role_id' => Role::where('name', 'Guru')->first()->id]);
        $this->teacher->assignRole('Guru');

        $this->student = User::factory()->create(['role_id' => Role::where('name', 'Siswa')->first()->id]);
        $this->student->assignRole('Siswa');
        $this->student->classrooms()->attach($this->classroom->id, [
            'academic_year_id' => $this->activeYear->id,
            'status' => 'Aktif',
        ]);
    }

    public function test_teacher_dashboard_and_schedules_only_return_active_academic_year(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-14 08:00:00', 'Asia/Jakarta')); // Senin

        $oldSchedule = Schedule::create([
            'academic_year_id' => $this->inactiveYear->id,
            'teacher_id' => $this->teacher->id,
            'classroom_id' => $this->classroom->id,
            'room_id' => $this->room->id,
            'subject_id' => $this->subject->id,
            'day_of_week' => 'Senin',
            'start_time' => '07:00',
            'end_time' => '08:30',
            'cycle_type' => 'Putaran 1',
        ]);

        $activeSchedule = Schedule::create([
            'academic_year_id' => $this->activeYear->id,
            'teacher_id' => $this->teacher->id,
            'classroom_id' => $this->classroom->id,
            'room_id' => $this->room->id,
            'subject_id' => $this->subject->id,
            'day_of_week' => 'Senin',
            'start_time' => '09:00',
            'end_time' => '10:30',
            'cycle_type' => 'Putaran 1',
        ]);

        $this->actingAs($this->teacher, 'sanctum');

        $dash = $this->getJson('/api/teacher/dashboard');
        $dash->assertOk()
            ->assertJsonCount(1, 'data.today_schedules')
            ->assertJsonPath('data.today_schedules.0.id', $activeSchedule->id);

        $schedules = $this->getJson('/api/teacher/schedules');
        $schedules->assertOk()
            ->assertJsonCount(1, 'data.schedules.Senin')
            ->assertJsonPath('data.schedules.Senin.0.id', $activeSchedule->id);

        $this->assertNotEquals($oldSchedule->id, $dash->json('data.today_schedules.0.id'));

        Carbon::setTestNow();
    }

    public function test_teacher_cannot_submit_journal_for_inactive_academic_year_schedule(): void
    {
        Storage::fake('public');
        Carbon::setTestNow(Carbon::parse('2026-12-14 08:00:00', 'Asia/Jakarta')); // Senin

        $oldSchedule = Schedule::create([
            'academic_year_id' => $this->inactiveYear->id,
            'teacher_id' => $this->teacher->id,
            'classroom_id' => $this->classroom->id,
            'room_id' => $this->room->id,
            'subject_id' => $this->subject->id,
            'day_of_week' => 'Senin',
            'start_time' => '07:00',
            'end_time' => '08:30',
            'cycle_type' => 'Putaran 1',
        ]);

        $this->actingAs($this->teacher, 'sanctum');

        $response = $this->post('/api/teacher/journals', [
            'schedule_id' => $oldSchedule->id,
            'date' => '2026-12-14',
            'teaching_material' => 'Materi Lama',
            'notes' => '-',
            'activity_photo' => UploadedFile::fake()->image('kbm.jpg'),
            'attendances' => [
                ['student_id' => $this->student->id, 'status' => 'Hadir'],
            ],
        ], ['Accept' => 'application/json']);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['schedule_id']);

        Carbon::setTestNow();
    }

    public function test_store_teacher_schedule_conflict_check_ignores_inactive_academic_year(): void
    {
        Schedule::create([
            'academic_year_id' => $this->inactiveYear->id,
            'teacher_id' => $this->teacher->id,
            'classroom_id' => $this->classroom->id,
            'room_id' => $this->room->id,
            'subject_id' => $this->subject->id,
            'day_of_week' => 'Senin',
            'start_time' => '07:00',
            'end_time' => '09:00',
            'cycle_type' => 'Putaran 1',
        ]);

        $this->actingAs($this->teacher, 'sanctum');

        $response = $this->postJson('/api/teacher/schedules', [
            'day_of_week' => 'Senin',
            'start_time' => '07:00',
            'end_time' => '09:00',
            'classroom_id' => $this->classroom->id,
            'room_id' => $this->room->id,
            'subject_id' => $this->subject->id,
            'cycle_type' => 'Putaran 1',
        ]);

        $response->assertStatus(201);
        $this->assertDatabaseHas('schedules', [
            'academic_year_id' => $this->activeYear->id,
            'teacher_id' => $this->teacher->id,
            'day_of_week' => 'Senin',
        ]);
    }

    public function test_student_schedule_endpoints_only_return_active_academic_year(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-14 08:00:00', 'Asia/Jakarta')); // Senin

        Schedule::create([
            'academic_year_id' => $this->inactiveYear->id,
            'teacher_id' => $this->teacher->id,
            'classroom_id' => $this->classroom->id,
            'room_id' => $this->room->id,
            'subject_id' => $this->subject->id,
            'day_of_week' => 'Senin',
            'start_time' => '07:00',
            'end_time' => '08:30',
            'cycle_type' => 'Putaran 1',
        ]);

        $activeSchedule = Schedule::create([
            'academic_year_id' => $this->activeYear->id,
            'teacher_id' => $this->teacher->id,
            'classroom_id' => $this->classroom->id,
            'room_id' => $this->room->id,
            'subject_id' => $this->subject->id,
            'day_of_week' => 'Senin',
            'start_time' => '09:00',
            'end_time' => '10:30',
            'cycle_type' => 'Putaran 1',
        ]);

        $this->actingAs($this->student, 'sanctum');

        $this->getJson('/api/student/dashboard')
            ->assertOk()
            ->assertJsonCount(1, 'data.today_schedules')
            ->assertJsonPath('data.today_schedules.0.id', $activeSchedule->id);

        $this->getJson('/api/student/schedules')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $activeSchedule->id);

        $this->getJson('/api/student/schedules/today')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $activeSchedule->id);

        Carbon::setTestNow();
    }

    public function test_student_dashboard_returns_active_cycle_even_when_today_schedules_empty(): void
    {
        // Sabtu (tidak ada KBM -> today_schedules kosong), tapi sistem aktif Putaran 2
        Carbon::setTestNow(Carbon::parse('2026-12-19 08:00:00', 'Asia/Jakarta'));

        try {
            \App\Models\SystemConfiguration::current()->update([
                'active_cycle' => 'Putaran 2',
            ]);

            $this->actingAs($this->student, 'sanctum');

            $this->getJson('/api/student/dashboard')
                ->assertOk()
                ->assertJsonPath('data.active_cycle', 'Putaran 2')
                ->assertJsonCount(0, 'data.today_schedules');
        } finally {
            Carbon::setTestNow();
        }
    }
}
