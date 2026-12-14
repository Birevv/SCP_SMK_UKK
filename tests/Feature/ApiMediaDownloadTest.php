<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\Classroom;
use App\Models\PklJournal;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class ApiMediaDownloadTest extends TestCase
{
    use RefreshDatabase;

    private function samplePngBytes(): string
    {
        return base64_decode(
            'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII='
        );
    }

    public function test_student_can_download_own_pkl_photo_with_cors_headers(): void
    {
        Storage::fake('public');

        Role::firstOrCreate(['name' => 'Siswa', 'guard_name' => 'web']);

        $year = AcademicYear::create([
            'name' => '2026/2027',
            'semester' => 'Ganjil',
            'is_active' => true,
        ]);

        $classroom = Classroom::create([
            'name' => 'XII RPL 1',
            'grade_level' => 'XII',
            'major' => 'RPL',
        ]);

        $student = User::factory()->create([
            'status' => 'Aktif',
            'classroom_id' => $classroom->id,
        ]);
        $student->assignRole('Siswa');

        $photoPath = 'pkl_journal_photos/pkl_realtime_test.png';
        Storage::disk('public')->put($photoPath, $this->samplePngBytes());

        PklJournal::create([
            'student_id' => $student->id,
            'classroom_id' => $classroom->id,
            'academic_year_id' => $year->id,
            'date' => '2026-12-14',
            'status' => 'Hadir',
            'work_mode' => 'WFO',
            'workplace_name' => 'PT Digital Nusantara',
            'activity_description' => 'Integrasi API mobile',
            'activity_photo' => $photoPath,
        ]);

        Sanctum::actingAs($student);

        $response = $this->withHeader('Origin', 'https://preview.example.com')
            ->get('/api/media/'.$photoPath);

        $response->assertOk();
        $response->assertHeader('Access-Control-Allow-Origin', '*');
        $response->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertStringStartsWith('image/', (string) $response->headers->get('Content-Type'));
    }

    public function test_other_student_cannot_download_someone_elses_pkl_photo(): void
    {
        Storage::fake('public');

        Role::firstOrCreate(['name' => 'Siswa', 'guard_name' => 'web']);

        $year = AcademicYear::create([
            'name' => '2026/2027',
            'semester' => 'Ganjil',
            'is_active' => true,
        ]);

        $classroom = Classroom::create([
            'name' => 'XII RPL 1',
            'grade_level' => 'XII',
            'major' => 'RPL',
        ]);

        $owner = User::factory()->create(['status' => 'Aktif', 'classroom_id' => $classroom->id]);
        $owner->assignRole('Siswa');

        $other = User::factory()->create(['status' => 'Aktif', 'classroom_id' => $classroom->id]);
        $other->assignRole('Siswa');

        $photoPath = 'pkl_journal_photos/private_owner.png';
        Storage::disk('public')->put($photoPath, $this->samplePngBytes());

        PklJournal::create([
            'student_id' => $owner->id,
            'classroom_id' => $classroom->id,
            'academic_year_id' => $year->id,
            'date' => '2026-12-14',
            'status' => 'Hadir',
            'work_mode' => 'WFO',
            'workplace_name' => 'PT Digital Nusantara',
            'activity_description' => 'Dokumentasi harian',
            'activity_photo' => $photoPath,
        ]);

        Sanctum::actingAs($other);

        $this->get('/api/media/'.$photoPath)->assertStatus(403);
    }

    public function test_disallowed_folder_and_path_traversal_are_rejected(): void
    {
        Storage::fake('public');

        Role::firstOrCreate(['name' => 'Guru', 'guard_name' => 'web']);
        $teacher = User::factory()->create(['status' => 'Aktif']);
        $teacher->assignRole('Guru');

        Sanctum::actingAs($teacher);

        $this->get('/api/media/secret_folder/test.png')->assertStatus(403);
        $this->get('/api/media/pkl_journal_photos/..%2F..%2F.env')->assertStatus(403);
    }

    public function test_unauthenticated_media_request_returns_401(): void
    {
        $this->getJson('/api/media/pkl_journal_photos/test.png')->assertStatus(401);
    }
}
