<?php

namespace App\Filament\Resources\PklMonitoringReports;

use App\Filament\Forms\Components\RealtimePhotoCapture;
use App\Filament\Resources\PklMonitoringReports\Pages\CreatePklMonitoringReport;
use App\Filament\Resources\PklMonitoringReports\Pages\EditPklMonitoringReport;
use App\Filament\Resources\PklMonitoringReports\Pages\ListPklMonitoringReports;
use App\Filament\Resources\PklMonitoringReports\Pages\ViewPklMonitoringReport;
use App\Models\AcademicYear;
use App\Models\Dudi;
use App\Models\PklMonitoringReport;
use App\Models\User;
use BackedEnum;
use Carbon\Carbon;
use Filament\Actions\Action;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use UnitEnum;

class PklMonitoringReportResource extends Resource
{
    protected static ?string $model = PklMonitoringReport::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-clipboard-document-list';

    protected static UnitEnum|string|null $navigationGroup = 'Manajemen PKL';

    protected static ?int $navigationSort = 5;

    protected static ?string $modelLabel = 'Jurnal Guru PKL';

    protected static ?string $pluralModelLabel = 'Jurnal Guru PKL';

    protected static ?string $navigationLabel = 'Jurnal Guru PKL';

    protected static ?string $pluralLabel = 'Jurnal Guru PKL';

    public static function shouldRegisterNavigation(): bool
    {
        return static::canViewAny();
    }

    /**
     * Daftar DUDI yang boleh diakses/dicetak oleh pengguna saat ini.
     *
     * @return array<int, string>
     */
    public static function getAccessibleDudiOptions(?User $user, bool $forCreate = false): array
    {
        if (! $user) {
            return [];
        }

        $isAdmin = $user->hasAnyRole(['Super Admin', 'Waka Kurikulum'])
            || in_array($user->role?->name, ['Super Admin', 'Waka Kurikulum'], true);

        if ($isAdmin) {
            return Dudi::query()
                ->when($forCreate, fn (Builder $q) => $q->where('is_active', true))
                ->orderBy('name')
                ->pluck('name', 'id')
                ->all();
        }

        if ($user->isIndustryMentor()) {
            return $user->managedDudis()->orderBy('name')->pluck('name', 'id')->all();
        }

        if ($user->isPklSupervisor()) {
            $dudiIds = $user->getSupervisedPklSummary()['dudi_ids'];

            if (empty($dudiIds)) {
                return [];
            }

            return Dudi::whereIn('id', $dudiIds)->orderBy('name')->pluck('name', 'id')->all();
        }

        return [];
    }

    public static function getEloquentQuery(): Builder
    {
        $query = parent::getEloquentQuery()->with([
            'teacher',
            'dudi',
            'academicYear',
        ]);

        /** @var User|null $user */
        $user = Auth::user();
        if (! $user) {
            return $query->whereRaw('1 = 0');
        }

        $isAdmin = $user->hasAnyRole(['Super Admin', 'Waka Kurikulum'])
            || in_array($user->role?->name, ['Super Admin', 'Waka Kurikulum'], true);

        if ($isAdmin) {
            return $query;
        }

        if ($user->isIndustryMentor()) {
            $dudiIds = $user->getManagedDudiIds();

            return ! empty($dudiIds)
                ? $query->whereIn('dudi_id', $dudiIds)
                : $query->whereRaw('1 = 0');
        }

        if ($user->isPklSupervisor()) {
            $supervisedDudiIds = $user->getSupervisedPklSummary()['dudi_ids'];

            return $query->where(function (Builder $q) use ($user, $supervisedDudiIds): void {
                $q->where('teacher_id', $user->id);
                if (! empty($supervisedDudiIds)) {
                    $q->orWhereIn('dudi_id', $supervisedDudiIds);
                }
            });
        }

        if ($user->hasAnyRole(['Guru', 'Wali Kelas', 'Guru BK', 'Siswa'])
            || in_array($user->role?->name, ['Guru', 'Wali Kelas', 'Guru BK', 'Siswa'], true)) {
            return $query->whereRaw('1 = 0');
        }

        return $user->can('ViewAny:PklMonitoringReport') ? $query : $query->whereRaw('1 = 0');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Select::make('teacher_id')
                    ->label('Nama Guru Pembimbing')
                    ->placeholder('Pilih guru pembimbing...')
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
                    ->options(function (): array {
                        return User::query()
                            ->where('status', 'Aktif')
                            ->whereHas('role', fn ($q) => $q->whereIn('name', ['Guru', 'Wali Kelas', 'Guru BK', 'Waka Kurikulum']))
                            ->orderBy('full_name')
                            ->pluck('full_name', 'id')
                            ->all();
                    })
                    ->searchable()
                    ->preload()
                    ->columnSpanFull(),

                Select::make('dudi_id')
                    ->label('Tempat PKL / DUDI')
                    ->placeholder('Pilih instansi / tempat PKL...')
                    ->options(fn (): array => static::getAccessibleDudiOptions(Auth::user(), true))
                    ->searchable()
                    ->preload()
                    ->required()
                    ->rule(fn (): \Closure => function (string $attribute, mixed $value, \Closure $fail): void {
                        /** @var User|null $user */
                        $user = Auth::user();
                        if (! $user || $user->hasRole('Super Admin') || $user->role?->name === 'Super Admin') {
                            return;
                        }

                        $allowed = $user->supervisedPklPlacements()
                            ->where('dudi_id', (int) $value)
                            ->where('status', '!=', 'Dibatalkan')
                            ->exists();

                        if (! $allowed) {
                            $fail('Anda hanya dapat mengisi jurnal monitoring untuk DUDI tempat siswa bimbingan Anda.');
                        }
                    }),

                Select::make('stage')
                    ->label('Status / Tahap Monitoring')
                    ->options(PklMonitoringReport::STAGES)
                    ->required()
                    ->native(false)
                    ->helperText('Pilih tahap kunjungan: Penyerahan, Monitoring 1, Monitoring 2, Monitoring 3, atau Penarikan PKL.'),

                DatePicker::make('date')
                    ->label('Tanggal Monitoring')
                    ->default(fn () => Carbon::today('Asia/Jakarta')->toDateString())
                    ->native(false)
                    ->displayFormat('d M Y')
                    ->required(),

                Select::make('academic_year_id')
                    ->label('Tahun Ajaran')
                    ->options(fn () => AcademicYear::orderByDesc('is_active')->orderByDesc('id')->pluck('name', 'id'))
                    ->default(fn () => AcademicYear::getActiveId())
                    ->searchable()
                    ->disabled(function (): bool {
                        /** @var User|null $user */
                        $user = Auth::user();

                        return ! ($user && ($user->hasRole('Super Admin') || $user->role?->name === 'Super Admin'));
                    })
                    ->dehydrated(),

                Textarea::make('notes')
                    ->label('Keterangan / Hasil Monitoring')
                    ->placeholder('Tuliskan ringkasan kondisi siswa di DUDI, koordinasi dengan pembimbing industri, kendala, atau tindak lanjut...')
                    ->rows(4)
                    ->required()
                    ->columnSpanFull()
                    ->helperText('Isi keterangan ini akan dicetak langsung pada kolom Keterangan di Lembar Monitoring Pembimbing Sekolah.'),

                RealtimePhotoCapture::make('activity_photos')
                    ->image()
                    ->multiple()
                    ->maxFiles(5)
                    ->disk('public')
                    ->directory('pkl_monitoring_photos')
                    ->visibility('public')
                    ->maxSize(5120)
                    ->enableWatermark(true)
                    ->defaultFacingMode('environment')
                    ->captureType('pkl_monitoring')
                    ->formatStateUsing(fn ($state, ?PklMonitoringReport $record) => ! empty($state) ? $state : ($record ? $record->getAllPhotoPaths() : []))
                    ->columnSpanFull()
                    ->label('Dokumentasi Foto Kunjungan / Monitoring (Opsional, Maks. 5 Foto)')
                    ->helperText('Ambil hingga 5 foto bukti kunjungan monitoring secara langsung jika tersedia.'),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('date', 'desc')
            ->columns([
                TextColumn::make('date')
                    ->label('Tanggal')
                    ->date('d M Y')
                    ->sortable(),

                TextColumn::make('stage')
                    ->label('Status Monitoring')
                    ->badge()
                    ->color(fn (string $state): string => match ($state) {
                        'Penyerahan' => 'info',
                        'Monitoring 1', 'Monitoring 2', 'Monitoring 3' => 'primary',
                        'Penarikan PKL' => 'success',
                        default => 'gray',
                    })
                    ->sortable(),

                TextColumn::make('dudi.name')
                    ->label('Tempat PKL / DUDI')
                    ->searchable()
                    ->sortable()
                    ->weight('semibold'),

                TextColumn::make('teacher.full_name')
                    ->label('Nama Pembimbing')
                    ->searchable()
                    ->sortable(),

                TextColumn::make('notes')
                    ->label('Keterangan')
                    ->limit(48)
                    ->wrap(),

                TextColumn::make('activity_photo')
                    ->label('Foto')
                    ->badge()
                    ->color(fn (?string $state): string => filled($state) ? 'info' : 'gray')
                    ->icon(fn (?string $state): ?string => filled($state) ? 'heroicon-o-arrow-down-tray' : null)
                    ->formatStateUsing(function (?string $state, PklMonitoringReport $record): ?string {
                        $count = count($record->getAllPhotoPaths());
                        if ($count === 0) {
                            return null;
                        }

                        return $count > 1 ? "Lihat {$count} Foto" : 'Download Foto';
                    })
                    ->placeholder('-')
                    ->toggleable()
                    ->action(
                        Action::make('view_monitoring_photo')
                            ->modalHeading(fn (PklMonitoringReport $record): string => 'Foto Monitoring PKL - '.($record->dudi?->name ?? 'DUDI'))
                            ->modalWidth('2xl')
                            ->modalSubmitAction(false)
                            ->modalCancelActionLabel('Tutup')
                            ->disabled(fn (PklMonitoringReport $record): bool => empty($record->getAllPhotoPaths()))
                            ->modalContent(fn (PklMonitoringReport $record) => view('filament.tables.partials.on-demand-photo-modal', [
                                'photoPaths' => $record->getAllPhotoPaths(),
                                'caption' => 'Foto Monitoring PKL '.($record->dudi?->name ?? ''),
                            ]))
                    ),

                TextColumn::make('submitted_at')
                    ->label('Waktu Kirim')
                    ->dateTime('d M Y H:i')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('stage')
                    ->label('Status Monitoring')
                    ->options(PklMonitoringReport::STAGES),

                SelectFilter::make('dudi_id')
                    ->label('Tempat PKL / DUDI')
                    ->options(fn (): array => static::getAccessibleDudiOptions(Auth::user())),

                Filter::make('period')
                    ->label('Bulan & Tahun')
                    ->form([
                        Select::make('month')
                            ->label('Bulan')
                            ->options([
                                1 => 'Januari',
                                2 => 'Februari',
                                3 => 'Maret',
                                4 => 'April',
                                5 => 'Mei',
                                6 => 'Juni',
                                7 => 'Juli',
                                8 => 'Agustus',
                                9 => 'September',
                                10 => 'Oktober',
                                11 => 'November',
                                12 => 'Desember',
                            ])
                            ->placeholder('Semua Bulan'),
                        Select::make('year')
                            ->label('Tahun')
                            ->options(function (): array {
                                $current = (int) now('Asia/Jakarta')->year;
                                $years = [];
                                for ($y = $current - 1; $y <= $current + 2; $y++) {
                                    $years[$y] = (string) $y;
                                }

                                return $years;
                            })
                            ->placeholder('Semua Tahun'),
                    ])
                    ->query(function (Builder $query, array $data): Builder {
                        return $query
                            ->when($data['month'] ?? null, fn (Builder $q, $month) => $q->whereMonth('date', (int) $month))
                            ->when($data['year'] ?? null, fn (Builder $q, $year) => $q->whereYear('date', (int) $year));
                    }),
            ])
            ->recordActions([
                ViewAction::make()->label('Detail'),
                Action::make('print_sheet')
                    ->label('Cetak Lembar')
                    ->icon('heroicon-o-printer')
                    ->color('success')
                    ->url(fn (PklMonitoringReport $record): string => route('pkl-monitoring-reports.print', array_filter([
                        'dudi_id' => $record->dudi_id,
                        'academic_year_id' => $record->academic_year_id,
                    ])))
                    ->openUrlInNewTab(),
                EditAction::make(),
                DeleteAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListPklMonitoringReports::route('/'),
            'create' => CreatePklMonitoringReport::route('/create'),
            'view' => ViewPklMonitoringReport::route('/{record}'),
            'edit' => EditPklMonitoringReport::route('/{record}/edit'),
        ];
    }
}
