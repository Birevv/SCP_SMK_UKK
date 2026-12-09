<?php

namespace App\Http\Controllers;

use App\Models\PklJournal;
use App\Models\User;
use App\Services\PklService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Illuminate\View\View;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PklJournalExportController extends Controller
{
    /**
     * PKL-01: Export Jurnal PKL Bulanan versi Siap Cetak / Simpan PDF.
     */
    public function printMonthly(Request $request): View
    {
        $payload = $this->resolveMonthlyExportData($request);

        return view('print.pkl-journal-monthly-print', $payload);
    }

    /**
     * PKL-01: Export Jurnal PKL Bulanan versi Excel (.xlsx).
     */
    public function exportMonthlyExcel(Request $request): StreamedResponse
    {
        $payload = $this->resolveMonthlyExportData($request);

        /** @var User $student */
        $student = $payload['student'];
        $monthLabel = $payload['monthLabel'];
        $journals = $payload['journals'];
        $summary = $payload['summary'];
        $placement = $payload['placement'];

        $spreadsheet = new Spreadsheet;
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Jurnal PKL Bulanan');

        $sheet->mergeCells('A1:G1');
        $sheet->setCellValue('A1', 'LAPORAN JURNAL KEGIATAN PKL BULANAN — SMK NEGERI 1 BANTUL');
        $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(13);
        $sheet->getStyle('A1')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

        $sheet->setCellValue('A3', 'Nama Siswa');
        $sheet->setCellValueExplicit('B3', ': '.$this->sanitizeSpreadsheetValue($student->full_name), DataType::TYPE_STRING);
        $sheet->setCellValue('E3', 'Periode Bulan');
        $sheet->setCellValueExplicit('F3', ': '.$monthLabel, DataType::TYPE_STRING);

        $sheet->setCellValue('A4', 'Kelas');
        $sheet->setCellValueExplicit('B4', ': '.$this->sanitizeSpreadsheetValue($student->classroom?->name ?? '-'), DataType::TYPE_STRING);
        $sheet->setCellValue('E4', 'Instansi / DUDI');
        $sheet->setCellValueExplicit('F4', ': '.$this->sanitizeSpreadsheetValue($placement?->dudi?->name ?? $journals->first()?->resolved_workplace_name ?? '-'), DataType::TYPE_STRING);

        $sheet->setCellValue('A5', 'Guru Pembimbing');
        $sheet->setCellValueExplicit('B5', ': '.$this->sanitizeSpreadsheetValue($placement?->supervisorTeacher?->full_name ?? '-'), DataType::TYPE_STRING);
        $sheet->setCellValue('E5', 'Rekap Hadir/Sakit/Izin');
        $sheet->setCellValueExplicit('F5', ": {$summary['hadir']} / {$summary['sakit']} / {$summary['izin']} (Total: {$summary['total']})", DataType::TYPE_STRING);

        $headers = ['No', 'Tanggal', 'Status', 'Mode Kerja', 'Instansi / DUDI', 'Uraian Kegiatan', 'Catatan'];
        $headerRow = 7;
        foreach ($headers as $colIdx => $label) {
            $colLetter = chr(65 + $colIdx);
            $sheet->setCellValue("{$colLetter}{$headerRow}", $label);
        }

        $sheet->getStyle("A{$headerRow}:G{$headerRow}")->applyFromArray([
            'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '1D4ED8']],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER],
        ]);

        $row = $headerRow + 1;
        foreach ($journals as $i => $journal) {
            $sheet->setCellValue("A{$row}", $i + 1);
            $sheet->setCellValueExplicit("B{$row}", $journal->date?->locale('id')->translatedFormat('d M Y') ?? '-', DataType::TYPE_STRING);
            $sheet->setCellValueExplicit("C{$row}", $this->sanitizeSpreadsheetValue($journal->status), DataType::TYPE_STRING);
            $sheet->setCellValueExplicit("D{$row}", $this->sanitizeSpreadsheetValue($journal->work_mode ?? '-'), DataType::TYPE_STRING);
            $sheet->setCellValueExplicit("E{$row}", $this->sanitizeSpreadsheetValue($journal->resolved_workplace_name ?? '-'), DataType::TYPE_STRING);
            $sheet->setCellValueExplicit("F{$row}", $this->sanitizeSpreadsheetValue($journal->activity_description), DataType::TYPE_STRING);
            $sheet->setCellValueExplicit("G{$row}", $this->sanitizeSpreadsheetValue($journal->notes ?? '-'), DataType::TYPE_STRING);
            $row++;
        }

        $lastDataRow = max($headerRow, $row - 1);
        $sheet->getStyle("A{$headerRow}:G{$lastDataRow}")->applyFromArray([
            'borders' => [
                'allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => 'CBD5E1']],
            ],
        ]);

        // Blok tanda tangan
        $sigRow = $lastDataRow + 3;
        $sheet->setCellValue("B{$sigRow}", 'Guru Pembimbing Sekolah,');
        $sheet->setCellValue("F{$sigRow}", 'Pembimbing Industri,');
        $sheet->setCellValueExplicit('B'.($sigRow + 4), $this->sanitizeSpreadsheetValue($placement?->supervisorTeacher?->full_name ?? '.................................'), DataType::TYPE_STRING);
        $sheet->setCellValueExplicit('F'.($sigRow + 4), $this->sanitizeSpreadsheetValue($placement?->dudi?->contact_person ?? '.................................'), DataType::TYPE_STRING);

        foreach (['A' => 6, 'B' => 16, 'C' => 12, 'D' => 12, 'E' => 26, 'F' => 45, 'G' => 25] as $col => $width) {
            $sheet->getColumnDimension($col)->setWidth($width);
        }

        $fileName = 'Jurnal_PKL_'.Str::slug($student->full_name, '_').'_'.Str::slug($monthLabel, '_').'.xlsx';

        return response()->streamDownload(function () use ($spreadsheet): void {
            $writer = new Xlsx($spreadsheet);
            $writer->save('php://output');
        }, $fileName, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    /**
     * PKL-18: Download Template Laporan Akhir PKL Resmi (Format .doc siap edit di MS Word)
     * dengan auto-fill biodata siswa & DUDI aktif.
     */
    public function downloadReportTemplate(): Response
    {
        /** @var User|null $user */
        $user = Auth::user();
        if (! $user) {
            abort(403);
        }

        $isStudent = $user->hasRole('Siswa') || $user->role?->name === 'Siswa';
        $placement = $isStudent
            ? $user->activePklPlacement()->with(['dudi', 'supervisorTeacher', 'academicYear'])->first()
            : null;

        $studentName = $isStudent ? $user->full_name : '[Nama Lengkap Siswa]';
        $studentNis = $isStudent ? ($user->identity_number ?? $user->username) : '[NIS / NISN]';
        $classroomName = $isStudent ? ($user->classroom?->name ?? '[Kelas]') : '[Kelas / Jurusan]';
        $majorName = $isStudent ? ($user->classroom?->major?->name ?? 'Rekayasa Perangkat Lunak') : '[Kompetensi Keahlian]';
        $dudiName = $placement?->dudi?->name ?? '[Nama Instansi / DUDI]';
        $dudiAddress = $placement?->dudi?->address ?? '[Alamat Lengkap DUDI]';
        $supervisorName = $placement?->supervisorTeacher?->full_name ?? '[Nama Guru Pembimbing]';
        $mentorName = $placement?->dudi?->contact_person ?? '[Nama Pembimbing Industri]';
        $academicYearName = $placement?->academicYear?->name ?? '2026/2027';

        $html = view('print.pkl-report-template-doc', [
            'studentName' => $studentName,
            'studentNis' => $studentNis,
            'classroomName' => $classroomName,
            'majorName' => $majorName,
            'dudiName' => $dudiName,
            'dudiAddress' => $dudiAddress,
            'supervisorName' => $supervisorName,
            'mentorName' => $mentorName,
            'academicYearName' => $academicYearName,
        ])->render();

        $fileName = $isStudent
            ? 'Template_Laporan_PKL_'.Str::slug($user->full_name, '_').'.doc'
            : 'Template_Laporan_PKL_SMKN1_Bantul.doc';

        return response($html, 200, [
            'Content-Type' => 'application/msword; charset=UTF-8',
            'Content-Disposition' => "attachment; filename=\"{$fileName}\"",
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    protected function resolveMonthlyExportData(Request $request): array
    {
        /** @var User|null $authUser */
        $authUser = Auth::user();
        if (! $authUser) {
            abort(403);
        }

        $month = max(1, min(12, (int) $request->query('month', now('Asia/Jakarta')->month)));
        $year = max(2020, min(2100, (int) $request->query('year', now('Asia/Jakarta')->year)));

        $isStudent = $authUser->hasRole('Siswa') || $authUser->role?->name === 'Siswa';
        $studentId = $isStudent
            ? $authUser->id
            : (int) $request->query('student_id', 0);

        if ($studentId <= 0) {
            abort(422, 'Parameter siswa wajib dipilih untuk export jurnal bulanan.');
        }

        $student = User::with(['classroom.major', 'activePklPlacement.dudi', 'activePklPlacement.supervisorTeacher'])
            ->findOrFail($studentId);

        // Otorisasi akses per role
        $isAdmin = $authUser->hasAnyRole(['Super Admin', 'Waka Kurikulum'])
            || in_array($authUser->role?->name, ['Super Admin', 'Waka Kurikulum'], true);

        if (! $isAdmin && ! $isStudent) {
            $allowed = false;

            if ($authUser->isIndustryMentor()) {
                $dudiIds = $authUser->getManagedDudiIds();
                $allowed = ! empty($dudiIds)
                    && $student->pklPlacements()
                        ->whereIn('dudi_id', $dudiIds)
                        ->where('status', '!=', 'Dibatalkan')
                        ->exists();
            }

            if (! $allowed && $authUser->isPklSupervisor()) {
                $allowed = $student->pklPlacements()
                    ->where('supervisor_teacher_id', $authUser->id)
                    ->where('status', '!=', 'Dibatalkan')
                    ->exists();
            }

            if (! $allowed && ($authUser->hasRole('Wali Kelas') || $authUser->role?->name === 'Wali Kelas')) {
                $classroomIds = $authUser->classrooms()->pluck('classrooms.id')->all();
                if ($authUser->classroom_id) {
                    $classroomIds[] = $authUser->classroom_id;
                }
                $allowed = in_array($student->classroom_id, $classroomIds, true);
            }

            if (! $allowed) {
                abort(403, 'Anda tidak memiliki izin untuk mengunduh jurnal siswa ini.');
            }
        }

        $journalsQuery = PklJournal::with(['dudi', 'placement'])
            ->where('student_id', $student->id)
            ->whereMonth('date', $month)
            ->whereYear('date', $year)
            ->orderBy('date');

        if (! $isAdmin && ! $isStudent && $authUser->isIndustryMentor()) {
            $dudiIds = $authUser->getManagedDudiIds();
            $journalsQuery->where(function ($q) use ($dudiIds): void {
                $q->whereIn('dudi_id', $dudiIds)
                    ->orWhereNull('dudi_id');
            });
        }

        $journals = $journalsQuery->get();

        $monthStart = Carbon::create($year, $month, 1, 0, 0, 0, 'Asia/Jakarta')->startOfDay();
        $monthEnd = $monthStart->copy()->endOfMonth()->startOfDay();

        $syncedAttendance = app(PklService::class)->resolveAttendanceSummaryForPlacement(
            $student->activePklPlacement,
            $monthStart,
            $monthEnd,
            $student,
            true
        );

        $summary = [
            'hadir' => $syncedAttendance['hadir'],
            'sakit' => $syncedAttendance['sakit'],
            'izin' => $syncedAttendance['izin'],
            'alpa' => $syncedAttendance['alpa'],
            'wfo' => $journals->where('work_mode', 'WFO')->count(),
            'wfa' => $journals->where('work_mode', 'WFA')->count(),
            'wfc' => $journals->where('work_mode', 'WFC')->count(),
            'wfh' => $journals->where('work_mode', 'WFH')->count(),
            'total' => $journals->count(),
            'leave_synced_days' => $syncedAttendance['leave_synced_days'],
        ];

        $monthLabel = Carbon::create($year, $month, 1)->locale('id')->translatedFormat('F Y');

        return [
            'student' => $student,
            'placement' => $student->activePklPlacement,
            'journals' => $journals,
            'summary' => $summary,
            'month' => $month,
            'year' => $year,
            'monthLabel' => $monthLabel,
        ];
    }

    /**
     * Mencegah Excel Formula Injection (CSV/XLSX Injection) dengan menetralkan karakter awalan rumus.
     */
    protected function sanitizeSpreadsheetValue(?string $value): string
    {
        $text = (string) ($value ?? '');
        $trimmed = ltrim($text);

        if ($trimmed === '' || $trimmed === '-') {
            return $text;
        }

        if (preg_match('/^[=+\-@\t\r]/', $trimmed) === 1) {
            return "'".$text;
        }

        return $text;
    }
}
