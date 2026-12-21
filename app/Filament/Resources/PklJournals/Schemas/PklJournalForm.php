<?php

namespace App\Filament\Resources\PklJournals\Schemas;

use App\Filament\Forms\Components\RealtimePhotoCapture;
use App\Models\PklJournal;
use App\Models\User;
use App\Services\PklService;
use Carbon\Carbon;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

class PklJournalForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Select::make('student_id')
                    ->label('Siswa PKL')
                    ->placeholder('Pilih siswa PKL...')
                    ->selectablePlaceholder(false)
                    ->visible(function (): bool {
                        /** @var User|null $user */
                        $user = Auth::user();

                        return $user !== null
                            && ($user->hasRole('Super Admin') || $user->role?->name === 'Super Admin');
                    })
                    ->required(function (): bool {
                        /** @var User|null $user */
                        $user = Auth::user();

                        return $user !== null
                            && ($user->hasRole('Super Admin') || $user->role?->name === 'Super Admin');
                    })
                    ->options(function (?Model $record): array {
                        return User::query()
                            ->where('users.status', 'Aktif')
                            ->whereHas('role', fn ($q) => $q->where('name', 'Siswa'))
                            ->where(function ($q) use ($record): void {
                                $q->whereHas('pklPlacements', fn ($p) => $p->where('status', '!=', 'Dibatalkan'));
                                if ($record?->student_id) {
                                    $q->orWhere('users.id', $record->student_id);
                                }
                            })
                            ->leftJoin('classrooms', 'classrooms.id', '=', 'users.classroom_id')
                            ->orderBy('users.full_name')
                            ->toBase()
                            ->get(['users.id', 'users.full_name', 'classrooms.name as classroom_name'])
                            ->mapWithKeys(function ($student): array {
                                return [
                                    (int) $student->id => $student->classroom_name
                                        ? "{$student->full_name} ({$student->classroom_name})"
                                        : (string) $student->full_name,
                                ];
                            })
                            ->all();
                    })
                    ->searchable()
                    ->preload()
                    ->optionsLimit(500)
                    ->live()
                    ->afterStateUpdated(function ($state, Set $set): void {
                        $student = $state ? User::find((int) $state) : null;
                        if (! $student) {
                            return;
                        }

                        $activeDudi = $student->activePklPlacement()->with('dudi')->first()?->dudi?->name;
                        if ($activeDudi) {
                            $set('workplace_name', $activeDudi);
                        }
                    })
                    ->disabledOn('edit')
                    ->columnSpanFull(),

                DatePicker::make('date')
                    ->default(fn () => request()->query('date') ?: Carbon::today('Asia/Jakarta')->toDateString())
                    ->required()
                    ->label('Tanggal Kegiatan PKL')
                    ->minDate(function () {
                        $user = Auth::user();
                        if ($user && ($user->hasRole('Super Admin') || $user->role?->name === 'Super Admin')) {
                            return null;
                        }

                        return Carbon::yesterday('Asia/Jakarta');
                    })
                    ->maxDate(function () {
                        $user = Auth::user();
                        if ($user && ($user->hasRole('Super Admin') || $user->role?->name === 'Super Admin')) {
                            return null;
                        }

                        return Carbon::today('Asia/Jakarta');
                    })
                    ->helperText(function () {
                        $user = Auth::user();
                        if ($user && ($user->hasRole('Super Admin') || $user->role?->name === 'Super Admin')) {
                            return null;
                        }

                        return 'Dapat diisi pada hari kegiatan atau maksimal 1 hari setelahnya (H+1 pukul 23:59 WIB).';
                    })
                    ->rules([
                        fn (Get $get, ?Model $record) => function (string $attribute, $value, \Closure $fail) use ($get, $record) {
                            if (! $value) {
                                return;
                            }

                            /** @var User|null $user */
                            $user = Auth::user();
                            if (! $user) {
                                return;
                            }

                            if ($user->hasRole('Super Admin') || $user->role?->name === 'Super Admin') {
                                $studentId = (int) ($get('student_id') ?? $record?->student_id ?? 0);
                                if ($studentId > 0) {
                                    $alreadyExists = PklJournal::where('student_id', $studentId)
                                        ->whereDate('date', Carbon::parse($value)->toDateString())
                                        ->when($record?->id, fn ($q) => $q->where('id', '!=', $record->id))
                                        ->exists();

                                    if ($alreadyExists) {
                                        $fail('Jurnal PKL untuk siswa ini pada tanggal tersebut sudah ada.');
                                    }
                                }

                                return;
                            }

                            $pklService = app(PklService::class);
                            $result = $pklService->canFillForDate(
                                $user,
                                Carbon::parse($value),
                                Carbon::now('Asia/Jakarta'),
                                $record?->id
                            );

                            if (! $result['allowed']) {
                                $fail($result['reason'] ?? 'Tanggal tidak valid untuk pengisian Jurnal PKL.');
                            }
                        },
                    ]),

                Select::make('status')
                    ->label('Status Kehadiran PKL')
                    ->options(PklJournal::STATUSES)
                    ->default('Hadir')
                    ->selectablePlaceholder(false)
                    ->required()
                    ->live()
                    ->afterStateUpdated(function ($state, Set $set): void {
                        if ($state !== 'Hadir') {
                            $set('work_mode', null);
                        }
                        if ($state === 'Libur') {
                            $set('activity_description', null);
                            $set('notes', null);
                            $set('activity_photos', []);
                        }
                    }),

                Select::make('work_mode')
                    ->label('Mode / Lokasi Kerja')
                    ->options(PklJournal::WORK_MODES)
                    ->default('WFO')
                    ->selectablePlaceholder(false)
                    ->visible(fn (Get $get) => ($get('status') ?? 'Hadir') === 'Hadir')
                    ->disabled(fn (Get $get) => ($get('status') ?? 'Hadir') !== 'Hadir')
                    ->required(fn (Get $get) => ($get('status') ?? 'Hadir') === 'Hadir')
                    ->helperText('Pilih WFO (di kantor/DUDI), WFA, WFC, atau WFH sesuai penugasan hari ini.'),

                TextInput::make('workplace_name')
                    ->label('Nama Instansi / Tempat PKL (DUDI)')
                    ->placeholder('Contoh: PT Teknologi Nusantara / Bengkel Maju Jaya')
                    ->maxLength(150)
                    ->default(function () {
                        /** @var User|null $user */
                        $user = Auth::user();
                        if (! $user || ! ($user->hasRole('Siswa') || $user->role?->name === 'Siswa')) {
                            return null;
                        }

                        $activePlacement = $user->activePklPlacement()->with('dudi')->first();
                        if ($activePlacement?->dudi) {
                            return $activePlacement->dudi->name;
                        }

                        return PklJournal::where('student_id', $user->id)
                            ->whereNotNull('workplace_name')
                            ->latest('date')
                            ->value('workplace_name');
                    })
                    ->disabled(function () {
                        /** @var User|null $user */
                        $user = Auth::user();
                        if (! $user || $user->hasRole('Super Admin') || $user->role?->name === 'Super Admin') {
                            return false;
                        }

                        return $user->hasActivePklPlacementWithDudi();
                    })
                    ->dehydrated()
                    ->helperText(function () {
                        /** @var User|null $user */
                        $user = Auth::user();
                        if ($user && $user->hasActivePklPlacementWithDudi()) {
                            return 'Nama DUDI tersinkron otomatis dari data Penempatan PKL Anda.';
                        }

                        return null;
                    })
                    ->required(fn (Get $get) => ($get('status') ?? 'Hadir') === 'Hadir'),

                Textarea::make('activity_description')
                    ->hidden(fn (Get $get) => ($get('status') ?? 'Hadir') === 'Libur')
                    ->required(fn (Get $get) => ($get('status') ?? 'Hadir') !== 'Libur')
                    ->disabled(fn (Get $get) => ($get('status') ?? 'Hadir') === 'Libur')
                    ->dehydrated(fn (Get $get) => ($get('status') ?? 'Hadir') !== 'Libur')
                    ->columnSpanFull()
                    ->rows(4)
                    ->label('Uraian Kegiatan / Pekerjaan PKL')
                    ->placeholder('Tuliskan ringkasan kegiatan atau pekerjaan yang dilakukan selama PKL hari ini...'),

                Textarea::make('notes')
                    ->hidden(fn (Get $get) => ($get('status') ?? 'Hadir') === 'Libur')
                    ->disabled(fn (Get $get) => ($get('status') ?? 'Hadir') === 'Libur')
                    ->dehydrated(fn (Get $get) => ($get('status') ?? 'Hadir') !== 'Libur')
                    ->columnSpanFull()
                    ->rows(2)
                    ->label('Catatan Tambahan / Kendala')
                    ->placeholder('Opsional: catat kendala, instruksi pembimbing lapangan, atau keterangan izin/sakit.'),

                RealtimePhotoCapture::make('activity_photos')
                    ->image()
                    ->multiple()
                    ->maxFiles(5)
                    ->disk('public')
                    ->directory('pkl_journal_photos')
                    ->visibility('public')
                    ->maxSize(5120)
                    ->enableWatermark(true)
                    ->defaultFacingMode('environment')
                    ->captureType('pkl_journal')
                    ->formatStateUsing(fn ($state, ?Model $record) => ! empty($state) ? $state : ($record instanceof PklJournal ? $record->getAllPhotoPaths() : []))
                    ->columnSpanFull()
                    ->label('Bukti Foto Kegiatan PKL (Realtime, Maks. 5 Foto)')
                    ->helperText('Ambil hingga 5 foto kegiatan PKL secara langsung menggunakan kamera perangkat. Minimal 1 foto wajib diambil saat status Hadir.')
                    ->hidden(fn (Get $get) => ($get('status') ?? 'Hadir') === 'Libur')
                    ->disabled(fn (Get $get) => ($get('status') ?? 'Hadir') === 'Libur')
                    ->dehydrated(fn (Get $get) => ($get('status') ?? 'Hadir') !== 'Libur')
                    ->required(fn (Get $get) => ! app()->runningUnitTests() && ($get('status') ?? 'Hadir') === 'Hadir')
                    ->validationMessages([
                        'required' => 'Bukti foto kegiatan PKL wajib diambil secara realtime.',
                    ]),
            ]);
    }
}
