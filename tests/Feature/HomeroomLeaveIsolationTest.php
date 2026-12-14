<?php

namespace Tests\Feature;

use App\Models\ClassLevel;
use App\Models\Classroom;
use App\Models\LeaveRequest;
use App\Models\Major;
use App\Models\Role;
use App\Models\Rombel;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class HomeroomLeaveIsolationTest extends TestCase
{
    use RefreshDatabase;

    private function seedClassroomsAndLeaves(): array
    {
        $waliRole = Role::firstOrCreate(['name' => 'Wali Kelas', 'guard_name' => 'web']);
        $bkRole = Role::firstOrCreate(['name' => 'Guru BK', 'guard_name' => 'web']);
        Role::firstOrCreate(['name' => 'Siswa', 'guard_name' => 'web']);

        $level12 = ClassLevel::firstOrCreate(['level' => 12, 'name' => 'XII']);
        $majorRpl = Major::firstOrCreate(['code' => 'RPL', 'name' => 'Rekayasa Perangkat Lunak']);
        $majorTkj = Major::firstOrCreate(['code' => 'TKJ', 'name' => 'Teknik Komputer dan Jaringan']);
        $rombel1 = Rombel::firstOrCreate(['name' => '1', 'number' => 1]);
        $rombel2 = Rombel::firstOrCreate(['name' => '2', 'number' => 2]);

        $rpl1 = Classroom::create(['name' => 'XII RPL 1', 'class_level_id' => $level12->id, 'major_id' => $majorRpl->id, 'rombel_id' => $rombel1->id]);
        $rpl2 = Classroom::create(['name' => 'XII RPL 2', 'class_level_id' => $level12->id, 'major_id' => $majorRpl->id, 'rombel_id' => $rombel2->id]);
        $tkj1 = Classroom::create(['name' => 'XII TKJ 1', 'class_level_id' => $level12->id, 'major_id' => $majorTkj->id, 'rombel_id' => $rombel1->id]);

        $wali = User::factory()->create(['role_id' => $waliRole->id]);
        $wali->assignRole('Wali Kelas');
        $wali->classrooms()->attach($rpl1->id, ['status' => 'Aktif']);

        $bk = User::factory()->create(['role_id' => $bkRole->id]);
        $bk->assignRole('Guru BK');
        $bk->classrooms()->attach([
            $rpl1->id => ['status' => 'Aktif'],
            $rpl2->id => ['status' => 'Aktif'],
        ]);

        $bkUnassigned = User::factory()->create(['role_id' => $bkRole->id]);
        $bkUnassigned->assignRole('Guru BK');

        // Student in RPL 1 (Spatie-only role, role_id null)
        $studentRpl1 = User::factory()->create([
            'full_name' => 'Nadia RPL Satu',
            'identity_number' => '00810001',
            'phone' => '081234567899',
            'role_id' => null,
            'status' => 'Aktif',
        ]);
        $studentRpl1->assignRole('Siswa');
        $studentRpl1->classrooms()->attach($rpl1->id, ['status' => 'Aktif']);

        // Student in RPL 2
        $studentRpl2 = User::factory()->create([
            'full_name' => 'Raka RPL Dua',
            'identity_number' => '00810002',
            'status' => 'Aktif',
        ]);
        $studentRpl2->assignRole('Siswa');
        $studentRpl2->classrooms()->attach($rpl2->id, ['status' => 'Aktif']);

        // Student in TKJ 1 (outside BK & Wali classrooms)
        $studentTkj1 = User::factory()->create([
            'full_name' => 'Bima TKJ Satu',
            'identity_number' => '00810003',
            'status' => 'Aktif',
        ]);
        $studentTkj1->assignRole('Siswa');
        $studentTkj1->classrooms()->attach($tkj1->id, ['status' => 'Aktif']);

        $leaveRpl1 = LeaveRequest::create([
            'student_id' => $studentRpl1->id,
            'submitted_by' => $studentRpl1->id,
            'start_date' => '2026-12-14',
            'end_date' => '2026-12-14',
            'leave_time' => '09:30:00',
            'reason_type' => 'Pulang Cepat',
            'description' => 'Demam tinggi',
            'status' => 'Pending',
        ]);

        $leaveRpl2 = LeaveRequest::create([
            'student_id' => $studentRpl2->id,
            'submitted_by' => $studentRpl2->id,
            'start_date' => '2026-12-14',
            'end_date' => '2026-12-15',
            'reason_type' => 'Izin',
            'description' => 'Acara keluarga',
            'status' => 'Pending',
        ]);

        $leaveTkj1 = LeaveRequest::create([
            'student_id' => $studentTkj1->id,
            'submitted_by' => $studentTkj1->id,
            'start_date' => '2026-12-14',
            'end_date' => '2026-12-14',
            'reason_type' => 'Izin',
            'description' => 'Keperluan dinas luar',
            'status' => 'Pending',
        ]);

        return compact('wali', 'bk', 'bkUnassigned', 'leaveRpl1', 'leaveRpl2', 'leaveTkj1');
    }

    public function test_leave_request_resource_includes_student_details_and_isolates_wali_kelas(): void
    {
        $data = $this->seedClassroomsAndLeaves();
        Sanctum::actingAs($data['wali']);

        $res = $this->getJson('/api/homeroom/leave-requests');
        $res->assertOk();

        $items = $res->json('data.leave_requests.data');
        $this->assertCount(1, $items);
        $this->assertSame('Nadia RPL Satu', $items[0]['student_name']);
        $this->assertSame('00810001', $items[0]['identity_number']);
        $this->assertSame('XII RPL 1', $items[0]['classroom']);

        // Cannot view or verify student from another classroom
        $this->getJson("/api/homeroom/leave-requests/{$data['leaveRpl2']->id}")->assertForbidden();
        $this->putJson("/api/homeroom/leave-requests/{$data['leaveRpl2']->id}/verify", [
            'status' => 'Approved',
        ])->assertForbidden();
    }

    public function test_guru_bk_is_isolated_to_assigned_classrooms_on_index_show_and_verify(): void
    {
        $data = $this->seedClassroomsAndLeaves();
        Sanctum::actingAs($data['bk']);

        $res = $this->getJson('/api/homeroom/leave-requests');
        $res->assertOk();

        $names = collect($res->json('data.leave_requests.data'))
            ->pluck('student_name')
            ->sort()
            ->values()
            ->all();

        $this->assertSame(['Nadia RPL Satu', 'Raka RPL Dua'], $names);

        // Allowed for assigned class student
        $this->getJson("/api/homeroom/leave-requests/{$data['leaveRpl2']->id}")->assertOk();

        // Forbidden for unassigned class (TKJ 1)
        $this->getJson("/api/homeroom/leave-requests/{$data['leaveTkj1']->id}")->assertForbidden();
        $this->putJson("/api/homeroom/leave-requests/{$data['leaveTkj1']->id}/verify", [
            'status' => 'Approved',
        ])->assertForbidden();

        // Verify allowed on assigned class returns populated student info
        $verifyRes = $this->putJson("/api/homeroom/leave-requests/{$data['leaveRpl1']->id}/verify", [
            'status' => 'Approved',
        ]);
        $verifyRes->assertOk()
            ->assertJsonPath('data.student_name', 'Nadia RPL Satu')
            ->assertJsonPath('data.classroom', 'XII RPL 1')
            ->assertJsonPath('data.student_phone', '081234567899')
            ->assertJsonPath('data.status', 'Approved');

        // Show endpoint includes phone, leave_time, and verified_by
        $showRes = $this->getJson("/api/homeroom/leave-requests/{$data['leaveRpl1']->id}");
        $showRes->assertOk()
            ->assertJsonPath('data.student.phone', '081234567899')
            ->assertJsonPath('data.leave_info.leave_time', '09:30')
            ->assertJsonPath('data.leave_info.verified_by', $data['bk']->full_name);
    }

    public function test_school_wide_guru_bk_without_assigned_classrooms_can_access_all_leaves(): void
    {
        $data = $this->seedClassroomsAndLeaves();
        Sanctum::actingAs($data['bkUnassigned']);

        $res = $this->getJson('/api/homeroom/leave-requests');
        $res->assertOk();
        $this->assertCount(3, $res->json('data.leave_requests.data'));

        $this->getJson("/api/homeroom/leave-requests/{$data['leaveTkj1']->id}")->assertOk();
    }
}
