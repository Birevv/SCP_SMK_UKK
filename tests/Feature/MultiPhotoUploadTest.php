<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\Classroom;
use App\Models\Dudi;
use App\Models\Journal;
use App\Models\LeaveRequest;
use App\Models\PklJournal;
use App\Models\PklMonitoringReport;
use App\Models\Role;
use App\Models\Room;
use App\Models\Schedule;
use App\Models\Subject;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class MultiPhotoUploadTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        Carbon::setTestNow(Carbon::parse('2026-12-16 09:00:00', 'Asia/Jakarta'));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_student_can_upload_up_to_5_leave_attachment_photos_and_6th_is_rejected(): void
    {
        $role = Role::firstOrCreate(['name' => 'Siswa', 'guard_name' => 'web']);
        $student = User::factory()->create(['role_id' => $role->id, 'status' => 'Aktif']);
        $student->assignRole('Siswa');
        Sanctum::actingAs($student);

        $fivePhotos = array_map(
            fn (int $i) => UploadedFile::fake()->image("doc_{$i}.jpg", 600, 400),
            range(1, 5)
        );

        $response = $this->post('/api/student/leave-requests', [
            'start_date' => '2026-12-16',
            'end_date' => '2026-12-16',
            'reason_type' => 'Sakit',
            'description' => 'Demam dengan 5 lembar bukti',
            'attachment_photos' => $fivePhotos,
        ], ['Accept' => 'application/json']);

        $response->assertCreated()
            ->assertJsonPath('success', true)
            ->assertJsonCount(5, 'data.attachment_urls')
            ->assertJsonCount(5, 'data.attachment_photos');

        $leave = LeaveRequest::first();
        $this->assertNotNull($leave);
        $this->assertCount(5, $leave->getAllPhotoPaths());
        $this->assertEquals($leave->getAllPhotoPaths()[0], $leave->attachment_photo);

        // Verify MediaController authorizes the 5th photo (not just the 1st)
        $fifthPath = $leave->getAllPhotoPaths()[4];
        $this->get('/api/media/'.$fifthPath)->assertOk();

        // Uploading 6 photos must be rejected with 422
        $sixPhotos = array_map(
            fn (int $i) => UploadedFile::fake()->image("extra_{$i}.jpg", 600, 400),
            range(1, 6)
        );

        $this->post('/api/student/leave-requests', [
            'start_date' => '2026-12-16',
            'end_date' => '2026-12-16',
            'reason_type' => 'Izin',
            'description' => 'Terlalu banyak foto',
            'attachment_photos' => $sixPhotos,
        ], ['Accept' => 'application/json'])->assertUnprocessable();
    }

    public function test_teacher_can_upload_up_to_5_journal_photos_and_6th_is_rejected(): void
    {
        $guruRole = Role::firstOrCreate(['name' => 'Guru', 'guard_name' => 'web']);
        $siswaRole = Role::firstOrCreate(['name' => 'Siswa', 'guard_name' => 'web']);

        $teacher = User::factory()->create(['role_id' => $guruRole->id, 'status' => 'Aktif']);
        $teacher->assignRole('Guru');

        $classroom = Classroom::factory()->create();
        $student = User::factory()->create([
            'role_id' => $siswaRole->id,
            'classroom_id' => $classroom->id,
            'status' => 'Aktif',
        ]);
        $student->assignRole('Siswa');

        $year = AcademicYear::create(['name' => '2026/2027', 'is_active' => true]);
        $room = Room::factory()->create();
        $subject = Subject::create(['name' => 'Pemrograman Mobile']);

        $schedule = Schedule::create([
            'academic_year_id' => $year->id,
            'teacher_id' => $teacher->id,
            'classroom_id' => $classroom->id,
            'room_id' => $room->id,
            'subject_id' => $subject->id,
            'day_of_week' => Schedule::indonesianDayName(Carbon::today('Asia/Jakarta')),
            'start_time' => '07:00:00',
            'end_time' => '09:00:00',
            'cycle_type' => 'Putaran 1',
        ]);

        Sanctum::actingAs($teacher);

        $sixPhotos = array_map(
            fn (int $i) => UploadedFile::fake()->image("kbm_over_{$i}.jpg", 600, 400),
            range(1, 6)
        );

        $this->post('/api/teacher/journals', [
            'schedule_id' => $schedule->id,
            'date' => '2026-12-16',
            'teaching_material' => 'Materi Multi Foto',
            'notes' => 'Catatan',
            'activity_photos' => $sixPhotos,
            'attendances' => [
                ['student_id' => $student->id, 'status' => 'Hadir'],
            ],
        ], ['Accept' => 'application/json'])->assertUnprocessable();

        $threePhotos = array_map(
            fn (int $i) => UploadedFile::fake()->image("kbm_{$i}.jpg", 600, 400),
            range(1, 3)
        );

        $response = $this->post('/api/teacher/journals', [
            'schedule_id' => $schedule->id,
            'date' => '2026-12-16',
            'teaching_material' => 'Materi Multi Foto',
            'notes' => 'Catatan',
            'activity_photos' => $threePhotos,
            'attendances' => [
                ['student_id' => $student->id, 'status' => 'Hadir'],
            ],
        ], ['Accept' => 'application/json']);

        $response->assertCreated()
            ->assertJsonPath('success', true)
            ->assertJsonCount(3, 'data.activity_photo_urls')
            ->assertJsonCount(3, 'data.activity_photos');

        $journal = Journal::first();
        $this->assertNotNull($journal);
        $this->assertCount(3, $journal->getAllPhotoPaths());
        foreach ($journal->getAllPhotoPaths() as $path) {
            Storage::disk('public')->assertExists($path);
        }
    }

    public function test_pkl_monitoring_report_stores_multiple_photos_and_cleans_all_on_delete(): void
    {
        $guruRole = Role::firstOrCreate(['name' => 'Guru', 'guard_name' => 'web']);
        $teacher = User::factory()->create(['role_id' => $guruRole->id, 'status' => 'Aktif']);
        $year = AcademicYear::create(['name' => '2026/2027', 'is_active' => true]);
        $dudi = Dudi::create(['name' => 'PT Solusi Digital', 'is_active' => true]);

        $paths = [
            'pkl_monitoring_photos/m1.jpg',
            'pkl_monitoring_photos/m2.jpg',
            'pkl_monitoring_photos/m3.jpg',
        ];
        foreach ($paths as $p) {
            Storage::disk('public')->put($p, 'fake-image-bytes');
        }

        $report = PklMonitoringReport::create([
            'teacher_id' => $teacher->id,
            'dudi_id' => $dudi->id,
            'academic_year_id' => $year->id,
            'date' => '2026-12-16',
            'stage' => 'Monitoring 1',
            'notes' => 'Kunjungan lancar',
            'activity_photos' => $paths,
        ]);

        $this->assertEquals($paths[0], $report->activity_photo);
        $this->assertCount(3, $report->getAllPhotoPaths());

        $report->delete();

        foreach ($paths as $p) {
            Storage::disk('public')->assertMissing($p);
        }
    }
}
