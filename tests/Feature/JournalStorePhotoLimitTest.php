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
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class JournalStorePhotoLimitTest extends TestCase
{
    use RefreshDatabase;

    private function seedScheduleForToday(): array
    {
        Carbon::setTestNow(Carbon::parse('2026-12-14 08:00:00', 'Asia/Jakarta')); // Senin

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

        $student = User::factory()->create([
            'role_id' => $siswaRole->id,
            'classroom_id' => $classroom->id,
        ]);
        $student->assignRole('Siswa');
        $student->classrooms()->attach($classroom->id, ['status' => 'Aktif']);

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

        return [$teacher, $student, $schedule];
    }

    public function test_store_journal_accepts_photo_up_to_5mb(): void
    {
        Storage::fake('public');

        try {
            [$teacher, $student, $schedule] = $this->seedScheduleForToday();
            Sanctum::actingAs($teacher);

            // 4 MB photo (previously rejected by max:3072)
            $photo = UploadedFile::fake()->image('kbm_4mb.jpg')->size(4096);

            $response = $this->post('/api/teacher/journals', [
                'schedule_id' => $schedule->id,
                'date' => '2026-12-14',
                'teaching_material' => 'Testing Upload 4 MB',
                'notes' => 'Berjalan baik',
                'activity_photo' => $photo,
                'attendances' => [
                    ['student_id' => $student->id, 'status' => 'Hadir'],
                ],
            ], ['Accept' => 'application/json']);

            $response->assertCreated();
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_store_journal_rejects_photo_over_5mb_with_clear_message(): void
    {
        Storage::fake('public');

        try {
            [$teacher, $student, $schedule] = $this->seedScheduleForToday();
            Sanctum::actingAs($teacher);

            $oversizedPhoto = UploadedFile::fake()->image('kbm_6mb.jpg')->size(5200);

            $response = $this->post('/api/teacher/journals', [
                'schedule_id' => $schedule->id,
                'date' => '2026-12-14',
                'teaching_material' => 'Testing Upload 6 MB',
                'notes' => 'Berjalan baik',
                'activity_photo' => $oversizedPhoto,
                'attendances' => [
                    ['student_id' => $student->id, 'status' => 'Hadir'],
                ],
            ], ['Accept' => 'application/json']);

            $response->assertStatus(422)
                ->assertJsonPath('message', 'Ukuran foto kegiatan maksimal 5 MB.');
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_store_journal_allows_empty_or_null_notes(): void
    {
        Storage::fake('public');

        try {
            [$teacher, $student, $schedule] = $this->seedScheduleForToday();
            Sanctum::actingAs($teacher);

            $photo = UploadedFile::fake()->image('kbm_empty_notes.jpg')->size(512);

            $response = $this->post('/api/teacher/journals', [
                'schedule_id' => $schedule->id,
                'date' => '2026-12-14',
                'teaching_material' => 'Materi Tanpa Catatan Tambahan',
                'notes' => '',
                'activity_photo' => $photo,
                'attendances' => [
                    ['student_id' => $student->id, 'status' => 'Hadir'],
                ],
            ], ['Accept' => 'application/json']);

            $response->assertCreated();
            $this->assertDatabaseHas('journals', [
                'schedule_id' => $schedule->id,
                'teaching_material' => 'Materi Tanpa Catatan Tambahan',
                'notes' => null,
            ]);
        } finally {
            Carbon::setTestNow();
        }
    }
}
