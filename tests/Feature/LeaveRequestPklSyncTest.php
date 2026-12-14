<?php

namespace Tests\Feature;

use App\Enums\AcademicEventCategory;
use App\Filament\Pages\PklMonitoring;
use App\Models\AcademicEvent;
use App\Models\AcademicYear;
use App\Models\ClassLevel;
use App\Models\Classroom;
use App\Models\Dudi;
use App\Models\LeaveRequest;
use App\Models\PklJournal;
use App\Models\PklPlacement;
use App\Models\User;
use App\Services\PklService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class LeaveRequestPklSyncTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        PklService::clearMemoCache();
        User::clearPklMemoCache();
        parent::tearDown();
    }

    private function seedPklContext(): array
    {
        Carbon::setTestNow(Carbon::create(2026, 12, 14, 9, 0, 0, 'Asia/Jakarta'));

        Role::firstOrCreate(['name' => 'Super Admin', 'guard_name' => 'web']);
        Role::firstOrCreate(['name' => 'Siswa', 'guard_name' => 'web']);
        Role::firstOrCreate(['name' => 'Wali Kelas', 'guard_name' => 'web']);

        $year = AcademicYear::create([
            'name' => '2026/2027',
            'semester' => 'Ganjil',
            'start_date' => '2026-07-01',
            'end_date' => '2027-06-30',
            'is_active' => true,
        ]);

        $level = ClassLevel::firstOrCreate(['name' => 'XII']);
        $classroom = Classroom::create([
            'name' => 'XII RPL 1',
            'class_level_id' => $level->id,
            'grade_level' => 'XII',
            'major' => 'RPL',
        ]);

        $admin = User::factory()->create(['status' => 'Aktif']);
        $admin->assignRole('Super Admin');

        $student = User::factory()->create([
            'full_name' => 'Budi PKL',
            'status' => 'Aktif',
            'classroom_id' => $classroom->id,
        ]);
        $student->assignRole('Siswa');
        $student->classrooms()->attach($classroom->id, [
            'academic_year_id' => $year->id,
            'status' => 'Aktif',
        ]);

        $dudi = Dudi::create([
            'name' => 'BKD D.I Yogyakarta',
            'address' => 'Yogyakarta',
            'is_active' => true,
        ]);

        $event = AcademicEvent::create([
            'academic_year_id' => $year->id,
            'title' => 'Pelaksanaan PKL',
            'category' => AcademicEventCategory::PKL,
            'target_grades' => ['XII'],
            'is_holiday' => false,
            'disable_kbm' => true,
            'requires_attendance' => false,
            'start_date' => '2026-12-14',
            'end_date' => '2027-04-23',
            'is_all_day' => true,
        ]);

        $placement = PklPlacement::create([
            'student_id' => $student->id,
            'dudi_id' => $dudi->id,
            'academic_year_id' => $year->id,
            'start_date' => '2026-12-14',
            'end_date' => '2027-04-23',
            'status' => 'Aktif',
        ]);

        return compact('year', 'classroom', 'admin', 'student', 'dudi', 'event', 'placement');
    }

    public function test_pending_leave_request_immediately_syncs_to_pkl_journal_and_dashboard(): void
    {
        $ctx = $this->seedPklContext();
        /** @var User $student */
        $student = $ctx['student'];
        /** @var User $admin */
        $admin = $ctx['admin'];

        $leave = LeaveRequest::create([
            'student_id' => $student->id,
            'submitted_by' => $student->id,
            'start_date' => '2026-12-14',
            'end_date' => '2026-12-15',
            'reason_type' => 'Sakit',
            'description' => 'Demam dan flu berat',
            'attachment_photo' => 'leave_attachments/surat_dokter.jpg',
            'status' => 'Pending',
        ]);

        // 2 hari kerja PKL langsung masuk ke tabel pkl_journals
        $synced = PklJournal::where('leave_request_id', $leave->id)
            ->orderBy('date')
            ->get();

        $this->assertCount(2, $synced);
        $this->assertSame('2026-12-14', $synced[0]->date->toDateString());
        $this->assertSame('2026-12-15', $synced[1]->date->toDateString());
        $this->assertSame('Sakit', $synced[0]->status);
        $this->assertSame('pending', $synced[0]->validation_status);
        $this->assertNull($synced[0]->work_mode);
        $this->assertSame('BKD D.I Yogyakarta', $synced[0]->workplace_name);
        $this->assertSame('leave_attachments/surat_dokter.jpg', $synced[0]->activity_photo);
        $this->assertStringContainsString('Demam dan flu berat', $synced[0]->activity_description);

        // Status window PKL siswa langsung terbaca sudah terisi hari ini
        $window = app(PklService::class)->resolvePklJournalWindow($student);
        $this->assertTrue($window['has_filled_today']);

        // Dashboard PKL (PklMonitoring) langsung menampilkan Sudah Isi = 1, Status = Sakit, dan tombol Detail
        $this->actingAs($admin);
        Livewire::test(PklMonitoring::class)
            ->assertSee('Budi PKL')
            ->assertSee('Sakit')
            ->assertSee('Detail')
            ->assertDontSeeHtml('scp-pct-danger');

        $page = new PklMonitoring;
        $page->mount();
        $data = $page->monitoringData;
        $this->assertSame(1, $data['stats']['filled']);
        $this->assertSame(0, $data['stats']['unfilled']);
    }

    public function test_approving_rejecting_and_deleting_leave_request_syncs_pkl_journals(): void
    {
        $ctx = $this->seedPklContext();
        /** @var User $student */
        $student = $ctx['student'];
        /** @var User $admin */
        $admin = $ctx['admin'];

        $leave = LeaveRequest::create([
            'student_id' => $student->id,
            'submitted_by' => $student->id,
            'start_date' => '2026-12-14',
            'end_date' => '2026-12-14',
            'reason_type' => 'Izin',
            'description' => 'Acara keluarga',
            'status' => 'Pending',
        ]);

        // 1. Disetujui -> validation_status berubah ke approved
        $leave->update([
            'status' => 'Approved',
            'verified_by' => $admin->id,
        ]);

        $journal = PklJournal::where('leave_request_id', $leave->id)->firstOrFail();
        $this->assertSame('approved', $journal->validation_status);
        $this->assertSame($admin->id, $journal->validated_by);

        // 2. Ditolak -> jurnal otomatis dihapus agar tidak dianggap hadir/izin
        $leave->update([
            'status' => 'Rejected',
            'rejection_note' => 'Dokumen belum lengkap',
        ]);

        $this->assertDatabaseMissing('pkl_journals', [
            'leave_request_id' => $leave->id,
        ]);

        // 3. Ajukan ulang lalu hapus -> jurnal otomatis ikut terhapus, jurnal manual tetap aman
        PklJournal::create([
            'student_id' => $student->id,
            'classroom_id' => $ctx['classroom']->id,
            'pkl_placement_id' => $ctx['placement']->id,
            'dudi_id' => $ctx['dudi']->id,
            'date' => '2026-12-16',
            'status' => 'Hadir',
            'work_mode' => 'WFO',
            'workplace_name' => 'BKD D.I Yogyakarta',
            'activity_description' => 'Jurnal manual hadir',
        ]);

        $leave2 = LeaveRequest::create([
            'student_id' => $student->id,
            'submitted_by' => $student->id,
            'start_date' => '2026-12-15',
            'end_date' => '2026-12-15',
            'reason_type' => 'Izin',
            'description' => 'Urusan KTP',
            'status' => 'Pending',
        ]);

        $this->assertDatabaseHas('pkl_journals', ['leave_request_id' => $leave2->id]);

        $leave2->delete();

        $this->assertDatabaseMissing('pkl_journals', ['leave_request_id' => $leave2->id]);
        $this->assertDatabaseHas('pkl_journals', [
            'student_id' => $student->id,
            'activity_description' => 'Jurnal manual hadir',
        ]);
    }

    public function test_non_pkl_student_leave_request_does_not_create_pkl_journal(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 12, 14, 9, 0, 0, 'Asia/Jakarta'));
        Role::firstOrCreate(['name' => 'Siswa', 'guard_name' => 'web']);

        $level = ClassLevel::firstOrCreate(['name' => 'X']);
        $classroom = Classroom::create([
            'name' => 'X RPL 1',
            'class_level_id' => $level->id,
            'grade_level' => 'X',
            'major' => 'RPL',
        ]);

        $regularStudent = User::factory()->create([
            'status' => 'Aktif',
            'classroom_id' => $classroom->id,
        ]);
        $regularStudent->assignRole('Siswa');

        LeaveRequest::create([
            'student_id' => $regularStudent->id,
            'submitted_by' => $regularStudent->id,
            'start_date' => '2026-12-14',
            'end_date' => '2026-12-14',
            'reason_type' => 'Sakit',
            'description' => 'Sakit biasa',
            'status' => 'Pending',
        ]);

        $this->assertDatabaseCount('pkl_journals', 0);
    }

    public function test_preexisting_pending_leave_is_recognized_on_dashboard_and_backfilled_by_command(): void
    {
        $ctx = $this->seedPklContext();
        /** @var User $student */
        $student = $ctx['student'];
        /** @var User $admin */
        $admin = $ctx['admin'];

        // Simulasikan izin yang SUDAH dibuat siswa sebelum kode observer dideploy
        $legacyLeave = LeaveRequest::withoutEvents(function () use ($student): LeaveRequest {
            return LeaveRequest::create([
                'student_id' => $student->id,
                'submitted_by' => $student->id,
                'start_date' => '2026-12-14',
                'end_date' => '2026-12-14',
                'reason_type' => 'Sakit',
                'description' => 'Assalamualaikum, mohon maaf saya sakit',
                'status' => 'Pending',
            ]);
        });

        $this->assertDatabaseCount('pkl_journals', 0);

        // 1. Bahkan sebelum backfill, Dashboard PKL sudah langsung menampilkan Sakit (bukan Belum Isi)
        $this->actingAs($admin);
        Livewire::test(PklMonitoring::class)
            ->assertSee('Budi PKL')
            ->assertSee('Sakit')
            ->assertDontSeeHtml('scp-pct-danger');

        // 2. Jalankan command sinkronisasi / backfill -> otomatis masuk ke Jurnal PKL
        $this->artisan('pkl:sync-leave-requests')->assertSuccessful();

        $this->assertDatabaseHas('pkl_journals', [
            'student_id' => $student->id,
            'leave_request_id' => $legacyLeave->id,
            'status' => 'Sakit',
            'validation_status' => 'pending',
        ]);
    }
}
