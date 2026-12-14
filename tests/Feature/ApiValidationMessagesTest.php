<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class ApiValidationMessagesTest extends TestCase
{
    use RefreshDatabase;

    public function test_store_leave_request_returns_specific_first_validation_error_as_message(): void
    {
        Role::firstOrCreate(['name' => 'Siswa', 'guard_name' => 'web']);

        $student = User::factory()->create([
            'status' => 'Aktif',
        ]);
        $student->assignRole('Siswa');

        Sanctum::actingAs($student);

        $today = now('Asia/Jakarta')->toDateString();
        $yesterday = now('Asia/Jakarta')->subDay()->toDateString();

        $response = $this->postJson('/api/student/leave-requests', [
            'reason_type' => 'Sakit',
            'start_date' => $today,
            'end_date' => $yesterday,
            'description' => 'Demam tinggi',
        ]);

        $response->assertStatus(422)
            ->assertJson([
                'success' => false,
                'message' => 'Tanggal selesai harus sama dengan atau setelah tanggal mulai.',
            ]);
    }

    public function test_update_profile_returns_specific_first_validation_error_as_message(): void
    {
        $user = User::factory()->create([
            'status' => 'Aktif',
            'email' => 'guru@smk.test',
            'phone' => '081234567890',
        ]);

        Sanctum::actingAs($user);

        $response = $this->putJson('/api/profile', [
            'full_name' => 'Guru Uji',
            'email' => 'bukan-email-valid',
        ]);

        $response->assertStatus(422)
            ->assertJson([
                'success' => false,
                'message' => 'Format alamat email tidak valid.',
            ]);
    }

    public function test_update_profile_without_phone_does_not_overwrite_with_dash(): void
    {
        $user = User::factory()->create([
            'status' => 'Aktif',
            'full_name' => 'Guru Lama',
            'email' => 'gurulama@smk.test',
            'phone' => null,
        ]);

        Sanctum::actingAs($user);

        $response = $this->putJson('/api/profile', [
            'full_name' => 'Guru Baru',
            'email' => 'gurubaru@smk.test',
        ]);

        $response->assertOk()
            ->assertJsonPath('success', true);

        $user->refresh();
        $this->assertSame('Guru Baru', $user->full_name);
        $this->assertSame('gurubaru@smk.test', $user->email);
        $this->assertNull($user->phone);
    }
}
