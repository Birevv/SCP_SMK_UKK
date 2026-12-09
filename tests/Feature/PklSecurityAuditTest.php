<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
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
}
