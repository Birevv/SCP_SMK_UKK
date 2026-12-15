<?php

namespace Tests\Feature;

use App\Enums\AcademicEventCategory;
use App\Filament\Pages\PklMonitoring;
use App\Models\AcademicEvent;
use App\Filament\Resources\Dudis\Pages\EditDudi;
use App\Models\AcademicYear;
use App\Models\ClassLevel;
use App\Models\Classroom;
use App\Models\Dudi;
use App\Models\Major;
use App\Models\PklJournal;
use App\Models\PklPlacement;
use App\Models\Role;
use App\Models\Rombel;
use App\Models\User;
use App\Services\PklImportService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class PklPhase3FeaturesTest extends TestCase
{
    use LazilyRefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-12-15 10:00:00', 'Asia/Jakarta'));
        Role::firstOrCreate(['name' => 'Super Admin', 'guard_name' => 'web']);
        Role::firstOrCreate(['name' => 'Waka Kurikulum', 'guard_name' => 'web']);
        Role::firstOrCreate(['name' => 'Guru', 'guard_name' => 'web']);
        Role::firstOrCreate(['name' => 'Siswa', 'guard_name' => 'web']);
        Role::firstOrCreate(['name' => 'Pembimbing Industri', 'guard_name' => 'web']);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    protected function createUserWithRole(string $roleName, string $username, ?int $classroomId = null): User
    {
        $role = Role::where('name', $roleName)->firstOrFail();
        $user = User::factory()->create([
            'role_id' => $role->id,
            'classroom_id' => $classroomId,
            'username' => $username,
            'status' => 'Aktif',
        ]);
        $user->assignRole($roleName);

        return $user;
    }

    protected function createGradeXIIClassroom(): Classroom
    {
        $level = ClassLevel::firstOrCreate(['name' => 'XII'], ['level' => 12]);
        $major = Major::firstOrCreate(['code' => 'RPL'], ['name' => 'Rekayasa Perangkat Lunak']);
        $rombel = Rombel::firstOrCreate(['number' => 1], ['name' => '1']);

        return Classroom::create([
            'name' => 'XII RPL 1',
            'class_level_id' => $level->id,
            'major_id' => $major->id,
            'rombel_id' => $rombel->id,
        ]);
    }

    public function test_pkl_12_and_pkl_08_dedicated_pkl_import_service(): void
    {
        $year = AcademicYear::create([
            'name' => '2026/2027 - Ganjil',
            'start_date' => '2026-07-01',
            'end_date' => '2026-12-31',
            'is_active' => true,
        ]);

        $classroom = $this->createGradeXIIClassroom();
        $student = $this->createUserWithRole('Siswa', '2024001', $classroom->id);
        $guru1 = $this->createUserWithRole('Guru', 'guru_rpl_1');
        $guru2 = $this->createUserWithRole('Guru', 'guru_rpl_2');

        $csvPlacements = <<<'CSV'
nis,nama_dudi,kode_dudi,alamat_dudi,telepon_dudi,pembimbing_industri,username_guru,tanggal_mulai,tanggal_selesai,catatan
2024001,PT Teknologi Nusantara,PT-TN01,"Jl. Sudirman Bantul",081234567890,Budi Santoso,guru_rpl_1,2026-12-14,2027-04-23,Gelombang 1
9999999,PT Tidak Valid,PT-ERR,,,,guru_rpl_1,2026-12-14,2027-04-23,Siswa tidak ada
CSV;

        $tmp1 = tempnam(sys_get_temp_dir(), 'pkl_imp_').'.csv';
        file_put_contents($tmp1, $csvPlacements);

        try {
            $res = app(PklImportService::class)->importPlacements($tmp1, $year->id, true);

            $this->assertSame(1, $res['created_placements']);
            $this->assertSame(1, $res['created_dudis']);
            $this->assertCount(1, $res['generated_accounts']);
            $this->assertSame('pt_tn01', $res['generated_accounts'][0]['username']);
            $this->assertCount(1, $res['failed_rows']);

            $mentor = User::where('username', 'pt_tn01')->first();
            $this->assertNotNull($mentor);
            $this->assertTrue(Hash::check('password', $mentor->password));
            $this->assertTrue($mentor->hasRole('Pembimbing Industri'));

            $placement = PklPlacement::where('student_id', $student->id)->first();
            $this->assertNotNull($placement);
            $this->assertSame($guru1->id, $placement->supervisor_teacher_id);
        } finally {
            @unlink($tmp1);
        }

        // PKL-08: Import Guru Pembimbing & DUDI menautkan guru baru ke penempatan DUDI tersebut
        $csvDudi = <<<'CSV'
kode_dudi,nama_dudi,alamat_dudi,telepon_dudi,pembimbing_industri,username_guru
PT-TN01,PT Teknologi Nusantara,"Jl. Sudirman Bantul",081234567890,Budi Santoso,guru_rpl_2
CSV;

        $tmp2 = tempnam(sys_get_temp_dir(), 'pkl_dudi_').'.csv';
        file_put_contents($tmp2, $csvDudi);

        try {
            $res2 = app(PklImportService::class)->importSupervisorsAndDudis($tmp2, true);
            $this->assertSame(1, $res2['updated_dudis']);
            $this->assertSame(1, $res2['linked_placements']);

            $placement = PklPlacement::where('student_id', $student->id)->first();
            $this->assertSame($guru2->id, $placement->supervisor_teacher_id);
        } finally {
            @unlink($tmp2);
        }
    }

    public function test_pkl_05_supervisor_monitoring_page_scopes_and_calculates_stats(): void
    {
        $this->assertSame('Manajemen PKL', PklMonitoring::getNavigationGroup());

        $classroom = $this->createGradeXIIClassroom();
        $student1 = $this->createUserWithRole('Siswa', 'siswa_mon_1', $classroom->id);
        $student2 = $this->createUserWithRole('Siswa', 'siswa_mon_2', $classroom->id);
        $studentOther = $this->createUserWithRole('Siswa', 'siswa_mon_other', $classroom->id);

        $guru = $this->createUserWithRole('Guru', 'guru_mon_1');
        $otherGuru = $this->createUserWithRole('Guru', 'guru_mon_2');
        $dudi = Dudi::create(['name' => 'PT Monitor Jaya']);

        PklPlacement::create([
            'student_id' => $student1->id,
            'dudi_id' => $dudi->id,
            'supervisor_teacher_id' => $guru->id,
            'status' => 'Aktif',
        ]);
        PklPlacement::create([
            'student_id' => $student2->id,
            'dudi_id' => $dudi->id,
            'supervisor_teacher_id' => $guru->id,
            'status' => 'Aktif',
        ]);
        PklPlacement::create([
            'student_id' => $studentOther->id,
            'dudi_id' => $dudi->id,
            'supervisor_teacher_id' => $otherGuru->id,
            'status' => 'Aktif',
        ]);

        PklJournal::create([
            'student_id' => $student1->id,
            'classroom_id' => $classroom->id,
            'dudi_id' => $dudi->id,
            'date' => '2026-12-15',
            'status' => 'Hadir',
            'work_mode' => 'WFA',
            'workplace_name' => $dudi->name,
            'activity_description' => 'Testing API',
        ]);

        $this->actingAs($guru);
        $this->assertTrue(PklMonitoring::canAccess());

        $page = new PklMonitoring;
        $page->mount();
        $data = $page->monitoringData;

        $this->assertSame(2, $data['stats']['total']);
        $this->assertSame(1, $data['stats']['filled']);
        $this->assertSame(1, $data['stats']['unfilled']);
        $this->assertSame(50.0, $data['stats']['percentage']);
        $this->assertCount(2, $data['rows']);
    }

    public function test_pkl_02_work_modes_and_pkl_04_edit_logs_and_validation_lock(): void
    {
        $year = AcademicYear::create([
            'name' => '2026/2027 - Ganjil',
            'start_date' => '2026-07-01',
            'end_date' => '2026-12-31',
            'is_active' => true,
        ]);

        AcademicEvent::create([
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

        $classroom = $this->createGradeXIIClassroom();
        $student = $this->createUserWithRole('Siswa', 'siswa_wfh_edit', $classroom->id);
        $dudi = Dudi::create(['name' => 'PT Remote Indonesia']);
        PklPlacement::create([
            'student_id' => $student->id,
            'dudi_id' => $dudi->id,
            'academic_year_id' => $year->id,
            'status' => 'Aktif',
        ]);

        Sanctum::actingAs($student);

        // Create with WFH
        $createRes = $this->postJson('/api/student/pkl-journals', [
            'date' => '2026-12-15',
            'status' => 'Hadir',
            'work_mode' => 'WFH',
            'workplace_name' => $dudi->name,
            'activity_description' => 'Membuat rancangan database',
        ]);

        $createRes->assertCreated()
            ->assertJsonPath('data.work_mode', 'WFH')
            ->assertJsonPath('data.validation_status', 'pending')
            ->assertJsonPath('data.can_edit', true);

        $journalId = $createRes->json('data.id');

        // Edit to WFC -> logs change
        $updateRes = $this->putJson("/api/student/pkl-journals/{$journalId}", [
            'status' => 'Hadir',
            'work_mode' => 'WFC',
            'workplace_name' => $dudi->name,
            'activity_description' => 'Membuat rancangan database + ERD',
        ]);

        $updateRes->assertOk()
            ->assertJsonPath('data.work_mode', 'WFC')
            ->assertJsonPath('data.edit_logs_count', 1);

        $journal = PklJournal::findOrFail($journalId);
        $this->assertNotNull($journal->edited_at);
        $this->assertSame('WFH', $journal->edit_logs[0]['changes']['work_mode']['before']);
        $this->assertSame('WFC', $journal->edit_logs[0]['changes']['work_mode']['after']);

        // Setelah divalidasi (approved), siswa tidak boleh edit lagi
        $journal->update(['validation_status' => 'approved']);
        $this->assertFalse($student->can('update', $journal->fresh()));

        $blockedRes = $this->putJson("/api/student/pkl-journals/{$journalId}", [
            'status' => 'Hadir',
            'work_mode' => 'WFA',
            'workplace_name' => $dudi->name,
            'activity_description' => 'Coba edit setelah disetujui',
        ]);
        $blockedRes->assertStatus(422);
    }

    public function test_pkl_03_single_and_bulk_photo_downloads(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('pkl_journal_photos/test_foto_1.jpg', 'fake-jpeg-bytes-1');
        Storage::disk('public')->put('pkl_journal_photos/test_foto_2.jpg', 'fake-jpeg-bytes-2');

        $classroom = $this->createGradeXIIClassroom();
        $waka = $this->createUserWithRole('Waka Kurikulum', 'waka_dl_foto');
        $student = $this->createUserWithRole('Siswa', 'siswa_dl_foto', $classroom->id);

        $j1 = PklJournal::create([
            'student_id' => $student->id,
            'classroom_id' => $classroom->id,
            'date' => '2026-12-14',
            'status' => 'Hadir',
            'work_mode' => 'WFO',
            'workplace_name' => 'PT Foto',
            'activity_description' => 'Kegiatan 1',
            'activity_photo' => 'pkl_journal_photos/test_foto_1.jpg',
        ]);
        $j2 = PklJournal::create([
            'student_id' => $student->id,
            'classroom_id' => $classroom->id,
            'date' => '2026-12-15',
            'status' => 'Hadir',
            'work_mode' => 'WFO',
            'workplace_name' => 'PT Foto',
            'activity_description' => 'Kegiatan 2',
            'activity_photo' => 'pkl_journal_photos/test_foto_2.jpg',
        ]);

        $this->actingAs($waka);

        $singleRes = $this->get(route('pkl-journals.download-photo', $j1));
        $singleRes->assertOk();
        $this->assertStringContainsString('attachment', (string) $singleRes->headers->get('Content-Disposition'));

        $bulkRes = $this->get(route('pkl-journals.download-photos-bulk', ['ids' => "{$j1->id},{$j2->id}"]));
        $bulkRes->assertOk();
        $this->assertStringContainsString('.zip', (string) $bulkRes->headers->get('Content-Disposition'));
    }

    public function test_native_school_pemetaan_pkl_csv_with_merged_cells_multiline_and_cp_split(): void
    {
        $year = AcademicYear::create([
            'name' => '2026/2027 - Ganjil',
            'start_date' => '2026-07-01',
            'end_date' => '2026-12-31',
            'is_active' => true,
        ]);

        $classroom = $this->createGradeXIIClassroom();

        $s1 = $this->createUserWithRole('Siswa', 'imam_b', $classroom->id);
        $s1->update(['full_name' => 'Imam Budiyono']);

        $s2 = $this->createUserWithRole('Siswa', 'wildan_f', $classroom->id);
        $s2->update(['full_name' => 'Muhammad Wildan Faqih Syahputra']);

        $s3 = $this->createUserWithRole('Siswa', 'nadhif_z', $classroom->id);
        $s3->update(['full_name' => 'Nadhif Zhava Alhavis']);

        $s4 = $this->createUserWithRole('Siswa', 'esa_n', $classroom->id);
        $s4->update(['full_name' => 'Esa Nur’udzri Yunan Arifianto']);

        $guruWidodo = $this->createUserWithRole('Guru', 'widodo_guru');
        $guruWidodo->update(['full_name' => 'Widodo']);

        $guruHaris = $this->createUserWithRole('Guru', 'haris_guru');
        $guruHaris->update(['full_name' => 'Haris Budiawan, S.Kom']);

        $nativeCsv = <<<'CSV'
Kelas/Jurusan,Alamat Rumah (Domilisi),Nama Siswa,Penempatan,Posisi dari sekolah,No HP siswa,Media transportasi ke industri PKL
XII RPL 1,nitiprayan kasihan bantul,Imam Budiyono,Jogja Drumband,Utara,081390625571,"Motor pribadi
Catatan multiline"
Kelas,Nama Siswa,Penempatan,Alamat,Guru Pembimbing,CP,Undangan rakor,Mengambil Buku Jurnal
XII RPL 1,Imam Budiyono,PT Intersolusi Cipta Softindo,"Jl. Patriot Bangsa, Kasihan, Bantul","Widodo, S.Pd",Pak Drury Yudis,Sudah,
XII RPL 1,Muhammad Wildan Faqih Syahputra ,,,,+62 878-2221-1676,,
XII RPL 1,Nadhif Zhava Alhavis,,,,,,
XII RPL 2,Esa Nur’udzri Yunan Arifianto,PT. Pupuk Kujang,"Dawuan, Cikampek, Karawang",Haris Budiawan,"Admin
'+62 811-1184-6400",sudah,
CSV;

        $tmp = tempnam(sys_get_temp_dir(), 'pkl_native_').'.csv';
        file_put_contents($tmp, $nativeCsv);

        try {
            $res = app(PklImportService::class)->importPlacements($tmp, $year->id, true);

            $this->assertEmpty($res['failed_rows']);
            $this->assertSame(4, $res['created_placements']);
            $this->assertSame(0, $res['updated_placements']); // Tabel survei draft (Jogja Drumband) otomatis diabaikan
            $this->assertSame(2, $res['created_dudis']);
            $this->assertNull(Dudi::where('name', 'Jogja Drumband')->first());

            $dudiIntersolusi = Dudi::where('name', 'PT Intersolusi Cipta Softindo')->first();
            $this->assertNotNull($dudiIntersolusi);
            $this->assertSame('Pak Drury Yudis', $dudiIntersolusi->contact_person);
            $this->assertSame('+6287822211676', $dudiIntersolusi->phone);
            $this->assertSame('Jl. Patriot Bangsa, Kasihan, Bantul', $dudiIntersolusi->address);
            $this->assertNotNull($dudiIntersolusi->industry_mentor_user_id);

            // Semua 3 siswa (termasuk 2 baris sel merge kosong) masuk ke PT Intersolusi & dibimbing Widodo
            foreach ([$s1, $s2, $s3] as $st) {
                $p = PklPlacement::where('student_id', $st->id)->first();
                $this->assertNotNull($p);
                $this->assertSame($dudiIntersolusi->id, $p->dudi_id);
                $this->assertSame($guruWidodo->id, $p->supervisor_teacher_id);
            }

            // PT. Pupuk Kujang dengan CP multiline ("Admin\n'+62 811-1184-6400") & Haris Budiawan (tanpa gelar di CSV)
            $dudiKujang = Dudi::where('name', 'PT. Pupuk Kujang')->first();
            $this->assertNotNull($dudiKujang);
            $this->assertSame('Admin', $dudiKujang->contact_person);
            $this->assertSame('+6281111846400', $dudiKujang->phone);

            $p4 = PklPlacement::where('student_id', $s4->id)->first();
            $this->assertSame($dudiKujang->id, $p4->dudi_id);
            $this->assertSame($guruHaris->id, $p4->supervisor_teacher_id);
        } finally {
            @unlink($tmp);
        }
    }

    public function test_wide_format_pemetaan_pkl_with_two_supervisors_and_fuzzy_student_names(): void
    {
        $year = AcademicYear::create([
            'name' => '2026/2027 - Ganjil',
            'start_date' => '2026-07-01',
            'end_date' => '2026-12-31',
            'is_active' => true,
        ]);

        $class1 = $this->createGradeXIIClassroom();
        $level = ClassLevel::where('name', 'XII')->first();
        $major = Major::where('code', 'RPL')->first();
        $rombel2 = Rombel::firstOrCreate(['number' => 2], ['name' => '2']);
        $class2 = Classroom::create([
            'name' => 'XII RPL 2',
            'class_level_id' => $level->id,
            'major_id' => $major->id,
            'rombel_id' => $rombel2->id,
        ]);

        $stAmmar = $this->createUserWithRole('Siswa', 'ammar_1', $class1->id);
        $stAmmar->update(['full_name' => 'AMMAR FATURRAHMAN']);

        $stReno = $this->createUserWithRole('Siswa', 'reno_1', $class1->id);
        $stReno->update(['full_name' => 'RENO CAHYA HUTAMA']);

        $stBrama = $this->createUserWithRole('Siswa', 'brama_1', $class1->id);
        $stBrama->update(['full_name' => 'MUHAMMAD BRAMASENA PRASETYO']);

        $stMahendy = $this->createUserWithRole('Siswa', 'mahendy_2', $class2->id);
        $stMahendy->update(['full_name' => 'MAHENDY FARREL AL FARAUQ']);

        $guru1 = $this->createUserWithRole('Guru', 'yulita_g');
        $guru1->update(['full_name' => 'Yulita Ekawinajeng']);

        $guru2 = $this->createUserWithRole('Guru', 'rosyida_g');
        $guru2->update(['full_name' => 'Rosyida Ramadhani']);

        $wideCsv = <<<'CSV'
No.,Guru Pembimbing 1,Guru Pembimbing 2,,Nama Instansi,Alamat,Jumlah Siswa 1,Jumlah Siswa 2,Nama Siswa 1,Nama Siswa 2,Nama Siswa 3,Nama Siswa 4,Kelas 1,Kelas 2,Kelas 3,Kelas 4
,"Yulita Ekawinajeng, S.Pd","Rosyida Ramadhani, S.Pd",1,CV Creative Mu,"Sedayu, Bantul",2,2,Ammar Fathurrahman ,reno cahya hutamaa,Muhammad Bramasena Prasetyo yang,mahendy farel alfarauq,XII RPL 1,XII RPL 1,XII RPL 1,XII RPL 2
CSV;

        $tmp = tempnam(sys_get_temp_dir(), 'pkl_wide_').'.csv';
        file_put_contents($tmp, $wideCsv);

        try {
            $res = app(PklImportService::class)->importPlacements($tmp, $year->id, true);

            $this->assertEmpty($res['failed_rows']);
            $this->assertSame(1, $res['created_dudis']);
            $this->assertSame(4, $res['created_placements']);

            // 2 siswa pertama dibimbing Guru 1, 2 siswa berikutnya dibimbing Guru 2
            $this->assertSame($guru1->id, PklPlacement::where('student_id', $stAmmar->id)->value('supervisor_teacher_id'));
            $this->assertSame($guru1->id, PklPlacement::where('student_id', $stReno->id)->value('supervisor_teacher_id'));
            $this->assertSame($guru2->id, PklPlacement::where('student_id', $stBrama->id)->value('supervisor_teacher_id'));
            $this->assertSame($guru2->id, PklPlacement::where('student_id', $stMahendy->id)->value('supervisor_teacher_id'));
        } finally {
            @unlink($tmp);
        }
    }

    public function test_flexible_angkatan_27_combined_xlsx_format_with_placeholders_errors_and_total_footer(): void
    {
        $year = AcademicYear::create([
            'name' => '2026/2027 - Genap',
            'start_date' => '2027-01-01',
            'end_date' => '2027-06-30',
            'is_active' => true,
        ]);

        $class = $this->createGradeXIIClassroom();

        $s1 = $this->createUserWithRole('Siswa', 'aidia_1', $class->id);
        $s1->update(['full_name' => 'Aidia Sofi Azzahra']);

        $s2 = $this->createUserWithRole('Siswa', 'falizha_2', $class->id);
        $s2->update(['full_name' => 'Falizha Kinan Rahmatullah']);

        $s3 = $this->createUserWithRole('Siswa', 'anindita_3', $class->id);
        $s3->update(['full_name' => "Anindita Nabila Nur 'Aisyah"]);

        $s4 = $this->createUserWithRole('Siswa', 'tri_4', $class->id);
        $s4->update(['full_name' => 'Tri Niswatun Nafiah']);

        $s5 = $this->createUserWithRole('Siswa', 'tshabita_5', $class->id);
        $s5->update(['full_name' => 'Tshabita Aurielle']);

        $g1 = $this->createUserWithRole('Guru', 'mukirah_g');
        $g1->update(['full_name' => 'Mukirah']);

        $g2 = $this->createUserWithRole('Guru', 'fiani_g');
        $g2->update(['full_name' => 'Fiani Nur Aji Pangastuti']);

        $g3 = $this->createUserWithRole('Guru', 'aris_g');
        $g3->update(['full_name' => 'Aris Purwantinah']);

        $spreadsheet = new \PhpOffice\PhpSpreadsheet\Spreadsheet;
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Sheet1 (2)');

        // Row 1-2: merged title & subtitle
        $sheet->setCellValue('A1', 'Data Tempat PKL 2026-2027 (Gabungan)');
        $sheet->mergeCells('A1:J1');
        $sheet->setCellValue('A2', 'Rekapitulasi Terpadu: AKL, LPS, DKV, MP, BD, BR, RPL, dan TKJ');
        $sheet->mergeCells('A2:J2');

        // Row 3: headers (Angkatan 27 format)
        $headers = [
            'No',
            'Konsentrasi Keahlian',
            'Kelas',
            'Nama Siswa',
            'Nama Instansi / DUDI',
            'Alamat Instansi / DUDI',
            'Guru Pembimbing Sekolah',
            'Pembimbing DUDI',
            'Kontak / CP DUDI',
            'Status / Keterangan',
        ];
        $sheet->fromArray($headers, null, 'A3');

        // Data rows
        $rows = [
            [1, 'LPS', 'XII LPS', 'Aidia Sofi Azzahra', 'BMT UMY', 'Jl. Ibu Ruswo No. 41-43, Yogyakarta', 'Dra. Mukirah', '-', '-', 'FIX'],
            [2, 'DKV', 'XII DKV 1', 'Falizha Kinan Rahmatullah', 'TVMU', 'Jl. Pramuka No.5F, Yogyakarta', 'FIANI NUR AJI PANGASTUTI, S.Pd', 'Asrul Saptono, S.T., M.M.', '81288981912', 'Pembimbing Pokok'],
            [3, 'DKV', 'XI DKV 2', "Anindita Nabila Nur 'Aisyah", 'RADIO 895 JIZ FM', 'Sanggrahan Ngestiharjo, Kasihan, Bantul', 'FIANI NUR AJI PANGASTUTI, S.Pd', '-', '62 895-3166-5915 (Ahmad Setyawan)', '-'],
            [4, 'MP', 'XII MP 1', 'Tri Niswatun Nafiah', 'Direktorat Komunikasi Publik UMY', 'Jl. Ringroad Barat 63, Yogyakarta', 'Dra. Mukirah', 'Mbak Asmi', '#ERROR!', '-'],
            [5, 'BR', 'XII BR 1', 'Tshabita Aurielle', 'GRAMEDIA MALIOBORO', 'Malioboro Mall, Yogyakarta', 'ARIS PURWANTINAH S.Pd', '-', '-', '-'],
            ['TOTAL', '', 'Total Siswa:', '5 Siswa', '', '', '', '', '', ''],
        ];
        $sheet->fromArray($rows, null, 'A4');

        $tmp = tempnam(sys_get_temp_dir(), 'pkl_a27_').'.xlsx';
        $writer = new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($spreadsheet);
        $writer->save($tmp);

        try {
            $res = app(PklImportService::class)->importPlacements($tmp, $year->id, true);

            $this->assertEmpty($res['failed_rows'], 'Gagal: '.json_encode($res['failed_rows']));
            $this->assertSame(5, $res['created_placements']);
            $this->assertSame(5, $res['created_dudis']);

            // Placeholder '-' pada pembimbing lapangan diisi default 'Admin', phone tetap null
            $bmt = Dudi::where('name', 'BMT UMY')->first();
            $this->assertNotNull($bmt);
            $this->assertSame('Admin', $bmt->contact_person);
            $this->assertSame('Admin', User::find($bmt->industry_mentor_user_id)?->full_name);
            $this->assertNull($bmt->phone);
            $this->assertSame('Jl. Ibu Ruswo No. 41-43, Yogyakarta', $bmt->address);
            $this->assertSame($g1->id, PklPlacement::where('student_id', $s1->id)->value('supervisor_teacher_id'));
            $this->assertSame('FIX', PklPlacement::where('student_id', $s1->id)->value('notes'));

            // Leading-0 phone yang hilang di Excel dinormalisasi ke 08...
            $tvmu = Dudi::where('name', 'TVMU')->first();
            $this->assertNotNull($tvmu);
            $this->assertSame('Asrul Saptono, S.T., M.M.', $tvmu->contact_person);
            $this->assertSame('081288981912', $tvmu->phone);
            $this->assertSame($g2->id, PklPlacement::where('student_id', $s2->id)->value('supervisor_teacher_id'));

            // Kontak / CP DUDI berisi nomor + nama dalam kurung -> keduanya terekstrak
            $radio = Dudi::where('name', 'RADIO 895 JIZ FM')->first();
            $this->assertNotNull($radio);
            $this->assertSame('Ahmad Setyawan', $radio->contact_person);
            $this->assertSame('6289531665915', $radio->phone);

            // #ERROR! dibersihkan menjadi null
            $dkp = Dudi::where('name', 'Direktorat Komunikasi Publik UMY')->first();
            $this->assertNotNull($dkp);
            $this->assertSame('Mbak Asmi', $dkp->contact_person);
            $this->assertNull($dkp->phone);

            // Nama guru tanpa koma sebelum gelar (ARIS PURWANTINAH S.Pd) tetap cocok
            $this->assertSame($g3->id, PklPlacement::where('student_id', $s5->id)->value('supervisor_teacher_id'));
        } finally {
            @unlink($tmp);
        }
    }

    public function test_flexible_custom_header_variations_are_recognized(): void
    {
        $year = AcademicYear::create([
            'name' => '2026/2027 - Genap',
            'start_date' => '2027-01-01',
            'end_date' => '2027-06-30',
            'is_active' => true,
        ]);

        $class = $this->createGradeXIIClassroom();
        $student = $this->createUserWithRole('Siswa', 'peserta_custom_1', $class->id);
        $student->update(['full_name' => 'Budi Prakoso']);

        $guru = $this->createUserWithRole('Guru', 'guru_custom_1');
        $guru->update(['full_name' => 'Siti Rahayu']);

        $customCsv = <<<'CSV'
No,Nama Peserta Didik,Kelas / Rombel,Lokasi PKL / Mitra Industri,Alamat Mitra Industri,Nama Guru Pembimbing,Pembimbing Lapangan,No. HP / WA DUDI,Keterangan / Status
1,Budi Prakoso,XII RPL 1,PT Maju Digital Kreatif,"Jl. Bantul KM 5, Yogyakarta","Siti Rahayu, M.Pd",Pak Hendra,0813-5555-6666,Aktif Gelombang 2
CSV;

        $tmp = tempnam(sys_get_temp_dir(), 'pkl_flex_').'.csv';
        file_put_contents($tmp, $customCsv);

        try {
            $res = app(PklImportService::class)->importPlacements($tmp, $year->id, true);

            $this->assertEmpty($res['failed_rows']);
            $this->assertSame(1, $res['created_placements']);
            $this->assertSame(1, $res['created_dudis']);

            $dudi = Dudi::where('name', 'PT Maju Digital Kreatif')->first();
            $this->assertNotNull($dudi);
            $this->assertSame('Jl. Bantul KM 5, Yogyakarta', $dudi->address);
            $this->assertSame('Pak Hendra', $dudi->contact_person);
            $this->assertSame('081355556666', $dudi->phone);

            $placement = PklPlacement::where('student_id', $student->id)->first();
            $this->assertNotNull($placement);
            $this->assertSame($guru->id, $placement->supervisor_teacher_id);
            $this->assertSame('Aktif Gelombang 2', $placement->notes);
        } finally {
            @unlink($tmp);
        }
    }

    public function test_admin_can_edit_industry_mentor_username_from_edit_dudi_page(): void
    {
        $admin = $this->createUserWithRole('Super Admin', 'super_admin_dudi_edit');
        $otherUser = $this->createUserWithRole('Guru', 'existing_taken_user');

        $dudi = Dudi::create([
            'name' => 'PT Uji Username Industri',
            'contact_person' => 'Admin',
            'is_active' => true,
        ]);

        $account = app(\App\Services\DudiAccountService::class)->ensureIndustryMentorAccount($dudi);
        $mentor = $account['user'];
        $this->assertSame('pt_uji_username_industri', $mentor->username);

        $this->actingAs($admin);

        // 1. Gagal jika username sudah dipakai akun lain
        \Livewire\Livewire::test(EditDudi::class, ['record' => $dudi->getRouteKey()])
            ->assertFormSet([
                'industry_mentor_username' => 'pt_uji_username_industri',
            ])
            ->fillForm([
                'industry_mentor_username' => $otherUser->username,
            ])
            ->call('save')
            ->assertHasFormErrors(['industry_mentor_username' => 'unique']);

        $this->assertSame('pt_uji_username_industri', $mentor->fresh()->username);

        // 2. Berhasil mengubah username ke nilai baru yang unik
        \Livewire\Livewire::test(EditDudi::class, ['record' => $dudi->getRouteKey()])
            ->fillForm([
                'industry_mentor_username' => 'pt_uji_custom_01',
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame('pt_uji_custom_01', $mentor->fresh()->username);
    }

    public function test_pkl_monitoring_classroom_filter_matches_students_linked_via_user_class_pivot(): void
    {
        $year = AcademicYear::create([
            'name' => '2026/2027 - Ganjil',
            'start_date' => '2026-07-01',
            'end_date' => '2026-12-31',
            'is_active' => true,
        ]);

        $admin = $this->createUserWithRole('Super Admin', 'admin_mon_filter');
        $classroom = $this->createGradeXIIClassroom();
        $dudi = Dudi::create(['name' => 'PT Filter Pivot']);

        // Siswa tanpa users.classroom_id langsung, hanya terhubung lewat pivot user_class
        $studentPivot = $this->createUserWithRole('Siswa', 'siswa_pivot_1', null);
        $studentPivot->classrooms()->attach($classroom->id, [
            'academic_year_id' => $year->id,
            'status' => 'Aktif',
        ]);

        PklPlacement::create([
            'student_id' => $studentPivot->id,
            'dudi_id' => $dudi->id,
            'academic_year_id' => $year->id,
            'status' => 'Aktif',
        ]);

        $this->actingAs($admin);

        $page = new PklMonitoring;
        $page->mount();
        $page->classroomId = $classroom->id;

        $data = $page->monitoringData;
        $this->assertSame(1, $data['stats']['total']);
        $this->assertCount(1, $data['rows']);
        $this->assertSame($studentPivot->full_name, $data['rows'][0]['student_name']);
        $this->assertSame($classroom->name, $data['rows'][0]['classroom_name']);
    }
}
