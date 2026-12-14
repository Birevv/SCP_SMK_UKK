<?php

namespace Tests\Feature;

use App\Filament\Pages\JournalHistory;
use App\Filament\Pages\Widgets\JournalHistoryOverview;
use App\Filament\Resources\Journals\Pages\ListJournals;
use App\Filament\Resources\LeaveRequests\Pages\ListLeaveRequests;
use App\Filament\Resources\PklJournals\Pages\ListPklJournals;
use App\Filament\Widgets\DudiStatsWidget;
use App\Filament\Widgets\HomeroomStatsWidget;
use App\Filament\Widgets\StatsOverviewWidget;
use App\Filament\Widgets\TeacherScheduleWidget;
use App\Filament\Widgets\TeacherStatsWidget;
use App\Models\AcademicYear;
use App\Models\ClassLevel;
use App\Models\Classroom;
use App\Models\Journal;
use App\Models\Major;
use App\Models\Role;
use App\Models\Rombel;
use App\Models\Room;
use App\Models\Schedule;
use App\Models\Subject;
use App\Models\SystemConfiguration;
use App\Models\User;
use Carbon\Carbon;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use ReflectionProperty;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class DashboardRealtimePollingTest extends TestCase
{
    use RefreshDatabase;

    public function test_stats_overview_widgets_configure_15s_polling(): void
    {
        $widgetClasses = [
            TeacherStatsWidget::class,
            HomeroomStatsWidget::class,
            StatsOverviewWidget::class,
            JournalHistoryOverview::class,
            DudiStatsWidget::class,
        ];

        foreach ($widgetClasses as $widgetClass) {
            $reflection = new ReflectionProperty($widgetClass, 'pollingInterval');
            $reflection->setAccessible(true);

            $this->assertSame(
                '15s',
                $reflection->getValue(new $widgetClass),
                "{$widgetClass} should define 15s polling interval."
            );
        }
    }

    public function test_custom_blade_widgets_include_wire_poll_15s(): void
    {
        $bladeFiles = [
            resource_path('views/filament/widgets/teacher-schedule-widget.blade.php'),
            resource_path('views/filament/widgets/homeroom-schedule-widget.blade.php'),
            resource_path('views/filament/widgets/unfilled-journal-alert-widget.blade.php'),
            resource_path('views/filament/widgets/unfilled-pkl-journal-alert-widget.blade.php'),
            resource_path('views/filament/widgets/student-attendance-widget.blade.php'),
            resource_path('views/filament/widgets/dudi-students-widget.blade.php'),
        ];

        foreach ($bladeFiles as $file) {
            $contents = file_get_contents($file);
            $this->assertNotFalse($contents);
            $this->assertStringContainsString(
                'wire:poll.15s',
                $contents,
                basename($file).' should include wire:poll.15s.'
            );
        }
    }

    public function test_filament_tables_configure_15s_polling(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $adminRole = Role::firstOrCreate(['name' => 'Super Admin', 'guard_name' => 'web']);
        $admin = User::factory()->create(['role_id' => $adminRole->id]);
        $admin->assignRole('Super Admin');

        foreach (['View:JournalHistory', 'ViewAny:Journal', 'ViewAny:PklJournal', 'ViewAny:LeaveRequest'] as $perm) {
            Permission::firstOrCreate(['name' => $perm, 'guard_name' => 'web']);
            $admin->givePermissionTo($perm);
        }

        $pages = [
            ListJournals::class,
            JournalHistory::class,
            ListPklJournals::class,
            ListLeaveRequests::class,
        ];

        foreach ($pages as $pageClass) {
            $component = Livewire::actingAs($admin)->test($pageClass);
            $component->assertSuccessful();
            $this->assertSame(
                '15s',
                $component->instance()->getTable()->getPollingInterval(),
                "{$pageClass} table should have 15s polling configured."
            );
        }
    }

    public function test_teacher_schedule_widget_updates_dynamically_on_poll_refresh_after_journal_submission(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        Carbon::setTestNow(Carbon::parse('2026-12-14 08:00:00', 'Asia/Jakarta')); // Senin

        try {
            $guruRole = Role::firstOrCreate(['name' => 'Guru', 'guard_name' => 'web']);
            $teacher = User::factory()->create(['role_id' => $guruRole->id]);
            $teacher->assignRole('Guru');

            Permission::firstOrCreate(['name' => 'ViewAny:Journal', 'guard_name' => 'web']);
            Permission::firstOrCreate(['name' => 'View:Journal', 'guard_name' => 'web']);
            $teacher->givePermissionTo(['ViewAny:Journal', 'View:Journal']);

            $year = AcademicYear::firstOrCreate([
                'name' => '2026/2027',
                'is_active' => true,
                'start_date' => '2026-07-01',
                'end_date' => '2026-12-31',
            ]);

            SystemConfiguration::firstOrCreate([], [
                'active_cycle' => 'Putaran 1',
                'is_schedule_locked' => false,
            ]);

            $level10 = ClassLevel::firstOrCreate(['level' => 10, 'name' => 'X']);
            $majorRpl = Major::firstOrCreate(['code' => 'RPL', 'name' => 'Rekayasa Perangkat Lunak']);
            $rombel1 = Rombel::firstOrCreate(['name' => '1', 'number' => 1]);
            $classroom = Classroom::create([
                'name' => 'X RPL 1',
                'class_level_id' => $level10->id,
                'major_id' => $majorRpl->id,
                'rombel_id' => $rombel1->id,
            ]);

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

            $component = Livewire::actingAs($teacher)
                ->test(TeacherScheduleWidget::class)
                ->assertSuccessful()
                ->assertSeeHtml('wire:poll.15s')
                ->assertSee('Belum Diisi');

            // Simulasi input jurnal dari aplikasi mobile saat dashboard web sedang terbuka
            Journal::create([
                'schedule_id' => $schedule->id,
                'teacher_id' => $teacher->id,
                'date' => '2026-12-14',
                'teaching_material' => 'State Management Flutter',
                'notes' => 'Input dari mobile',
            ]);

            // Trigger siklus Livewire poll ($refresh) tanpa reload halaman
            $component
                ->call('$refresh')
                ->assertSee('Sudah Diisi')
                ->assertDontSee('Belum Diisi');
        } finally {
            Carbon::setTestNow();
        }
    }
}
