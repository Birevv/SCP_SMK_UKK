<?php

namespace App\Filament\Resources\PklAssessments;

use App\Filament\Resources\PklAssessments\Pages\CreatePklAssessment;
use App\Filament\Resources\PklAssessments\Pages\EditPklAssessment;
use App\Filament\Resources\PklAssessments\Pages\ListPklAssessments;
use App\Models\PklAssessment;
use App\Models\PklPlacement;
use App\Models\User;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use UnitEnum;

class PklAssessmentResource extends Resource
{
    protected static ?string $model = PklAssessment::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-academic-cap';

    protected static UnitEnum|string|null $navigationGroup = 'Manajemen PKL';

    protected static ?int $navigationSort = 5;

    protected static ?string $modelLabel = 'Raport PKL';

    protected static ?string $pluralModelLabel = 'Raport PKL';

    protected static ?string $navigationLabel = 'Raport PKL';

    /** @var array<int, PklPlacement|null> */
    protected static array $placementCache = [];

    protected static function resolvePlacementForForm(mixed $placementId): ?PklPlacement
    {
        $id = is_numeric($placementId) ? (int) $placementId : null;
        if (! $id) {
            return null;
        }

        if (! array_key_exists($id, static::$placementCache)) {
            static::$placementCache[$id] = PklPlacement::with([
                'student.classroom.major',
                'dudi',
                'supervisorTeacher',
            ])->find($id);
        }

        return static::$placementCache[$id];
    }

    public static function shouldRegisterNavigation(): bool
    {
        /** @var User|null $user */
        $user = Auth::user();
        if (! $user) {
            return false;
        }

        if ($user->hasAnyRole(['Super Admin', 'Waka Kurikulum'])
            || in_array($user->role?->name, ['Super Admin', 'Waka Kurikulum'], true)) {
            return true;
        }

        if ($user->isIndustryMentor() || $user->isPklSupervisor()) {
            return true;
        }

        if ($user->hasRole('Siswa') || $user->role?->name === 'Siswa') {
            return $user->pklPlacements()->exists();
        }

        return false;
    }

    public static function getEloquentQuery(): Builder
    {
        $query = parent::getEloquentQuery()->with([
            'placement.student.classroom.major',
            'placement.dudi',
            'placement.supervisorTeacher',
            'grader',
        ]);

        /** @var User|null $user */
        $user = Auth::user();
        if (! $user) {
            return $query->whereRaw('1 = 0');
        }

        if ($user->hasAnyRole(['Super Admin', 'Waka Kurikulum'])
            || in_array($user->role?->name, ['Super Admin', 'Waka Kurikulum'], true)) {
            return $query;
        }

        if ($user->isIndustryMentor()) {
            $dudiIds = $user->managedDudis()->pluck('id')->all();

            return ! empty($dudiIds)
                ? $query->whereHas('placement', fn (Builder $q) => $q->whereIn('dudi_id', $dudiIds))
                : $query->whereRaw('1 = 0');
        }

        if ($user->isPklSupervisor()) {
            return $query->whereHas('placement', fn (Builder $q) => $q->where('supervisor_teacher_id', $user->id));
        }

        return $query->whereHas('placement', fn (Builder $q) => $q->where('student_id', $user->id));
    }

    public static function form(Schema $schema): Schema
    {
        $objectiveComponents = [];

        foreach (PklAssessment::LEARNING_OBJECTIVES as $objective) {
            $objectiveComponents[] = Grid::make(12)
                ->schema([
                    TextInput::make($objective['score_column'])
                        ->label("TP {$objective['number']} - Skor (0-100)")
                        ->numeric()
                        ->minValue(0)
                        ->maxValue(100)
                        ->default(85)
                        ->required()
                        ->live(onBlur: true)
                        ->columnSpan(['default' => 12, 'md' => 3]),

                    Textarea::make($objective['description_column'])
                        ->label("{$objective['number']}. {$objective['title']}")
                        ->placeholder('Dipindah dari lembar observasi PKL peserta didik...')
                        ->rows(2)
                        ->columnSpan(['default' => 12, 'md' => 9]),
                ]);
        }

        return $schema
            ->components([
                Section::make('Identitas Peserta Didik & Penempatan PKL')
                    ->description('Data peserta didik, konsentrasi keahlian, tempat PKL, periode, dan nama pembimbing diisi otomatis dari Data Industri dan Data Penempatan PKL.')
                    ->schema([
                        Select::make('pkl_placement_id')
                            ->label('Siswa & Penempatan PKL')
                            ->options(function (?PklAssessment $record): array {
                                /** @var User|null $user */
                                $user = Auth::user();
                                $query = PklPlacement::with(['student.classroom', 'dudi'])
                                    ->where('status', '!=', 'Dibatalkan');

                                if ($user && $user->isIndustryMentor()) {
                                    $dudiIds = $user->managedDudis()->pluck('id')->all();
                                    $query->whereIn('dudi_id', $dudiIds);
                                }

                                if (! $record) {
                                    $query->whereDoesntHave('assessment');
                                }

                                return $query->get()
                                    ->mapWithKeys(function (PklPlacement $p): array {
                                        $studentName = $p->student?->full_name ?? 'Siswa';
                                        $className = $p->student?->classroom?->name;
                                        $dudiName = $p->dudi?->name ?? 'DUDI';
                                        $label = $className
                                            ? "{$studentName} ({$className}) - {$dudiName}"
                                            : "{$studentName} - {$dudiName}";

                                        return [$p->id => $label];
                                    })
                                    ->all();
                            })
                            ->searchable()
                            ->preload()
                            ->live()
                            ->afterStateUpdated(function ($state, Set $set, Get $get): void {
                                $placement = static::resolvePlacementForForm($state);
                                if ($placement && blank($get('instructor_name')) && filled($placement->dudi?->contact_person)) {
                                    $set('instructor_name', $placement->dudi->contact_person);
                                }
                            })
                            ->required()
                            ->disabledOn('edit')
                            ->columnSpanFull(),

                        Grid::make(['default' => 1, 'md' => 2])
                            ->schema([
                                TextEntry::make('auto_student_name')
                                    ->label('Nama Peserta Didik')
                                    ->state(fn (Get $get): string => static::resolvePlacementForForm($get('pkl_placement_id'))?->student?->full_name ?? '-'),

                                TextEntry::make('auto_student_nisn')
                                    ->label('NISN')
                                    ->state(fn (Get $get): string => static::resolvePlacementForForm($get('pkl_placement_id'))?->student?->identity_number ?? '-'),

                                TextEntry::make('auto_student_class')
                                    ->label('Kelas')
                                    ->state(fn (Get $get): string => static::resolvePlacementForForm($get('pkl_placement_id'))?->student?->classroom?->name ?? '-'),

                                TextEntry::make('auto_program_keahlian')
                                    ->label('Program Keahlian')
                                    ->state(fn (Get $get): string => PklAssessment::resolveProgramKeahlian(
                                        static::resolvePlacementForForm($get('pkl_placement_id'))?->student?->classroom?->major
                                    )),

                                TextEntry::make('auto_konsentrasi_keahlian')
                                    ->label('Konsentrasi Keahlian')
                                    ->state(fn (Get $get): string => static::resolvePlacementForForm($get('pkl_placement_id'))?->student?->classroom?->major?->name ?? '-'),

                                TextEntry::make('auto_dudi_name')
                                    ->label('Tempat PKL')
                                    ->state(fn (Get $get): string => static::resolvePlacementForForm($get('pkl_placement_id'))?->dudi?->name ?? '-'),

                                TextEntry::make('auto_pkl_dates')
                                    ->label('Tanggal PKL')
                                    ->state(function (Get $get): string {
                                        $placement = static::resolvePlacementForForm($get('pkl_placement_id'));
                                        if (! $placement?->start_date && ! $placement?->end_date) {
                                            return '-';
                                        }

                                        $start = $placement->start_date
                                            ? $placement->start_date->locale('id')->translatedFormat('d M Y')
                                            : '-';
                                        $end = $placement->end_date
                                            ? $placement->end_date->locale('id')->translatedFormat('d M Y')
                                            : '-';

                                        return "Mulai: {$start} | Selesai: {$end}";
                                    }),

                                TextEntry::make('auto_supervisor_name')
                                    ->label('Nama Pembimbing')
                                    ->state(fn (Get $get): string => static::resolvePlacementForForm($get('pkl_placement_id'))?->supervisorTeacher?->full_name ?? '-'),
                            ])
                            ->visible(fn (Get $get): bool => filled($get('pkl_placement_id')))
                            ->columnSpanFull(),

                        TextInput::make('instructor_name')
                            ->label('Nama Instruktur')
                            ->placeholder('Masukkan nama lengkap instruktur di tempat PKL')
                            ->helperText('Diinput oleh instruktur / pembimbing dunia kerja. Terisi awal dari PIC DUDI jika tersedia dan dapat diubah sesuai instruktur lapangan.')
                            ->maxLength(150)
                            ->required()
                            ->columnSpanFull(),
                    ])
                    ->columnSpanFull(),

                Section::make('Penilaian Tujuan Pembelajaran PKL')
                    ->description('Masukkan skor (0-100) dan deskripsi capaian untuk setiap tujuan pembelajaran berdasarkan lembar observasi PKL peserta didik.')
                    ->schema([
                        ...$objectiveComponents,

                        Grid::make(['default' => 1, 'md' => 2])
                            ->schema([
                                TextEntry::make('preview_final_score')
                                    ->label('Rata-Rata Skor (Otomatis)')
                                    ->state(function (Get $get): string {
                                        $scores = [
                                            (int) ($get('discipline_score') ?? 0),
                                            (int) ($get('teamwork_score') ?? 0),
                                            (int) ($get('initiative_score') ?? 0),
                                            (int) ($get('responsibility_score') ?? 0),
                                            (int) ($get('technical_score') ?? 0),
                                        ];

                                        return number_format(round(array_sum($scores) / count($scores), 2), 2);
                                    }),

                                TextEntry::make('preview_predicate')
                                    ->label('Predikat (Otomatis)')
                                    ->state(function (Get $get): string {
                                        $scores = [
                                            (int) ($get('discipline_score') ?? 0),
                                            (int) ($get('teamwork_score') ?? 0),
                                            (int) ($get('initiative_score') ?? 0),
                                            (int) ($get('responsibility_score') ?? 0),
                                            (int) ($get('technical_score') ?? 0),
                                        ];

                                        $avg = round(array_sum($scores) / count($scores), 2);

                                        return PklAssessment::resolvePredicate($avg);
                                    }),
                            ])
                            ->columnSpanFull(),
                    ])
                    ->columnSpanFull(),

                Section::make('Catatan dari Pembimbing Dunia Kerja')
                    ->schema([
                        Textarea::make('industry_notes')
                            ->label('Catatan')
                            ->rows(4)
                            ->placeholder('Tuliskan catatan sikap kerja, capaian kompetensi, atau saran pengembangan peserta didik selama PKL...')
                            ->helperText('Akan dicetak pada Kolom Catatan dari Pembimbing Dunia Kerja di lembar Raport PKL.')
                            ->columnSpanFull(),
                    ])
                    ->columnSpanFull(),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('placement.student.full_name')
                    ->label('Nama Peserta Didik')
                    ->searchable()
                    ->sortable()
                    ->weight('semibold'),

                TextColumn::make('placement.student.classroom.name')
                    ->label('Kelas')
                    ->badge()
                    ->color('info')
                    ->placeholder('-'),

                TextColumn::make('placement.student.classroom.major.name')
                    ->label('Konsentrasi Keahlian')
                    ->placeholder('-')
                    ->toggleable(),

                TextColumn::make('placement.dudi.name')
                    ->label('Tempat PKL')
                    ->searchable()
                    ->sortable(),

                TextColumn::make('instructor_name')
                    ->label('Nama Instruktur')
                    ->state(fn (PklAssessment $record): string => $record->getResolvedInstructorName())
                    ->searchable()
                    ->placeholder('-'),

                TextColumn::make('placement.supervisorTeacher.full_name')
                    ->label('Nama Pembimbing')
                    ->placeholder('-')
                    ->toggleable(isToggledHiddenByDefault: true),

                TextColumn::make('final_score')
                    ->label('Nilai Akhir')
                    ->badge()
                    ->color('primary')
                    ->sortable(),

                TextColumn::make('predicate')
                    ->label('Predikat')
                    ->badge()
                    ->color(fn (?string $state): string => match (true) {
                        str_starts_with((string) $state, 'A') => 'success',
                        str_starts_with((string) $state, 'B') => 'info',
                        str_starts_with((string) $state, 'C') => 'warning',
                        default => 'danger',
                    }),

                TextColumn::make('assessed_at')
                    ->label('Tanggal Dinilai')
                    ->date('d M Y')
                    ->sortable(),
            ])
            ->filters([
                SelectFilter::make('dudi_id')
                    ->label('Tempat PKL / DUDI')
                    ->relationship('placement.dudi', 'name'),
            ])
            ->recordActions([
                Action::make('print_raport')
                    ->label('Cetak Raport')
                    ->icon('heroicon-o-printer')
                    ->color('success')
                    ->url(fn (PklAssessment $record): string => route('pkl-assessments.print', $record))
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
            'index' => ListPklAssessments::route('/'),
            'create' => CreatePklAssessment::route('/create'),
            'edit' => EditPklAssessment::route('/{record}/edit'),
        ];
    }
}
