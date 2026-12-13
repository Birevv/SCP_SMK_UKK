<?php

namespace App\Filament\Resources\PklPlacements;

use App\Filament\Resources\PklPlacements\Pages\CreatePklPlacement;
use App\Filament\Resources\PklPlacements\Pages\EditPklPlacement;
use App\Filament\Resources\PklPlacements\Pages\ListPklPlacements;
use App\Models\AcademicYear;
use App\Models\Dudi;
use App\Models\PklPlacement;
use App\Models\User;
use BackedEnum;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use UnitEnum;

class PklPlacementResource extends Resource
{
    protected static ?string $model = PklPlacement::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-map-pin';

    protected static UnitEnum|string|null $navigationGroup = 'Manajemen PKL';

    protected static ?int $navigationSort = 3;

    protected static ?string $modelLabel = 'Penempatan PKL';

    protected static ?string $pluralModelLabel = 'Penempatan PKL';

    protected static ?string $navigationLabel = 'Penempatan PKL';

    public static function shouldRegisterNavigation(): bool
    {
        return static::canViewAny();
    }

    public static function getEloquentQuery(): Builder
    {
        $query = parent::getEloquentQuery()->with([
            'student.classroom',
            'dudi',
            'supervisorTeacher',
            'academicYear',
        ]);

        /** @var User|null $user */
        $user = Auth::user();
        if (! $user) {
            return $query->whereRaw('1 = 0');
        }

        if ($user->hasAnyRole(['Super Admin', 'Waka Kurikulum'])
            || in_array($user->role?->name, ['Super Admin', 'Waka Kurikulum'], true)
            || $user->can('Create:PklPlacement')
            || $user->can('Update:PklPlacement')) {
            return $query;
        }

        if ($user->isIndustryMentor()) {
            $dudiIds = $user->getManagedDudiIds();

            return ! empty($dudiIds)
                ? $query->whereIn('dudi_id', $dudiIds)
                : $query->whereRaw('1 = 0');
        }

        if ($user->hasAnyRole(['Guru', 'Wali Kelas', 'Guru BK'])
            || in_array($user->role?->name, ['Guru', 'Wali Kelas', 'Guru BK'], true)) {
            return $query->where('supervisor_teacher_id', $user->id);
        }

        if ($user->hasRole('Siswa') || $user->role?->name === 'Siswa') {
            return $query->where('student_id', $user->id);
        }

        return $user->can('ViewAny:PklPlacement') ? $query : $query->whereRaw('1 = 0');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Select::make('student_id')
                    ->label('Siswa')
                    ->options(function (?PklPlacement $record): array {
                        return User::query()
                            ->where('users.status', 'Aktif')
                            ->whereHas('role', fn ($q) => $q->where('name', 'Siswa'))
                            ->where(function (Builder $q) use ($record): void {
                                $q->whereHas('classroom.classLevel', fn (Builder $cl) => $cl->where('name', 'XII')->orWhere('level', 12));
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
                    ->required()
                    ->rule(fn (Get $get, ?PklPlacement $record): \Closure => function (string $attribute, mixed $value, \Closure $fail) use ($get, $record): void {
                        if (! $value) {
                            return;
                        }

                        if (! $record || (int) $record->student_id !== (int) $value) {
                            $isGradeXII = User::query()
                                ->whereKey((int) $value)
                                ->whereHas('classroom.classLevel', fn (Builder $cl) => $cl->where('name', 'XII')->orWhere('level', 12))
                                ->exists();

                            if (! $isGradeXII) {
                                $fail('Hanya siswa kelas XII yang dapat didaftarkan pada Penempatan PKL.');

                                return;
                            }
                        }

                        if (($get('status') ?? 'Aktif') !== 'Aktif') {
                            return;
                        }

                        $academicYearId = $get('academic_year_id');
                        $duplicate = PklPlacement::query()
                            ->where('student_id', (int) $value)
                            ->where('status', 'Aktif')
                            ->when($academicYearId, fn (Builder $q) => $q->where('academic_year_id', (int) $academicYearId))
                            ->when($record, fn (Builder $q) => $q->where('id', '!=', $record->id))
                            ->exists();

                        if ($duplicate) {
                            $fail('Siswa ini sudah memiliki penempatan PKL berstatus Aktif pada tahun ajaran yang sama.');
                        }
                    }),

                Select::make('dudi_id')
                    ->label('Instansi / DUDI')
                    ->options(fn () => Dudi::where('is_active', true)->orderBy('name')->pluck('name', 'id'))
                    ->searchable()
                    ->preload()
                    ->required(),

                Select::make('supervisor_teacher_id')
                    ->label('Guru Pembimbing')
                    ->options(fn () => User::where('status', 'Aktif')
                        ->whereHas('role', fn ($q) => $q->whereIn('name', ['Guru', 'Wali Kelas', 'Guru BK', 'Waka Kurikulum']))
                        ->orderBy('full_name')
                        ->pluck('full_name', 'id'))
                    ->searchable()
                    ->preload(),

                Select::make('academic_year_id')
                    ->label('Tahun Ajaran')
                    ->options(fn () => AcademicYear::orderByDesc('is_active')->orderByDesc('id')->pluck('name', 'id'))
                    ->default(fn () => AcademicYear::getActiveId())
                    ->searchable(),

                DatePicker::make('start_date')
                    ->label('Tanggal Mulai PKL'),

                DatePicker::make('end_date')
                    ->label('Tanggal Selesai PKL')
                    ->afterOrEqual('start_date'),

                Select::make('status')
                    ->label('Status Penempatan')
                    ->options([
                        'Aktif' => 'Aktif',
                        'Selesai' => 'Selesai',
                        'Dibatalkan' => 'Dibatalkan',
                    ])
                    ->default('Aktif')
                    ->required(),

                Textarea::make('notes')
                    ->label('Catatan Penempatan')
                    ->rows(2)
                    ->columnSpanFull(),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('student.full_name')
                    ->label('Nama Siswa')
                    ->searchable()
                    ->sortable()
                    ->weight('semibold'),

                TextColumn::make('student.classroom.name')
                    ->label('Kelas')
                    ->badge()
                    ->color('info')
                    ->placeholder('-'),

                TextColumn::make('dudi.name')
                    ->label('Tempat PKL / DUDI')
                    ->searchable()
                    ->sortable(),

                TextColumn::make('supervisorTeacher.full_name')
                    ->label('Guru Pembimbing')
                    ->placeholder('-')
                    ->searchable()
                    ->sortable(),

                TextColumn::make('status')
                    ->label('Status')
                    ->badge()
                    ->color(fn (string $state): string => match ($state) {
                        'Aktif' => 'success',
                        'Selesai' => 'info',
                        'Dibatalkan' => 'danger',
                        default => 'gray',
                    }),
            ])
            ->filters([
                SelectFilter::make('dudi_id')
                    ->label('DUDI')
                    ->visible(function (): bool {
                        /** @var User|null $user */
                        $user = Auth::user();
                        if (! $user) {
                            return false;
                        }

                        if ($user->isIndustryMentor()) {
                            return count($user->getManagedDudiIds()) > 1;
                        }

                        return true;
                    })
                    ->relationship('dudi', 'name', function (Builder $query): Builder {
                        /** @var User|null $user */
                        $user = Auth::user();
                        if (! $user) {
                            return $query->whereRaw('1 = 0');
                        }

                        $isAdmin = $user->hasAnyRole(['Super Admin', 'Waka Kurikulum'])
                            || in_array($user->role?->name, ['Super Admin', 'Waka Kurikulum'], true);

                        if ($isAdmin) {
                            return $query->orderBy('name');
                        }

                        if ($user->isIndustryMentor()) {
                            $dudiIds = $user->getManagedDudiIds();

                            return ! empty($dudiIds)
                                ? $query->whereIn('dudis.id', $dudiIds)->orderBy('name')
                                : $query->whereRaw('1 = 0');
                        }

                        return $query->whereHas(
                            'placements',
                            fn (Builder $q) => $q->where('supervisor_teacher_id', $user->id)
                        )->orderBy('name');
                    }),
                SelectFilter::make('supervisor_teacher_id')
                    ->label('Guru Pembimbing')
                    ->visible(function (): bool {
                        /** @var User|null $user */
                        $user = Auth::user();
                        if (! $user) {
                            return false;
                        }

                        $isAdmin = $user->hasAnyRole(['Super Admin', 'Waka Kurikulum'])
                            || in_array($user->role?->name, ['Super Admin', 'Waka Kurikulum'], true);

                        return $isAdmin || $user->isIndustryMentor();
                    })
                    ->relationship('supervisorTeacher', 'full_name', function (Builder $query): Builder {
                        /** @var User|null $user */
                        $user = Auth::user();
                        if (! $user) {
                            return $query->whereRaw('1 = 0');
                        }

                        $isAdmin = $user->hasAnyRole(['Super Admin', 'Waka Kurikulum'])
                            || in_array($user->role?->name, ['Super Admin', 'Waka Kurikulum'], true);

                        if ($isAdmin) {
                            return $query->whereHas('supervisedPklPlacements')
                                ->orderBy('full_name');
                        }

                        if ($user->isIndustryMentor()) {
                            $dudiIds = $user->getManagedDudiIds();

                            return ! empty($dudiIds)
                                ? $query->whereHas(
                                    'supervisedPklPlacements',
                                    fn (Builder $q) => $q->whereIn('dudi_id', $dudiIds)->where('status', '!=', 'Dibatalkan')
                                )->orderBy('full_name')
                                : $query->whereRaw('1 = 0');
                        }

                        return $query->whereKey($user->id);
                    }),
                SelectFilter::make('status')
                    ->label('Status')
                    ->options([
                        'Aktif' => 'Aktif',
                        'Selesai' => 'Selesai',
                        'Dibatalkan' => 'Dibatalkan',
                    ]),
            ])
            ->recordActions([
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
            'index' => ListPklPlacements::route('/'),
            'create' => CreatePklPlacement::route('/create'),
            'edit' => EditPklPlacement::route('/{record}/edit'),
        ];
    }
}
