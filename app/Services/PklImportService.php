<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\AcademicYear;
use App\Models\Dudi;
use App\Models\PklPlacement;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;

class PklImportService
{
    /** @var Collection<int, User>|null */
    protected ?Collection $cachedStudents = null;

    /** @var Collection<int, User>|null */
    protected ?Collection $cachedTeachers = null;

    public function __construct(
        protected DudiAccountService $dudiAccountService
    ) {}

    /**
     * Import terpadu (Single Import): Master DUDI + Akun Pembimbing Industri + Guru Pembimbing + Penempatan PKL.
     * Mendukung secara native:
     * 1. Format Wide (1 baris = 1 Instansi dengan Nama Siswa 1..N, Kelas 1..N, Guru Pembimbing 1 & 2)
     * 2. Format Vertikal (1 baris = 1 Siswa dengan Penempatan/Nama DUDI, termasuk sel merge vertikal)
     * 3. Multi-sheet Excel (.xlsx/.xls) & CSV dengan sel multiline bertanda kutip
     * 4. Pencocokan nama siswa & guru toleran typo (fuzzy matching berbasis kelas & gelar)
     *
     * @return array{
     *     created_placements: int,
     *     updated_placements: int,
     *     created_dudis: int,
     *     updated_dudis: int,
     *     generated_accounts: array<int, array{dudi_name: string, username: string, password: string}>,
     *     warnings: array<int, array{row: int, reason: string}>,
     *     failed_rows: array<int, array{row: int, reason: string}>
     * }
     */
    public function importPlacements(
        string $filePath,
        ?int $academicYearId = null,
        bool $autoGenerateIndustryAccounts = true
    ): array {
        $this->cachedStudents = null;
        $this->cachedTeachers = null;

        $rows = $this->readNativeTabularRows($filePath);
        $resolvedYearId = $academicYearId ?? AcademicYear::getActiveId();

        $summary = [
            'created_placements' => 0,
            'updated_placements' => 0,
            'created_dudis' => 0,
            'updated_dudis' => 0,
            'generated_accounts' => [],
            'warnings' => [],
            'failed_rows' => [],
        ];

        if (empty($rows)) {
            $summary['failed_rows'][] = ['row' => 1, 'reason' => 'File kosong atau header tidak valid.'];

            return $summary;
        }

        // Ekspansi baris format Wide (Nama Siswa 1..N, Kelas 1..N, Guru Pembimbing 1 & 2) ke item standar
        $expandedEntries = $this->expandWideRows($rows);

        DB::transaction(function () use ($expandedEntries, $resolvedYearId, $autoGenerateIndustryAccounts, &$summary): void {
            $carrySectionId = null;
            $carryDudiName = null;
            $carryDudiCode = null;
            $carryDudiAddress = null;
            $carryTeacherKey = null;
            $carryContactPerson = null;
            $carryDudiPhone = null;
            /** @var Dudi|null $lastDudi */
            $lastDudi = null;
            $countedDudiIds = [];

            foreach ($expandedEntries as $rowEntry) {
                $rowNum = $rowEntry['row_number'];
                $sectionId = $rowEntry['section_id'];
                $data = $rowEntry['data'];
                $isWideRow = (bool) ($rowEntry['is_wide'] ?? false);

                if ($carrySectionId !== $sectionId) {
                    $carrySectionId = $sectionId;
                    $carryDudiName = null;
                    $carryDudiCode = null;
                    $carryDudiAddress = null;
                    $carryTeacherKey = null;
                    $carryContactPerson = null;
                    $carryDudiPhone = null;
                    $lastDudi = null;
                }

                $studentKey = $this->resolveField($data, 'student');
                $className = $this->resolveField($data, 'classroom');
                $rawDudiName = $this->resolveField($data, 'dudi_name');
                $rawDudiCode = $this->resolveField($data, 'dudi_code');
                $rawDudiAddress = $this->resolveField($data, 'dudi_address');
                $rawDudiPhone = $this->resolveField($data, 'dudi_phone');
                $rawContactPerson = $this->resolveField($data, 'contact_person');
                $rawTeacherKey = $this->resolveField($data, 'teacher');
                $startDateRaw = $this->resolveField($data, 'start_date');
                $endDateRaw = $this->resolveField($data, 'end_date');
                $notes = $this->resolveField($data, 'notes');

                if ($rawDudiName !== null) {
                    $rawDudiName = $this->normalizeMultilineText($rawDudiName, ' / ');
                }
                if ($rawDudiAddress !== null) {
                    $rawDudiAddress = $this->normalizeMultilineText($rawDudiAddress, ', ');
                }

                [$parsedCpName, $parsedCpPhone] = $this->splitContactAndPhone($rawContactPerson);
                if (! $rawDudiPhone && $parsedCpPhone) {
                    $rawDudiPhone = $parsedCpPhone;
                }

                if ($rawDudiName !== null) {
                    $carryDudiName = $rawDudiName;
                    $carryDudiCode = $rawDudiCode;
                    $carryDudiAddress = $rawDudiAddress;
                    $carryTeacherKey = $rawTeacherKey;
                    $carryContactPerson = $parsedCpName;
                    $carryDudiPhone = $rawDudiPhone;
                } elseif (! $isWideRow) {
                    if ($rawDudiAddress !== null) {
                        $carryDudiAddress = $rawDudiAddress;
                    }
                    if ($rawTeacherKey !== null) {
                        $carryTeacherKey = $rawTeacherKey;
                    }
                    if ($parsedCpName !== null) {
                        $carryContactPerson = $parsedCpName;
                    }
                    if ($rawDudiPhone !== null) {
                        $carryDudiPhone = $rawDudiPhone;
                        if ($lastDudi && ! $lastDudi->phone) {
                            $lastDudi->update(['phone' => $this->normalizePhone($rawDudiPhone)]);
                        }
                    }
                }

                $dudiName = $rawDudiName ?? $carryDudiName;
                $dudiCode = $rawDudiCode ?? ($rawDudiName === null ? $carryDudiCode : null);
                $dudiAddress = $rawDudiAddress ?? $carryDudiAddress;
                $dudiPhone = $this->normalizePhone($rawDudiPhone ?? $carryDudiPhone);
                $contactPerson = $parsedCpName ?? $carryContactPerson;
                $teacherKey = $rawTeacherKey ?? $carryTeacherKey;

                if (! $dudiName) {
                    $summary['failed_rows'][] = [
                        'row' => $rowNum,
                        'reason' => 'Kolom Nama Instansi / DUDI wajib diisi.',
                    ];

                    continue;
                }

                // Jika ada kolom siswa, validasi siswa terlebih dahulu sebelum membuat DUDI
                $student = null;
                if ($studentKey) {
                    $student = $this->findStudent($studentKey, $className);
                    if (! $student) {
                        $summary['failed_rows'][] = [
                            'row' => $rowNum,
                            'reason' => "Siswa '{$studentKey}' tidak ditemukan atau tidak berstatus Siswa.",
                        ];

                        continue;
                    }
                }

                // Master DUDI dibuat/diperbarui
                [$dudi, $dudiCreated] = $this->upsertDudi(
                    $dudiName,
                    $dudiCode,
                    $dudiAddress,
                    $dudiPhone,
                    $contactPerson
                );
                $lastDudi = $dudi;

                if (! in_array($dudi->id, $countedDudiIds, true)) {
                    $countedDudiIds[] = $dudi->id;
                    if ($dudiCreated) {
                        $summary['created_dudis']++;
                    } else {
                        $summary['updated_dudis']++;
                    }
                }

                if ($autoGenerateIndustryAccounts) {
                    $accResult = $this->dudiAccountService->ensureIndustryMentorAccount($dudi, $contactPerson);
                    if ($accResult['created']) {
                        $summary['generated_accounts'][] = [
                            'dudi_name' => $dudi->name,
                            'username' => $accResult['user']->username,
                            'password' => (string) $accResult['default_password'],
                        ];
                    }
                }

                // Jika baris hanya berisi master DUDI (tanpa nama siswa), tautkan guru jika ada lalu lanjut
                if (! $student) {
                    if ($teacherKey) {
                        $teacherOnly = $this->findTeacher($teacherKey);
                        if ($teacherOnly) {
                            $linked = PklPlacement::where('dudi_id', $dudi->id)
                                ->where('status', 'Aktif')
                                ->update(['supervisor_teacher_id' => $teacherOnly->id]);
                            $summary['updated_placements'] += $linked;
                        }
                    }

                    continue;
                }

                $teacher = null;
                if ($teacherKey) {
                    $teacher = $this->findTeacher($teacherKey);
                    if (! $teacher) {
                        $summary['warnings'][] = [
                            'row' => $rowNum,
                            'reason' => "Guru pembimbing '{$teacherKey}' belum terdaftar di data user; penempatan siswa '{$student->full_name}' tetap disimpan.",
                        ];
                    }
                }

                $startDate = $this->parseDateValue($startDateRaw);
                $endDate = $this->parseDateValue($endDateRaw);

                if ($startDate && $endDate && $endDate->lt($startDate)) {
                    $summary['failed_rows'][] = [
                        'row' => $rowNum,
                        'reason' => 'Tanggal selesai PKL lebih awal daripada tanggal mulai.',
                    ];

                    continue;
                }

                $existingPlacement = PklPlacement::where('student_id', $student->id)
                    ->when($resolvedYearId, fn ($q) => $q->where('academic_year_id', $resolvedYearId))
                    ->where('status', 'Aktif')
                    ->first();

                $payload = [
                    'dudi_id' => $dudi->id,
                    'supervisor_teacher_id' => $teacher?->id ?? $existingPlacement?->supervisor_teacher_id,
                    'academic_year_id' => $resolvedYearId,
                    'start_date' => $startDate?->toDateString() ?? $existingPlacement?->start_date?->toDateString(),
                    'end_date' => $endDate?->toDateString() ?? $existingPlacement?->end_date?->toDateString(),
                    'status' => 'Aktif',
                    'notes' => $notes ?? $existingPlacement?->notes,
                ];

                if ($existingPlacement) {
                    $existingPlacement->update($payload);
                    $summary['updated_placements']++;
                } else {
                    PklPlacement::create(array_merge([
                        'student_id' => $student->id,
                    ], $payload));
                    $summary['created_placements']++;
                }
            }
        });

        return $summary;
    }

    /**
     * Alias kompatibilitas untuk import DUDI & Guru Pembimbing (menggunakan mesin import terpadu yang sama).
     */
    public function importSupervisorsAndDudis(
        string $filePath,
        bool $autoGenerateIndustryAccounts = true
    ): array {
        $res = $this->importPlacements($filePath, null, $autoGenerateIndustryAccounts);

        return array_merge($res, [
            'linked_placements' => $res['created_placements'] + $res['updated_placements'],
        ]);
    }

    public function generatePlacementsTemplateCsv(): string
    {
        $lines = [
            'No.,Guru Pembimbing 1,Guru Pembimbing 2,Nama Instansi,Alamat,Jumlah Siswa 1,Jumlah Siswa 2,Nama Siswa 1,Nama Siswa 2,Nama Siswa 3,Kelas 1,Kelas 2,Kelas 3',
            '1,"Haris Budiawan, S.Pd",,Bank Pasar Bantul,"Kompleks Pasar Bantul, Bantul, DIY",2,,Alifa Fatihaturrohmah,Satria Yudhatama,,XII RPL 1,XII RPL 1,',
            '2,"Yulita Ekawinajeng, S.Pd","Rosyida Ramadhani, S.Pd",CV Creative Mu,"Perum Griya Kencana Permai, Sedayu, Bantul",1,1,Miftahul Ramadhan,Ahmad Priandoko,,XII RPL 1,XII RPL 2,',
        ];

        return implode("\r\n", $lines)."\r\n";
    }

    /**
     * Mengekspansi baris format Wide (Nama Siswa 1..N, Kelas 1..N, Guru Pembimbing 1 & 2)
     * menjadi baris-baris standar per siswa. Baris vertikal biasa dilewatkan apa adanya.
     *
     * @param  array<int, array{row_number: int, section_id: string, data: array<string, mixed>}>  $rows
     * @return array<int, array{row_number: int, section_id: string, data: array<string, mixed>, is_wide?: bool}>
     */
    protected function expandWideRows(array $rows): array
    {
        $expanded = [];

        foreach ($rows as $rowEntry) {
            $data = $rowEntry['data'];
            $studentCols = [];

            foreach ($data as $key => $val) {
                if (preg_match('/^(?:nama_siswa|siswa)_(\d+)$/', (string) $key, $m)) {
                    $idx = (int) $m[1];
                    $trimmed = trim((string) $val);
                    if ($trimmed !== '') {
                        $studentCols[$idx] = $trimmed;
                    }
                }
            }

            // Jika bukan format Wide, langsung teruskan sebagai baris standar
            if (empty($studentCols)) {
                $expanded[] = $rowEntry;

                continue;
            }

            ksort($studentCols);

            $teacher1 = $this->firstNonEmpty($data, ['guru_pembimbing_1', 'guru_pembimbing', 'pembimbing_1', 'guru_1']);
            $teacher2 = $this->firstNonEmpty($data, ['guru_pembimbing_2', 'pembimbing_2', 'guru_2']);
            $count1Raw = $this->firstNonEmpty($data, ['jumlah_siswa_1', 'jml_siswa_1']);
            $count1 = ($count1Raw !== null && is_numeric($count1Raw)) ? (int) $count1Raw : null;

            $studentPosition = 0;
            foreach ($studentCols as $colNumber => $studentName) {
                $studentPosition++;
                $classVal = $data["kelas_{$colNumber}"] ?? $data["kelas_jurusan_{$colNumber}"] ?? null;

                $assignedTeacher = $teacher1;
                if ($teacher2 !== null && $count1 !== null && $count1 > 0 && $studentPosition > $count1) {
                    $assignedTeacher = $teacher2;
                }

                $itemData = $data;
                $itemData['nama_siswa'] = $studentName;
                if ($classVal !== null && trim((string) $classVal) !== '') {
                    $itemData['kelas'] = trim((string) $classVal);
                }
                if ($assignedTeacher !== null) {
                    $itemData['guru_pembimbing'] = $assignedTeacher;
                }

                $expanded[] = [
                    'row_number' => $rowEntry['row_number'],
                    'section_id' => $rowEntry['section_id'],
                    'data' => $itemData,
                    'is_wide' => true,
                ];
            }
        }

        return $expanded;
    }

    /**
     * @return array{0: Dudi, 1: bool}
     */
    protected function upsertDudi(
        string $name,
        ?string $code,
        ?string $address,
        ?string $phone,
        ?string $contactPerson
    ): array {
        $dudi = null;
        $cleanName = Str::limit(trim($name), 150, '');

        if ($code) {
            $dudi = Dudi::where('code', $code)->first();
        }

        if (! $dudi) {
            $dudi = Dudi::whereRaw('LOWER(name) = ?', [mb_strtolower($cleanName)])->first();
        }

        if ($dudi) {
            $updates = array_filter([
                'code' => $code ?: $dudi->code,
                'name' => $cleanName,
                'address' => $address ?: $dudi->address,
                'phone' => $phone ?: $dudi->phone,
                'contact_person' => $contactPerson ?: $dudi->contact_person,
            ], fn ($v) => $v !== null);

            $dudi->update($updates);

            return [$dudi, false];
        }

        $dudi = Dudi::create([
            'code' => $code,
            'name' => $cleanName,
            'address' => $address,
            'phone' => $phone,
            'contact_person' => $contactPerson,
            'is_active' => true,
        ]);

        return [$dudi, true];
    }

    protected function getCachedStudents(): Collection
    {
        if ($this->cachedStudents === null) {
            $this->cachedStudents = User::query()
                ->with('classroom')
                ->whereHas('role', fn ($q) => $q->where('name', 'Siswa'))
                ->get(['id', 'username', 'identity_number', 'full_name', 'classroom_id']);
        }

        return $this->cachedStudents;
    }

    protected function getCachedTeachers(): Collection
    {
        if ($this->cachedTeachers === null) {
            $this->cachedTeachers = User::query()
                ->whereHas('role', fn ($q) => $q->whereIn('name', ['Guru', 'Wali Kelas', 'Guru BK', 'Waka Kurikulum']))
                ->get(['id', 'username', 'identity_number', 'full_name']);
        }

        return $this->cachedTeachers;
    }

    protected function findStudent(string $key, ?string $className = null): ?User
    {
        $normalized = preg_replace('/\s+/', ' ', trim($key)) ?? trim($key);
        $lower = mb_strtolower($normalized);
        $compact = $this->compactAlphaNum($normalized);

        $allStudents = $this->getCachedStudents();

        // 1. Exact match username / NIS / full_name
        $exact = $allStudents->first(function (User $u) use ($normalized, $lower) {
            return $u->username === $normalized
                || ($u->identity_number !== null && $u->identity_number === $normalized)
                || mb_strtolower(trim((string) $u->full_name)) === $lower;
        });

        if ($exact) {
            return $exact;
        }

        // 2. Match tanpa spasi & tanda baca (misal "alfarauq" vs "al farauq", apostrof berbeda)
        $compactMatch = $allStudents->first(function (User $u) use ($compact) {
            return $compact !== '' && $this->compactAlphaNum((string) $u->full_name) === $compact;
        });

        if ($compactMatch) {
            return $compactMatch;
        }

        // 3. Fuzzy match: prioritaskan siswa di kelas yang sama (jika kolom Kelas tersedia)
        $pools = [];
        if ($className !== null && trim($className) !== '') {
            $normClass = $this->compactAlphaNum($className);
            $classPool = $allStudents->filter(function (User $u) use ($normClass) {
                return $u->classroom && $this->compactAlphaNum((string) $u->classroom->name) === $normClass;
            });
            if ($classPool->isNotEmpty()) {
                // Jika input berupa nama depan/panggilan (misal "Christophorus") dan unik sebagai prefix di kelasnya
                if (strlen($compact) >= 5) {
                    $prefixMatches = $classPool->filter(function (User $u) use ($compact) {
                        $candCompact = $this->compactAlphaNum((string) $u->full_name);

                        return str_starts_with($candCompact, $compact) || str_contains($candCompact, $compact);
                    });
                    if ($prefixMatches->count() === 1) {
                        return $prefixMatches->first();
                    }
                }

                $pools[] = $classPool;
            }
        }
        $pools[] = $allStudents;

        foreach ($pools as $pool) {
            $bestUser = null;
            $bestScore = 0.0;

            foreach ($pool as $candidate) {
                $candName = (string) $candidate->full_name;
                $score = $this->computeNameSimilarity($normalized, $candName);
                if ($score > $bestScore) {
                    $bestScore = $score;
                    $bestUser = $candidate;
                }
            }

            if ($bestUser && $bestScore >= 82.0) {
                return $bestUser;
            }
        }

        return null;
    }

    protected function findTeacher(string $key): ?User
    {
        $normalized = preg_replace('/\s+/', ' ', trim($key)) ?? trim($key);
        $lower = mb_strtolower($normalized);
        $teachers = $this->getCachedTeachers();

        $exact = $teachers->first(function (User $u) use ($normalized, $lower) {
            return $u->username === $normalized
                || ($u->identity_number !== null && $u->identity_number === $normalized)
                || mb_strtolower(trim((string) $u->full_name)) === $lower;
        });

        if ($exact) {
            return $exact;
        }

        $baseInput = $this->stripAcademicTitles($normalized);
        if ($baseInput === '') {
            return null;
        }

        $bestTeacher = null;
        $bestScore = 0.0;

        foreach ($teachers as $teacher) {
            $baseCandidate = $this->stripAcademicTitles((string) $teacher->full_name);
            if (mb_strtolower($baseCandidate) === mb_strtolower($baseInput)) {
                return $teacher;
            }

            $score = $this->computeNameSimilarity($baseInput, $baseCandidate);
            if ($score > $bestScore) {
                $bestScore = $score;
                $bestTeacher = $teacher;
            }
        }

        return ($bestTeacher && $bestScore >= 82.0) ? $bestTeacher : null;
    }

    protected function compactAlphaNum(string $text): string
    {
        return preg_replace('/[^a-z0-9]/', '', mb_strtolower($text)) ?? '';
    }

    /**
     * Menghitung kemiripan nama (0..100) dengan kombinasi similar_text pada string compact
     * dan deteksi prefix/substring agar typo 1-2 huruf atau kata ekstra di akhir tetap cocok.
     */
    protected function computeNameSimilarity(string $input, string $candidate): float
    {
        $a = $this->compactAlphaNum($input);
        $b = $this->compactAlphaNum($candidate);

        if ($a === '' || $b === '') {
            return 0.0;
        }

        if ($a === $b) {
            return 100.0;
        }

        // Jika nama kandidat utuh termuat di awal input (misal "muhammadbramasenaprasetyoyang" memuat "muhammadbramasenaprasetyo")
        if (strlen($b) >= 10 && str_starts_with($a, $b) && (strlen($a) - strlen($b)) <= 6) {
            return 95.0;
        }

        if (strlen($a) >= 10 && str_starts_with($b, $a) && (strlen($b) - strlen($a)) <= 6) {
            return 95.0;
        }

        similar_text($a, $b, $percent);

        return (float) $percent;
    }

    protected function stripAcademicTitles(string $name): string
    {
        $clean = explode(',', $name)[0];
        $clean = preg_replace('/^(drs?\.?|ir\.?|prof\.?|h\.?|hj\.?|bpk\.?|pak|bu|ibu)\s+/i', '', trim($clean)) ?? $clean;

        return trim(preg_replace('/\s+/', ' ', $clean) ?? $clean);
    }

    /**
     * @return array{0: ?string, 1: ?string}
     */
    protected function splitContactAndPhone(?string $raw): array
    {
        if ($raw === null || trim($raw) === '') {
            return [null, null];
        }

        $text = str_replace("'", '', trim($raw));
        $phone = null;

        if (preg_match('/(\+?62|0)\s*8[\d\s\-]{7,16}/', $text, $m)) {
            $phone = trim($m[0]);
            $text = trim(str_replace($m[0], '', $text));
        }

        $text = trim(preg_replace('/[\r\n\(\)\-\/,]+/', ' ', $text) ?? $text);
        $text = trim(preg_replace('/\s+/', ' ', $text) ?? $text);

        return [
            $text !== '' ? Str::limit($text, 120, '') : null,
            $phone,
        ];
    }

    protected function normalizePhone(?string $raw): ?string
    {
        if ($raw === null || trim($raw) === '') {
            return null;
        }

        $clean = preg_replace('/[^\d\+]/', '', trim($raw)) ?? '';
        if ($clean === '') {
            return null;
        }

        return Str::limit($clean, 30, '');
    }

    protected function normalizeMultilineText(string $text, string $separator = ' '): string
    {
        $lines = array_values(array_filter(
            array_map('trim', preg_split('/\r\n|\r|\n/', $text) ?: []),
            fn ($line) => $line !== ''
        ));

        return trim(preg_replace('/\s+/', ' ', implode($separator, $lines)) ?? implode($separator, $lines));
    }

    protected function parseDateValue(mixed $value): ?Carbon
    {
        if ($value === null || trim((string) $value) === '') {
            return null;
        }

        if (is_numeric($value) && (float) $value > 25000) {
            try {
                return Carbon::instance(ExcelDate::excelToDateTimeObject((float) $value));
            } catch (\Throwable) {
                // fallback ke string parse
            }
        }

        $str = trim((string) $value);
        foreach (['Y-m-d', 'd/m/Y', 'd-m-Y', 'Y/m/d'] as $fmt) {
            try {
                return Carbon::createFromFormat($fmt, $str)->startOfDay();
            } catch (\Throwable) {
                continue;
            }
        }

        try {
            return Carbon::parse($str)->startOfDay();
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * @return array<int, array{row_number: int, section_id: string, data: array<string, mixed>}>
     */
    protected function readNativeTabularRows(string $filePath): array
    {
        if (! file_exists($filePath)) {
            return [];
        }

        $sheets = [];
        $ext = strtolower(pathinfo($filePath, PATHINFO_EXTENSION));

        if (in_array($ext, ['xlsx', 'xls', 'xlsm'], true)) {
            $spreadsheet = IOFactory::load($filePath);
            foreach ($spreadsheet->getAllSheets() as $idx => $sheet) {
                $sheets["sheet_{$idx}"] = $sheet->toArray(null, true, true, false);
            }
        } else {
            $sheets['csv_0'] = $this->readCsvFileSafely($filePath);
        }

        $sections = [];

        foreach ($sheets as $sheetKey => $rawRows) {
            $currentHeaders = null;
            $tableIndex = 0;

            foreach ($rawRows as $rowIdx => $row) {
                if (! is_array($row)) {
                    continue;
                }

                if ($this->isHeaderRow($row)) {
                    $currentHeaders = array_map(
                        fn ($h) => Str::slug(trim((string) $h), '_'),
                        $row
                    );
                    $tableIndex++;
                    $sectionKey = "{$sheetKey}_tbl_{$tableIndex}";
                    $sections[$sectionKey] = [
                        'score' => $this->scoreHeaderCompleteness($currentHeaders),
                        'rows' => [],
                    ];

                    continue;
                }

                if ($currentHeaders === null) {
                    continue;
                }

                $hasContent = false;
                $assoc = [];

                foreach ($currentHeaders as $colIdx => $headerKey) {
                    if ($headerKey === '') {
                        continue;
                    }
                    $val = $row[$colIdx] ?? null;
                    if ($val !== null && trim((string) $val) !== '') {
                        $hasContent = true;
                    }
                    $assoc[$headerKey] = is_string($val) ? trim($val) : $val;
                }

                if ($hasContent) {
                    $sectionKey = "{$sheetKey}_tbl_{$tableIndex}";
                    $sections[$sectionKey]['rows'][] = [
                        'row_number' => $rowIdx + 1,
                        'section_id' => $sectionKey,
                        'data' => $assoc,
                    ];
                }
            }
        }

        // Jika file memuat sheet/tabel Final (memiliki kolom Guru Pembimbing / Alamat DUDI / CP),
        // abaikan sheet/tabel survei awal (draft) agar DUDI lama yang sudah diganti tidak ikut terbuat kosong.
        $nonEmptySections = array_filter($sections, fn ($s) => ! empty($s['rows']));
        $hasFinalSection = false;
        foreach ($nonEmptySections as $sec) {
            if ($sec['score'] >= 10) {
                $hasFinalSection = true;
                break;
            }
        }

        $result = [];
        foreach ($nonEmptySections as $sec) {
            if ($hasFinalSection && $sec['score'] < 10) {
                continue;
            }
            foreach ($sec['rows'] as $rowItem) {
                $result[] = $rowItem;
            }
        }

        return $result;
    }

    /**
     * Menilai kelengkapan header sebuah sheet/tabel agar sheet Pemetaan Final (berisi Guru Pembimbing & Alamat DUDI)
     * diprioritaskan di atas sheet Survei/Draft awal siswa.
     */
    protected function scoreHeaderCompleteness(array $headers): int
    {
        $score = 0;

        foreach ($headers as $h) {
            if ($h === '') {
                continue;
            }

            if (in_array($h, ['guru_pembimbing', 'guru_pembimbing_1', 'username_guru', 'nip_guru', 'pembimbing_sekolah'], true)) {
                $score += 10;
            }

            if (in_array($h, ['alamat', 'alamat_dudi', 'alamat_perusahaan', 'alamat_instansi'], true)) {
                $score += 5;
            }

            if (in_array($h, ['cp', 'pembimbing_industri', 'contact_person', 'pic_industri'], true)) {
                $score += 5;
            }

            if (preg_match('/^(?:nama_siswa|siswa)_\d+$/', $h) === 1) {
                $score += 3;
            }

            // Penalti untuk kolom khas sheet survei/draft awal
            if (str_contains($h, 'domilisi') || str_contains($h, 'domisili') || str_contains($h, 'prioritas_rencana') || str_contains($h, 'transportasi')) {
                $score -= 10;
            }
        }

        return $score;
    }

    /**
     * @return array<int, array<int, mixed>>
     */
    protected function readCsvFileSafely(string $filePath): array
    {
        $handle = fopen($filePath, 'r');
        if ($handle === false) {
            return [];
        }

        $firstLine = fgets($handle) ?: '';
        rewind($handle);

        $bom = pack('H*', 'EFBBBF');
        $cleanFirst = preg_replace("/^{$bom}/", '', $firstLine) ?? $firstLine;
        $delimiter = substr_count($cleanFirst, ';') > substr_count($cleanFirst, ',') ? ';' : ',';

        $rows = [];
        $isFirstRow = true;

        while (($row = fgetcsv($handle, 0, $delimiter, '"', '\\')) !== false) {
            if ($isFirstRow && isset($row[0]) && is_string($row[0])) {
                $row[0] = preg_replace("/^{$bom}/", '', $row[0]) ?? $row[0];
                $isFirstRow = false;
            }

            $nonEmpty = array_filter($row, fn ($c) => $c !== null && trim((string) $c) !== '');
            if (! empty($nonEmpty)) {
                $rows[] = $row;
            }
        }

        fclose($handle);

        return $rows;
    }

    protected function isHeaderRow(array $row): bool
    {
        $slugs = array_values(array_filter(array_map(
            fn ($cell) => Str::slug(trim((string) $cell), '_'),
            $row
        )));

        if (count($slugs) < 2) {
            return false;
        }

        $hasDudiCol = false;
        $hasContextCol = false;

        foreach ($slugs as $slug) {
            if (in_array($slug, ['penempatan', 'nama_dudi', 'dudi', 'tempat_pkl', 'instansi', 'nama_instansi', 'nama_pt', 'pt', 'perusahaan'], true)) {
                $hasDudiCol = true;
            }
            if (
                in_array($slug, ['nama_siswa', 'siswa', 'nis', 'username_siswa', 'nisn', 'guru_pembimbing', 'guru_pembimbing_1', 'username_guru', 'nip_guru', 'kode_dudi', 'alamat_dudi', 'kelas', 'kelas_jurusan'], true)
                || preg_match('/^(?:nama_siswa|siswa)_\d+$/', $slug) === 1
            ) {
                $hasContextCol = true;
            }
        }

        return $hasDudiCol && $hasContextCol;
    }

    protected function resolveField(array $data, string $canonicalField): ?string
    {
        $exactMap = [
            'student' => ['nis', 'username_siswa', 'nisn', 'nama_siswa', 'siswa', 'nama_lengkap'],
            'classroom' => ['kelas', 'kelas_jurusan', 'rombel'],
            'dudi_name' => ['nama_instansi', 'penempatan', 'nama_dudi', 'dudi', 'tempat_pkl', 'instansi', 'nama_pt', 'pt', 'perusahaan'],
            'dudi_code' => ['kode_dudi', 'kode_pt', 'kode'],
            'dudi_address' => ['alamat_dudi', 'alamat_perusahaan', 'alamat_instansi', 'alamat'],
            'dudi_phone' => ['telepon_dudi', 'no_telp_dudi', 'telepon', 'telp', 'wa_dudi'],
            'contact_person' => ['pembimbing_industri', 'pic_industri', 'contact_person', 'cp', 'pic', 'kontak_industri'],
            'teacher' => ['nip_guru', 'username_guru', 'guru_pembimbing', 'guru_pembimbing_1', 'pembimbing_sekolah', 'pembimbing', 'guru'],
            'start_date' => ['tanggal_mulai', 'tgl_mulai', 'start_date', 'mulai'],
            'end_date' => ['tanggal_selesai', 'tgl_selesai', 'end_date', 'selesai'],
            'notes' => ['catatan', 'notes', 'keterangan'],
        ];

        foreach ($exactMap[$canonicalField] ?? [] as $key) {
            if (isset($data[$key]) && trim((string) $data[$key]) !== '') {
                return trim((string) $data[$key]);
            }
        }

        if ($canonicalField === 'dudi_address') {
            foreach ($data as $k => $v) {
                if (
                    str_contains((string) $k, 'alamat')
                    && ! str_contains((string) $k, 'rumah')
                    && ! str_contains((string) $k, 'domilisi')
                    && ! str_contains((string) $k, 'domisili')
                    && ! str_contains((string) $k, 'alternatif')
                    && trim((string) $v) !== ''
                ) {
                    return trim((string) $v);
                }
            }
        }

        return null;
    }

    protected function firstNonEmpty(array $data, array $keys): ?string
    {
        foreach ($keys as $key) {
            if (isset($data[$key]) && trim((string) $data[$key]) !== '') {
                return trim((string) $data[$key]);
            }
        }

        return null;
    }
}
