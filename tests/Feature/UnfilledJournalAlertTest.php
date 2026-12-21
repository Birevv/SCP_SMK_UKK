<?php

namespace Tests\Feature;

use App\Filament\Widgets\UnfilledJournalAlertWidget;
use App\Models\AcademicYear;
use App\Models\Classroom;
use App\Models\Journal;
use App\Models\Role;
use App\Models\Room;
use App\Models\Schedule;
use App\Models\SchoolSession;
use App\Models\Subject;
use App\Models\SystemConfiguration;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class UnfilledJournalAlertTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_displays_alert_when_schedule_ended_more_than_45_minutes_ago_without_journal(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-10-21 14:00:00'));

        // 1. Setup Master Data
        $wakaRole = Role::firstOrCreate(['name' => 'Waka Kurikulum', 'guard_name' => 'web']);
        $guruRole = Role::firstOrCreate(['name' => 'Guru', 'guard_name' => 'web']);

        $waka = User::factory()->create(['role_id' => $wakaRole->id]);
        $teacher = User::factory()->create(['role_id' => $guruRole->id]);

        $classroom = Classroom::factory()->create();
        $room = Room::factory()->create();
        $academicYear = AcademicYear::create(['name' => '2025/2026', 'is_active' => true]);
        $subject = Subject::create(['name' => 'Pemrograman Web']);

        SystemConfiguration::create([
            'active_cycle' => 'Putaran 1',
            'is_schedule_locked' => false,
        ]);

        $today = match (Carbon::now()->dayOfWeekIso) {
            1 => 'Senin',
            2 => 'Selasa',
            3 => 'Rabu',
            4 => 'Kamis',
            5 => 'Jumat',
            6 => 'Sabtu',
            7 => 'Minggu',
        };

        // Buat jadwal yang baru selesai 15 menit yang lalu (<= 30 menit -> BELUM memunculkan alert sesuai TC-ALT-01)
        $recentSchedule = Schedule::create([
            'academic_year_id' => $academicYear->id,
            'teacher_id' => $teacher->id,
            'classroom_id' => $classroom->id,
            'room_id' => $room->id,
            'subject_id' => $subject->id,
            'day_of_week' => $today,
            'start_time' => Carbon::now()->subHours(2)->format('H:i:s'),
            'end_time' => Carbon::now()->subMinutes(15)->format('H:i:s'),
            'cycle_type' => 'Putaran 1',
        ]);

        $this->actingAs($teacher);

        // Alert TIDAK boleh muncul karena baru 15 menit (belum > 30 menit)
        Livewire::test(UnfilledJournalAlertWidget::class)
            ->assertDontSee('Peringatan: Jurnal Mengajar Belum Diisi!');

        // Sekarang ubah jadwal menjadi selesai 45 menit yang lalu (> 30 menit yang lalu)
        $recentSchedule->update([
            'end_time' => Carbon::now()->subMinutes(45)->format('H:i:s'),
        ]);

        // Alert HARUS muncul karena sudah > 30 menit
        Livewire::test(UnfilledJournalAlertWidget::class)
            ->assertSee('Peringatan: Jurnal Mengajar Belum Diisi!')
            ->assertSee($subject->name);

        // Guru mengisi jurnal hari ini -> Peringatan harus hilang
        Journal::create([
            'schedule_id' => $recentSchedule->id,
            'teacher_id' => $teacher->id,
            'date' => Carbon::today()->toDateString(),
            'teaching_material' => 'Materi Pemrograman Selesai Diisi',
        ]);

        Livewire::test(UnfilledJournalAlertWidget::class)
            ->assertDontSee('Peringatan: Jurnal Mengajar Belum Diisi!');

        Carbon::setTestNow();
    }

    public function test_alert_works_correctly_with_school_session_times(): void
    {
        // 1. Setup Master Data
        $guruRole = Role::firstOrCreate(['name' => 'Guru', 'guard_name' => 'web']);
        $teacher = User::factory()->create(['role_id' => $guruRole->id]);

        $classroom = Classroom::factory()->create();
        $room = Room::factory()->create();
        $academicYear = AcademicYear::create(['name' => '2025/2026', 'is_active' => true]);
        $subject = Subject::create(['name' => 'Basis Data']);

        SystemConfiguration::create([
            'active_cycle' => 'Putaran 1',
            'is_schedule_locked' => false,
        ]);

        // Seed SchoolSession default: Jumat Jam ke-8 (13:20 - 14:00)
        SchoolSession::seedDefaults();
        $jumatSession = SchoolSession::where('day_of_week', 'Jumat')
            ->where('session_number', 8)
            ->first();

        $this->assertNotNull($jumatSession);
        $this->assertEquals('13:20', substr($jumatSession->start_time, 0, 5));
        $this->assertEquals('14:00', substr($jumatSession->end_time, 0, 5));

        // Buat jadwal mengajar berdasarkan sesi Jumat jam ke-8
        $schedule = Schedule::create([
            'academic_year_id' => $academicYear->id,
            'teacher_id' => $teacher->id,
            'classroom_id' => $classroom->id,
            'room_id' => $room->id,
            'subject_id' => $subject->id,
            'day_of_week' => 'Jumat',
            'start_time' => $jumatSession->start_time,
            'end_time' => $jumatSession->end_time,
            'cycle_type' => 'Putaran 1',
        ]);

        $this->actingAs($teacher);

        // Kasus A: Hari Jumat pukul 14:20 (baru lewat 20 menit setelah jam 14:00 -> belum > 30 menit sesuai TC-ALT-01)
        // Tanggal 2026-10-23 adalah hari Jumat
        Carbon::setTestNow(Carbon::parse('2026-10-23 14:20:00'));

        Livewire::test(UnfilledJournalAlertWidget::class)
            ->assertDontSee('Peringatan: Jurnal Mengajar Belum Diisi!');

        // Kasus B: Hari Jumat pukul 14:40 (sudah lewat 40 menit setelah jam 14:00 -> sudah > 30 menit sesuai TC-ALT-01)
        Carbon::setTestNow(Carbon::parse('2026-10-23 14:40:00'));

        Livewire::test(UnfilledJournalAlertWidget::class)
            ->assertSee('Peringatan: Jurnal Mengajar Belum Diisi!')
            ->assertSee($subject->name);

        // Kasus C: Guru mengisi jurnal -> Alert langsung hilang
        Journal::create([
            'schedule_id' => $schedule->id,
            'teacher_id' => $teacher->id,
            'date' => '2026-10-23',
            'teaching_material' => 'Materi Praktik Basis Data Selesai',
        ]);

        Livewire::test(UnfilledJournalAlertWidget::class)
            ->assertDontSee('Peringatan: Jurnal Mengajar Belum Diisi!');

        Carbon::setTestNow();
    }

    public function test_no_teaching_journal_alert_or_api_pending_journals_on_saturday_and_sunday(): void
    {
        $guruRole = Role::firstOrCreate(['name' => 'Guru', 'guard_name' => 'web']);
        $teacher = User::factory()->create(['role_id' => $guruRole->id]);
        $teacher->assignRole('Guru');

        $classroom = Classroom::factory()->create();
        $room = Room::factory()->create();
        $academicYear = AcademicYear::create(['name' => '2025/2026', 'is_active' => true]);
        $subject = Subject::create(['name' => 'Pemrograman Mobile']);

        SystemConfiguration::create([
            'active_cycle' => 'Putaran 1',
            'is_schedule_locked' => false,
        ]);

        // Buat jadwal Jumat yang belum diisi jurnalnya; pada Sabtu & Minggu tidak boleh ada notifikasi isi jurnal
        Schedule::create([
            'academic_year_id' => $academicYear->id,
            'teacher_id' => $teacher->id,
            'classroom_id' => $classroom->id,
            'room_id' => $room->id,
            'subject_id' => $subject->id,
            'day_of_week' => 'Jumat',
            'start_time' => '08:00:00',
            'end_time' => '10:00:00',
            'cycle_type' => 'Putaran 1',
        ]);

        foreach ([
            '2026-10-24 14:40:00', // Sabtu
            '2026-10-25 14:40:00', // Minggu
        ] as $weekendTimestamp) {
            Carbon::setTestNow(Carbon::parse($weekendTimestamp, 'Asia/Jakarta'));

            $this->actingAs($teacher);
            Livewire::test(UnfilledJournalAlertWidget::class)
                ->assertDontSee('Peringatan: Jurnal Mengajar Belum Diisi!');

            $this->actingAs($teacher, 'sanctum');
            $this->getJson('/api/teacher/dashboard')
                ->assertStatus(200)
                ->assertJsonCount(0, 'data.today_schedules')
                ->assertJsonCount(0, 'data.pending_journals');
        }

        Carbon::setTestNow();
    }
}
