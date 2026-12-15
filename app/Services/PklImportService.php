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

    /** @var array<string, mixed>|null */
    protected ?array $studentIndex = null;

    /** @var array<string, mixed>|null */
    protected ?array $teacherIndex = null;

    /** @var array<string, User|false> */
    protected array $studentLookupMemo = [];

    /** @var array<string, User|false> */
    protected array $teacherLookupMemo = [];

    /** @var array<string, Dudi> */
    protected array $dudiByCode = [];

    /** @var array<string, Dudi> */
    protected array $dudiByLowerName = [];

    protected bool $dudiCacheLoaded = false;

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
        @set_time_limit(300);

        $this->cachedStudents = null;
        $this->cachedTeachers = null;
        $this->studentIndex = null;
        $this->teacherIndex = null;
        $this->studentLookupMemo = [];
        $this->teacherLookupMemo = [];
        $this->dudiByCode = [];
        $this->dudiByLowerName = [];
        $this->dudiCacheLoaded = false;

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
            $this->preloadDudis();
            $activePlacementsByStudent = PklPlacement::query()
                ->when($resolvedYearId, fn ($q) => $q->where('academic_year_id', $resolvedYearId))
                ->where('status', 'Aktif')
                ->get()
                ->keyBy('student_id');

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
            $ensuredMentorDudiIds = [];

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

                if ($this->isSummaryOrFooterRow($data)) {
                    continue;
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
                [$phoneColName, $phoneColNumber] = $this->splitContactAndPhone($rawDudiPhone);

                if ($phoneColNumber !== null) {
                    $rawDudiPhone = $phoneColNumber;
                } elseif (! $rawDudiPhone && $parsedCpPhone) {
                    $rawDudiPhone = $parsedCpPhone;
                } elseif ($rawDudiPhone !== null && $this->normalizePhone($rawDudiPhone) === null && $parsedCpPhone) {
                    $rawDudiPhone = $parsedCpPhone;
                }

                if ($parsedCpName === null && $phoneColName !== null) {
                    $parsedCpName = $phoneColName;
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

                if ($autoGenerateIndustryAccounts && ! isset($ensuredMentorDudiIds[$dudi->id])) {
                    $ensuredMentorDudiIds[$dudi->id] = true;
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

                /** @var PklPlacement|null $existingPlacement */
                $existingPlacement = $activePlacementsByStudent->get($student->id);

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
                    $createdPlacement = PklPlacement::create(array_merge([
                        'student_id' => $student->id,
                    ], $payload));
                    $activePlacementsByStudent->put($student->id, $createdPlacement);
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

    protected function preloadDudis(): void
    {
        if ($this->dudiCacheLoaded) {
            return;
        }

        $this->dudiCacheLoaded = true;
        foreach (Dudi::all() as $existing) {
            if ($existing->code) {
                $this->dudiByCode[$existing->code] = $existing;
            }
            $this->dudiByLowerName[mb_strtolower(trim((string) $existing->name))] = $existing;
        }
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
        $this->preloadDudis();

        $dudi = null;
        $cleanName = Str::limit(trim($name), 150, '');
        $lowerName = mb_strtolower($cleanName);

        if ($code && isset($this->dudiByCode[$code])) {
            $dudi = $this->dudiByCode[$code];
        }

        if (! $dudi && isset($this->dudiByLowerName[$lowerName])) {
            $dudi = $this->dudiByLowerName[$lowerName];
        }

        if ($dudi) {
            $existingContact = $this->cleanCellValue($dudi->contact_person);
            $resolvedContact = $contactPerson ?: ($existingContact ?: 'Admin');

            $updates = array_filter([
                'code' => $code ?: $dudi->code,
                'name' => $cleanName,
                'address' => $address ?: $dudi->address,
                'phone' => $phone ?: $dudi->phone,
                'contact_person' => $resolvedContact,
            ], fn ($v) => $v !== null);

            $dudi->fill($updates);
            if ($dudi->isDirty()) {
                $dudi->save();
            }

            if ($dudi->code) {
                $this->dudiByCode[$dudi->code] = $dudi;
            }
            $this->dudiByLowerName[mb_strtolower(trim((string) $dudi->name))] = $dudi;

            return [$dudi, false];
        }

        $dudi = Dudi::create([
            'code' => $code,
            'name' => $cleanName,
            'address' => $address,
            'phone' => $phone,
            'contact_person' => $contactPerson ?: 'Admin',
            'is_active' => true,
        ]);

        if ($dudi->code) {
            $this->dudiByCode[$dudi->code] = $dudi;
        }
        $this->dudiByLowerName[$lowerName] = $dudi;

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

    /**
     * @return array<string, mixed>
     */
    protected function getStudentIndex(): array
    {
        if ($this->studentIndex !== null) {
            return $this->studentIndex;
        }

        $byUsername = [];
        $byIdentity = [];
        $byLowerName = [];
        $byCompactName = [];
        $byClass = [];
        $all = [];

        foreach ($this->getCachedStudents() as $u) {
            $byUsername[(string) $u->username] = $u;
            if ($u->identity_number !== null && $u->identity_number !== '') {
                $byIdentity[(string) $u->identity_number] = $u;
            }

            $lowerName = mb_strtolower(trim((string) $u->full_name));
            if ($lowerName !== '' && ! isset($byLowerName[$lowerName])) {
                $byLowerName[$lowerName] = $u;
            }

            $compactName = $this->compactAlphaNum((string) $u->full_name);
            if ($compactName !== '' && ! isset($byCompactName[$compactName])) {
                $byCompactName[$compactName] = $u;
            }

            $entry = ['user' => $u, 'compact' => $compactName, 'len' => strlen($compactName)];
            $all[] = $entry;

            if ($u->classroom) {
                $normClass = $this->compactAlphaNum((string) $u->classroom->name);
                if ($normClass !== '') {
                    $byClass[$normClass][] = $entry;
                }
            }
        }

        return $this->studentIndex = [
            'by_username' => $byUsername,
            'by_identity' => $byIdentity,
            'by_lower_name' => $byLowerName,
            'by_compact_name' => $byCompactName,
            'by_class' => $byClass,
            'all' => $all,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function getTeacherIndex(): array
    {
        if ($this->teacherIndex !== null) {
            return $this->teacherIndex;
        }

        $byUsername = [];
        $byIdentity = [];
        $byLowerName = [];
        $byBaseLower = [];
        $all = [];

        foreach ($this->getCachedTeachers() as $t) {
            $byUsername[(string) $t->username] = $t;
            if ($t->identity_number !== null && $t->identity_number !== '') {
                $byIdentity[(string) $t->identity_number] = $t;
            }

            $lowerName = mb_strtolower(trim((string) $t->full_name));
            if ($lowerName !== '' && ! isset($byLowerName[$lowerName])) {
                $byLowerName[$lowerName] = $t;
            }

            $baseCandidate = $this->stripAcademicTitles((string) $t->full_name);
            $baseLower = mb_strtolower($baseCandidate);
            if ($baseLower !== '' && ! isset($byBaseLower[$baseLower])) {
                $byBaseLower[$baseLower] = $t;
            }

            $baseCompact = $this->compactAlphaNum($baseCandidate);
            $all[] = ['user' => $t, 'compact' => $baseCompact, 'len' => strlen($baseCompact)];
        }

        return $this->teacherIndex = [
            'by_username' => $byUsername,
            'by_identity' => $byIdentity,
            'by_lower_name' => $byLowerName,
            'by_base_lower' => $byBaseLower,
            'all' => $all,
        ];
    }

    protected function findStudent(string $key, ?string $className = null): ?User
    {
        $normalized = preg_replace('/\s+/', ' ', trim($key)) ?? trim($key);
        $lower = mb_strtolower($normalized);
        $compact = $this->compactAlphaNum($normalized);
        $normClass = ($className !== null && trim($className) !== '') ? $this->compactAlphaNum($className) : '';
        $memoKey = $lower.'|'.$normClass;

        if (array_key_exists($memoKey, $this->studentLookupMemo)) {
            return $this->studentLookupMemo[$memoKey] ?: null;
        }

        $index = $this->getStudentIndex();

        // 1. Exact O(1) match username / NIS / full_name
        $found = $index['by_username'][$normalized]
            ?? $index['by_identity'][$normalized]
            ?? $index['by_lower_name'][$lower]
            ?? ($compact !== '' ? ($index['by_compact_name'][$compact] ?? null) : null);

        if ($found) {
            return $this->studentLookupMemo[$memoKey] = $found;
        }

        // 2. Fuzzy match: prioritaskan siswa di kelas yang sama (jika kolom Kelas tersedia)
        $pools = [];
        if ($normClass !== '' && ! empty($index['by_class'][$normClass])) {
            $classPool = $index['by_class'][$normClass];

            // Jika input berupa nama depan/panggilan (misal "Christophorus") dan unik sebagai prefix di kelasnya
            if (strlen($compact) >= 5) {
                $prefixMatches = [];
                foreach ($classPool as $entry) {
                    if (str_starts_with($entry['compact'], $compact) || str_contains($entry['compact'], $compact)) {
                        $prefixMatches[] = $entry['user'];
                        if (count($prefixMatches) > 1) {
                            break;
                        }
                    }
                }
                if (count($prefixMatches) === 1) {
                    return $this->studentLookupMemo[$memoKey] = $prefixMatches[0];
                }
            }

            $pools[] = $classPool;
        }
        $pools[] = $index['all'];

        $compactLen = strlen($compact);
        foreach ($pools as $pool) {
            $bestUser = null;
            $bestScore = 0.0;

            foreach ($pool as $entry) {
                $score = $this->computeCompactSimilarity($compact, $compactLen, $entry['compact'], $entry['len']);
                if ($score > $bestScore) {
                    $bestScore = $score;
                    $bestUser = $entry['user'];
                }
            }

            if ($bestUser && $bestScore >= 82.0) {
                return $this->studentLookupMemo[$memoKey] = $bestUser;
            }
        }

        $this->studentLookupMemo[$memoKey] = false;

        return null;
    }

    protected function findTeacher(string $key): ?User
    {
        $normalized = preg_replace('/\s+/', ' ', trim($key)) ?? trim($key);
        $lower = mb_strtolower($normalized);

        if (array_key_exists($lower, $this->teacherLookupMemo)) {
            return $this->teacherLookupMemo[$lower] ?: null;
        }

        $index = $this->getTeacherIndex();

        $found = $index['by_username'][$normalized]
            ?? $index['by_identity'][$normalized]
            ?? $index['by_lower_name'][$lower]
            ?? null;

        if ($found) {
            return $this->teacherLookupMemo[$lower] = $found;
        }

        $baseInput = $this->stripAcademicTitles($normalized);
        if ($baseInput === '') {
            $this->teacherLookupMemo[$lower] = false;

            return null;
        }

        $baseLower = mb_strtolower($baseInput);
        if (isset($index['by_base_lower'][$baseLower])) {
            return $this->teacherLookupMemo[$lower] = $index['by_base_lower'][$baseLower];
        }

        $baseCompact = $this->compactAlphaNum($baseInput);
        $baseCompactLen = strlen($baseCompact);

        $bestTeacher = null;
        $bestScore = 0.0;

        foreach ($index['all'] as $entry) {
            $score = $this->computeCompactSimilarity($baseCompact, $baseCompactLen, $entry['compact'], $entry['len']);
            if ($score > $bestScore) {
                $bestScore = $score;
                $bestTeacher = $entry['user'];
            }
        }

        if ($bestTeacher && $bestScore >= 82.0) {
            return $this->teacherLookupMemo[$lower] = $bestTeacher;
        }

        $this->teacherLookupMemo[$lower] = false;

        return null;
    }

    protected function computeCompactSimilarity(string $a, int $lenA, string $b, int $lenB): float
    {
        if ($lenA === 0 || $lenB === 0) {
            return 0.0;
        }

        if ($a === $b) {
            return 100.0;
        }

        if ($lenB >= 10 && $lenA > $lenB && ($lenA - $lenB) <= 6 && str_starts_with($a, $b)) {
            return 95.0;
        }

        if ($lenA >= 10 && $lenB > $lenA && ($lenB - $lenA) <= 6 && str_starts_with($b, $a)) {
            return 95.0;
        }

        // Panjang string yang terlalu jauh berbeda tidak mungkin mencapai skor >= 82%
        $maxLen = max($lenA, $lenB);
        $minLen = min($lenA, $lenB);
        if (($minLen / $maxLen) < 0.70) {
            return 0.0;
        }

        similar_text($a, $b, $percent);

        return (float) $percent;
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
        $clean = preg_replace('/^(drs?\.?|dra\.?|rr\.?|ir\.?|prof\.?|h\.?|hj\.?|bpk\.?|pak|bu|ibu)\s+/i', '', trim($clean)) ?? $clean;
        $clean = preg_replace('/\s+(s\.?\s*pd\.?i?|s\.?\s*kom\.?|s\.?\s*t\.?|s\.?\s*s\.?|s\.?\s*sos\.?|m\.?\s*pd\.?|m\.?\s*m\.?|m\.?\s*eng\.?|m\.?\s*acc\.?|m\.?\s*ag\.?|m\.?\s*s\.?\s*i\.?)\b.*$/i', '', $clean) ?? $clean;

        return trim(preg_replace('/\s+/', ' ', $clean) ?? $clean);
    }

    /**
     * @return array{0: ?string, 1: ?string}
     */
    protected function splitContactAndPhone(?string $raw): array
    {
        $cleaned = $this->cleanCellValue($raw);
        if ($cleaned === null) {
            return [null, null];
        }

        $text = str_replace("'", '', $cleaned);
        $phone = null;

        if (preg_match('/(?<!\d)(\+?62|0)?\s*8[\d\s\-]{7,16}(?!\d)/', $text, $m)) {
            $phone = trim($m[0]);
            $text = trim(str_replace($m[0], '', $text));
        }

        $text = trim(preg_replace('/[\r\n\(\)\-\/]+/', ' ', $text) ?? $text);
        $text = trim(preg_replace('/\s+/', ' ', $text) ?? $text, " \t\n\r\0\x0B,");

        return [
            $text !== '' ? Str::limit($text, 120, '') : null,
            $phone,
        ];
    }

    protected function normalizePhone(?string $raw): ?string
    {
        $cleaned = $this->cleanCellValue($raw);
        if ($cleaned === null) {
            return null;
        }

        $clean = preg_replace('/[^\d\+]/', '', $cleaned) ?? '';
        if ($clean === '' || strlen(preg_replace('/\D/', '', $clean) ?? '') < 7) {
            return null;
        }

        // Excel sering menghapus angka 0 di depan nomor HP (misal 89510023375 -> 089510023375)
        if (preg_match('/^8\d{8,12}$/', $clean) === 1) {
            $clean = '0'.$clean;
        }

        return Str::limit($clean, 30, '');
    }

    protected function cleanCellValue(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $str = str_replace("\u{00A0}", ' ', (string) $value);
        $str = trim($str);

        if ($str === '') {
            return null;
        }

        // Abaikan placeholder strip atau error rumus Excel / Google Sheets
        if (
            preg_match('/^[\-\x{2013}\x{2014}_\.]+$/u', $str) === 1
            || preg_match('/^#(ERROR!|REF!|N\/A|VALUE!|NAME\?|DIV\/0!|NUM!|NULL!)$/i', $str) === 1
            || in_array(mb_strtolower($str), ['n/a', 'na', 'null', 'none', 'tidak ada'], true)
        ) {
            return null;
        }

        return $str;
    }

    protected function isSummaryOrFooterRow(array $data): bool
    {
        $noVal = $this->firstNonEmpty($data, ['no', 'nomor', 'no_urut']);
        if ($noVal !== null && preg_match('/^(total|jumlah|rekap|subtotal|grand\s*total|keterangan)\b/i', $noVal) === 1) {
            return true;
        }

        $classVal = $this->resolveField($data, 'classroom');
        if ($classVal !== null && preg_match('/^(total|jumlah)\b/i', $classVal) === 1) {
            return true;
        }

        $studentVal = $this->resolveField($data, 'student');
        $dudiVal = $this->resolveField($data, 'dudi_name');
        if ($dudiVal === null && $studentVal !== null && preg_match('/^\d+\s*(siswa|orang|peserta|murid)$/i', $studentVal) === 1) {
            return true;
        }

        return false;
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

        if (in_array($ext, ['xlsx', 'xls'], true)) {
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

            $canonical = $this->classifyHeader($h);

            if ($canonical === 'teacher') {
                $score += 10;
            } elseif ($canonical === 'dudi_address') {
                $score += 5;
            } elseif (in_array($canonical, ['contact_person', 'dudi_phone'], true)) {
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
            $canonical = $this->classifyHeader($slug);

            if ($canonical === 'dudi_name') {
                $hasDudiCol = true;
            }

            if (
                in_array($canonical, ['student', 'teacher', 'dudi_code', 'dudi_address', 'classroom'], true)
                || preg_match('/^(?:nama_siswa|siswa)_\d+$/', $slug) === 1
            ) {
                $hasContextCol = true;
            }
        }

        return $hasDudiCol && $hasContextCol;
    }

    /**
     * Memetakan slug nama kolom Excel/CSV yang bervariasi ke field kanonik PKL.
     */
    protected function classifyHeader(string $slug): ?string
    {
        if ($slug === '') {
            return null;
        }

        $exactMap = $this->canonicalHeaderExactMap();
        foreach ($exactMap as $canonical => $aliases) {
            if (in_array($slug, $aliases, true)) {
                return $canonical;
            }
        }

        // Kolom wide siswa (Nama Siswa 1..N) ditangani oleh expandWideRows()
        if (preg_match('/^(?:nama_siswa|siswa|kelas|kelas_jurusan)_\d+$/', $slug) === 1) {
            return null;
        }

        // 1. Kode DUDI
        if (str_contains($slug, 'kode') && $this->containsAny($slug, ['dudi', 'du_di', 'pt', 'instansi', 'perusahaan', 'industri', 'mitra'])) {
            return 'dudi_code';
        }

        // 2. Alamat DUDI (hindari alamat rumah/domisili siswa)
        if (str_contains($slug, 'alamat') && ! $this->containsAny($slug, ['rumah', 'domilisi', 'domisili', 'siswa', 'alternatif', 'ortu', 'orang_tua'])) {
            return 'dudi_address';
        }

        // 3. Pembimbing Industri / DUDI (cek sebelum guru pembimbing & dudi_name)
        if (
            (str_contains($slug, 'pembimbing') && $this->containsAny($slug, ['dudi', 'du_di', 'industri', 'lapangan', 'perusahaan', 'instansi', 'mitra']))
            || ($this->containsAny($slug, ['contact_person', 'pic_industri', 'pic_dudi']) && ! $this->containsAny($slug, ['guru', 'sekolah']))
        ) {
            return 'contact_person';
        }

        // 4. Kontak / Telepon / CP DUDI (hindari No HP siswa / guru)
        if (
            $this->containsAny($slug, ['telp', 'telepon', 'no_hp', 'hp_dudi', 'whatsapp', 'wa_dudi', 'phone', 'kontak', 'cp_dudi', 'cp_industri'])
            && ! $this->containsAny($slug, ['siswa', 'murid', 'peserta', 'ortu', 'orang_tua', 'guru', 'sekolah'])
        ) {
            return 'dudi_phone';
        }

        // 5. Guru Pembimbing Sekolah
        if (
            (str_contains($slug, 'guru') && ! $this->containsAny($slug, ['hp', 'telp', 'telepon', 'wa', 'kontak', 'jumlah', 'jml']))
            || (str_contains($slug, 'pembimbing') && $this->containsAny($slug, ['sekolah', 'pkl', 'guru']))
        ) {
            return 'teacher';
        }

        // 6. Tanggal Mulai & Selesai
        if ($this->containsAny($slug, ['tgl', 'tanggal', 'date'])) {
            if ($this->containsAny($slug, ['mulai', 'awal', 'start'])) {
                return 'start_date';
            }
            if ($this->containsAny($slug, ['selesai', 'akhir', 'berakhir', 'end'])) {
                return 'end_date';
            }
        }

        // 7. Siswa
        if (
            $this->containsAny($slug, ['siswa', 'peserta_didik', 'peserta_pkl', 'murid'])
            && ! $this->containsAny($slug, ['jumlah', 'jml', 'total', 'kuota', 'hp', 'telp', 'telepon', 'wa', 'kontak', 'alamat', 'kelas'])
        ) {
            return 'student';
        }

        // 8. Kelas
        if (str_contains($slug, 'kelas') && ! $this->containsAny($slug, ['wali', 'jumlah', 'jml', 'total'])) {
            return 'classroom';
        }

        // 9. Nama Instansi / DUDI / Tempat PKL
        if (
            $this->containsAny($slug, ['dudi', 'du_di', 'instansi', 'perusahaan', 'tempat_pkl', 'lokasi_pkl', 'penempatan', 'nama_pt', 'mitra_industri', 'nama_industri'])
            && ! $this->containsAny($slug, ['alamat', 'kode', 'telp', 'telepon', 'hp', 'wa', 'kontak', 'cp', 'pembimbing', 'pic', 'jarak', 'posisi', 'transportasi', 'status', 'keterangan', 'jumlah', 'kuota'])
        ) {
            return 'dudi_name';
        }

        // 10. Catatan / Keterangan
        if ($this->containsAny($slug, ['catatan', 'keterangan', 'notes'])) {
            return 'notes';
        }

        return null;
    }

    /**
     * @return array<string, array<int, string>>
     */
    protected function canonicalHeaderExactMap(): array
    {
        return [
            'student' => ['nis', 'username_siswa', 'nisn', 'nama_siswa', 'siswa', 'nama_lengkap', 'nama_peserta', 'nama_peserta_didik', 'peserta_didik', 'peserta_pkl', 'nama_murid'],
            'classroom' => ['kelas', 'kelas_jurusan', 'rombel', 'nama_kelas', 'kelas_rombel'],
            'dudi_name' => ['nama_instansi_dudi', 'nama_dudi_instansi', 'nama_instansi', 'penempatan', 'nama_dudi', 'nama_du_di', 'dudi', 'du_di', 'tempat_pkl', 'lokasi_pkl', 'instansi', 'instansi_dudi', 'dudi_instansi', 'nama_pt', 'pt', 'perusahaan', 'nama_perusahaan', 'nama_industri', 'mitra_industri'],
            'dudi_code' => ['kode_dudi', 'kode_pt', 'kode_instansi', 'kode_perusahaan', 'kode'],
            'dudi_address' => ['alamat_instansi_dudi', 'alamat_dudi_instansi', 'alamat_dudi', 'alamat_perusahaan', 'alamat_instansi', 'alamat_tempat_pkl', 'alamat_industri', 'alamat'],
            'dudi_phone' => ['telepon_dudi', 'no_telp_dudi', 'telp_dudi', 'no_hp_dudi', 'hp_dudi', 'wa_dudi', 'kontak_cp_dudi', 'kontak_dudi', 'cp_dudi', 'telepon', 'telp', 'no_telp', 'no_telepon'],
            'contact_person' => ['pembimbing_industri', 'pembimbing_dudi', 'pembimbing_du_di', 'pembimbing_lapangan', 'nama_pembimbing_dudi', 'nama_pembimbing_industri', 'pic_industri', 'pic_dudi', 'contact_person', 'cp', 'pic', 'kontak_industri'],
            'teacher' => ['nip_guru', 'username_guru', 'guru_pembimbing_sekolah', 'guru_pembimbing', 'guru_pembimbing_1', 'pembimbing_sekolah', 'nama_guru_pembimbing', 'nama_guru', 'pembimbing', 'guru'],
            'start_date' => ['tanggal_mulai', 'tgl_mulai', 'start_date', 'mulai', 'mulai_pkl'],
            'end_date' => ['tanggal_selesai', 'tgl_selesai', 'end_date', 'selesai', 'selesai_pkl'],
            'notes' => ['catatan', 'notes', 'keterangan', 'status_keterangan', 'keterangan_status'],
        ];
    }

    /**
     * @param  array<int, string>  $needles
     */
    protected function containsAny(string $haystack, array $needles): bool
    {
        foreach ($needles as $needle) {
            if (str_contains($haystack, $needle)) {
                return true;
            }
        }

        return false;
    }

    protected function resolveField(array $data, string $canonicalField): ?string
    {
        $exactMap = $this->canonicalHeaderExactMap();

        foreach ($exactMap[$canonicalField] ?? [] as $key) {
            if (array_key_exists($key, $data)) {
                $cleaned = $this->cleanCellValue($data[$key]);
                if ($cleaned !== null) {
                    return $cleaned;
                }
            }
        }

        foreach ($data as $k => $v) {
            if ($this->classifyHeader((string) $k) === $canonicalField) {
                $cleaned = $this->cleanCellValue($v);
                if ($cleaned !== null) {
                    return $cleaned;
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
