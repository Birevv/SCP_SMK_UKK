<?php

namespace Tests\Feature;

use App\Enums\AcademicEventCategory;
use App\Filament\Widgets\TeacherScheduleWidget;
use App\Filament\Widgets\UnfilledJournalAlertWidget;
use App\Filament\Widgets\WakaScheduleWidget;
use App\Models\AcademicEvent;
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
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Livewire\Livewire;
use Spatie\Permission\Models\Role as SpatieRole;
use Tests\TestCase;

class TeacherPklJournalExemptionTest extends TestCase
{
    use LazilyRefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        // Senin, 14 Desember 2026 pukul 14:00 WIB
        Carbon::setTestNow(Carbon::parse('2026-12-14 14:00:00', 'Asia/Jakarta'));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_teacher_teaching_pkl_class_is_exempted_from_unfilled_journal_alerts_and_statuses(): void
    {
        $wakaRole = Role::firstOrCreate(['name' => 'Waka Kurikulum']);
        $guruRole = Role::firstOrCreate(['name' => 'Guru']);
        SpatieRole::firstOrCreate(['name' => 'Waka Kurikulum', 'guard_name' => 'web']);
        SpatieRole::firstOrCreate(['name' => 'Guru', 'guard_name' => 'web']);

        $waka = User::factory()->create(['role_id' => $wakaRole->id, 'status' => 'Aktif']);
        $waka->assignRole('Waka Kurikulum');

        $teacher = User::factory()->create(['role_id' => $guruRole->id, 'status' => 'Aktif']);
        $teacher->assignRole('Guru');

        $levelXII = ClassLevel::firstOrCreate(['name' => 'XII'], ['level' => 12]);
        $levelX = ClassLevel::firstOrCreate(['name' => 'X'], ['level' => 10]);
        $major = Major::firstOrCreate(['code' => 'RPL'], ['name' => 'Rekayasa Perangkat Lunak']);
        $rombel = Rombel::firstOrCreate(['number' => 1], ['name' => '1']);

        $classXII = Classroom::create([
            'name' => 'XII RPL 1',
            'class_level_id' => $levelXII->id,
            'major_id' => $major->id,
            'rombel_id' => $rombel->id,
        ]);

        $classX = Classroom::create([
            'name' => 'X RPL 1',
            'class_level_id' => $levelX->id,
            'major_id' => $major->id,
            'rombel_id' => $rombel->id,
        ]);

        $room = Room::factory()->create();
        $academicYear = AcademicYear::create([
            'name' => '2026/2027',
            'start_date' => '2026-07-01',
            'end_date' => '2027-06-30',
            'is_active' => true,
        ]);

        SystemConfiguration::create([
            'active_cycle' => 'Putaran 1',
            'is_schedule_locked' => false,
        ]);

        AcademicEvent::create([
            'academic_year_id' => $academicYear->id,
            'title' => 'PKL Kelas XII',
            'category' => AcademicEventCategory::PKL,
            'target_grades' => ['XII'],
            'is_holiday' => false,
            'disable_kbm' => true,
            'requires_attendance' => true,
            'start_date' => '2026-12-14',
            'end_date' => '2027-04-14',
            'is_all_day' => true,
        ]);

        $subjectXII = Subject::create(['name' => 'Pemrograman Berbasis Teks']);
        $subjectX = Subject::create(['name' => 'Dasar Pemrograman']);

        $scheduleXII = Schedule::create([
            'academic_year_id' => $academicYear->id,
            'teacher_id' => $teacher->id,
            'classroom_id' => $classXII->id,
            'room_id' => $room->id,
            'subject_id' => $subjectXII->id,
            'day_of_week' => 'Senin',
            'start_time' => '08:00:00',
            'end_time' => '10:00:00',
            'cycle_type' => 'Putaran 1',
        ]);

        $scheduleX = Schedule::create([
            'academic_year_id' => $academicYear->id,
            'teacher_id' => $teacher->id,
            'classroom_id' => $classX->id,
            'room_id' => $room->id,
            'subject_id' => $subjectX->id,
            'day_of_week' => 'Senin',
            'start_time' => '10:00:00',
            'end_time' => '12:00:00',
            'cycle_type' => 'Putaran 1',
        ]);

        // 1. UnfilledJournalAlertWidget hanya menampilkan kelas X, tidak menampilkan kelas XII yang PKL
        $this->actingAs($teacher);
        Livewire::test(UnfilledJournalAlertWidget::class)
            ->assertSee($subjectX->name)
            ->assertDontSee($subjectXII->name);

        // 2. TeacherScheduleWidget menampilkan status 'Sedang PKL' dan 'Bebas Jurnal' untuk XII
        Livewire::test(TeacherScheduleWidget::class)
            ->assertSee('Sedang PKL')
            ->assertSee('Bebas Jurnal');

        // 3. WakaScheduleWidget menampilkan status 'Sedang PKL' untuk XII
        $this->actingAs($waka);
        Livewire::test(WakaScheduleWidget::class)
            ->assertSee('Sedang PKL');

        // 4. API Dashboard Guru menandai XII sebagai is_kbm_disabled & tidak memasukkannya ke pending_journals
        $this->actingAs($teacher, 'sanctum');
        $apiDash = $this->getJson('/api/teacher/dashboard');
        $apiDash->assertStatus(200);

        $todaySchedules = collect($apiDash->json('data.today_schedules'));
        $xiiItem = $todaySchedules->firstWhere('id', $scheduleXII->id);
        $this->assertTrue($xiiItem['is_kbm_disabled']);
        $this->assertSame('pkl', $xiiItem['status']);
        $this->assertSame('Sedang PKL', $xiiItem['status_label']);

        $pendingIds = collect($apiDash->json('data.pending_journals'))->pluck('schedule_id')->all();
        $this->assertNotContains($scheduleXII->id, $pendingIds);
        $this->assertContains($scheduleX->id, $pendingIds);

        // 5. Guru tidak bisa submit jurnal KBM reguler untuk kelas XII saat PKL
        $storeResp = $this->postJson('/api/teacher/journals', [
            'schedule_id' => $scheduleXII->id,
            'date' => '2026-12-14',
            'teaching_material' => 'Materi percobaan',
            'attendances' => [],
        ]);
        $storeResp->assertStatus(422);
    }
}
