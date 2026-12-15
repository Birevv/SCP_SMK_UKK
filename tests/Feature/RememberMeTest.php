<?php

namespace Tests\Feature;

use App\Http\Middleware\EnforceWebIdleTimeout;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\PersonalAccessToken;
use Symfony\Component\HttpFoundation\Response;
use Tests\TestCase;

class RememberMeTest extends TestCase
{
    use RefreshDatabase;

    protected function createActiveStudent(string $username = 'siswa_remember'): User
    {
        $role = Role::firstOrCreate(['name' => 'Siswa', 'guard_name' => 'web']);

        $user = User::create([
            'role_id' => $role->id,
            'full_name' => 'Siswa Remember Test',
            'username' => $username,
            'identity_number' => $username,
            'password' => Hash::make('password123'),
            'status' => 'Aktif',
        ]);
        $user->assignRole($role);

        return $user;
    }

    public function test_web_idle_timeout_logs_out_non_remembered_session_but_preserves_remembered_session(): void
    {
        $user = $this->createActiveStudent('web_remember_user');
        $middleware = new EnforceWebIdleTimeout;

        // 1. Tanpa remember cookie -> sesi idle > 60 menit harus logout
        Auth::guard('web')->login($user, false);
        $session = $this->app['session']->driver();
        $session->start();
        $session->put('last_activity_at', now()->subMinutes(120)->timestamp);

        $requestWithoutRemember = Request::create('/app', 'GET');
        $requestWithoutRemember->setLaravelSession($session);

        $response1 = $middleware->handle($requestWithoutRemember, fn () => new Response('OK', 200));
        $this->assertSame(302, $response1->getStatusCode());
        $this->assertFalse(Auth::guard('web')->check());

        // 2. Dengan remember cookie -> sesi idle > 60 menit tetap dipertahankan
        Auth::guard('web')->login($user, true);
        $session2 = $this->app['session']->driver();
        $session2->start();
        $session2->put('last_activity_at', now()->subMinutes(120)->timestamp);

        $recallerName = Auth::guard('web')->getRecallerName();
        $requestWithRemember = Request::create('/app', 'GET', [], [$recallerName => 'dummy-recaller']);
        $requestWithRemember->setLaravelSession($session2);

        $response2 = $middleware->handle($requestWithRemember, fn () => new Response('OK', 200));
        $this->assertSame(200, $response2->getStatusCode());
        $this->assertTrue(Auth::guard('web')->check());
    }

    public function test_mobile_api_login_with_remember_me_survives_past_60_minutes_and_expires_after_30_days(): void
    {
        $this->createActiveStudent('mobile_remember_user');

        $loginRes = $this->postJson('/api/login', [
            'login' => 'mobile_remember_user',
            'password' => 'password123',
            'remember_me' => true,
        ]);

        $loginRes->assertOk()
            ->assertJsonPath('data.remember_me', true);

        $token = $loginRes->json('data.token');
        $this->assertNotEmpty($token);

        $tokenModel = PersonalAccessToken::findToken($token);
        $this->assertNotNull($tokenModel);
        $this->assertContains('remember', $tokenModel->abilities ?? []);
        $this->assertNotNull($tokenModel->expires_at);

        // Setelah 5 hari (jauh melewati idle_timeout & expiration 60 menit), token masih valid
        $this->travel(5)->days();
        $this->withToken($token)->getJson('/api/me')->assertOk();

        // Setelah total 31 hari (melewati 30 hari remember_expiration_days), token ditolak (401)
        $this->travel(26)->days();
        $this->app['auth']->forgetGuards();
        $this->withToken($token)->getJson('/api/me')->assertStatus(401);
    }

    public function test_mobile_api_login_without_remember_me_expires_after_idle_timeout(): void
    {
        $this->createActiveStudent('mobile_standard_user');

        $loginRes = $this->postJson('/api/login', [
            'login' => 'mobile_standard_user',
            'password' => 'password123',
            'remember_me' => false,
        ]);

        $loginRes->assertOk()
            ->assertJsonPath('data.remember_me', false);

        $token = $loginRes->json('data.token');
        $tokenModel = PersonalAccessToken::findToken($token);
        $this->assertNotNull($tokenModel);
        $this->assertNotContains('remember', $tokenModel->abilities ?? []);

        // Setelah 90 menit tidak aktif -> ditolak 401
        $this->travel(90)->minutes();
        $this->app['auth']->forgetGuards();
        $this->withToken($token)->getJson('/api/me')->assertStatus(401);
    }
}
