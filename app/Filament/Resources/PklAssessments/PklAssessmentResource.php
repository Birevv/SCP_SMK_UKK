<?php

namespace App\Filament\Resources\PklAssessments;

use App\Filament\Resources\PklAssessments\Pages\CreatePklAssessment;
use App\Filament\Resources\PklAssessments\Pages\EditPklAssessment;
use App\Filament\Resources\PklAssessments\Pages\ListPklAssessments;
use App\Models\PklAssessment;
use App\Models\PklPlacement;
use App\Models\User;
use App\Services\PklService;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Fieldset;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Components\View;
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

    protected static ?int $navigationSort = 6;

    protected static ?string $modelLabel = 'Raport PKL';

    protected static ?string $pluralModelLabel = 'Raport PKL';

    protected static ?string $navigationLabel = 'Raport PKL';

    public static function resolvePlacementForForm(mixed $placementId): ?PklPlacement
    {
        $id = is_numeric($placementId) ? (int) $placementId : null;
        if (! $id) {
            return null;
        }

        /** @var User|null $user */
        $user = Auth::user();
        if (! $user) {
            return null;
        }

        $query = PklPlacement::with([
            'student.classroom.major',
            'student.classroom.classLevel',
            'dudi',
            'supervisorTeacher',
        ])->whereKey($id);

        $isAdmin = $user->hasAnyRole(['Super Admin', 'Waka Kurikulum'])
            || in_array($user->role?->name, ['Super Admin', 'Waka Kurikulum'], true);

        if (! $isAdmin) {
            if ($user->isIndustryMentor()) {
                $dudiIds = $user->getManagedDudiIds();
                if (empty($dudiIds)) {
                    return null;
                }
                $query->whereIn('dudi_id', $dudiIds);
            } elseif ($user->isPklSupervisor()) {
                $query->where('supervisor_teacher_id', $user->id);
            } elseif ($user->hasRole('Siswa') || $user->role?->name === 'Siswa') {
                $query->where('student_id', $user->id);
            } else {
                return null;
            }
        }

        return $query->first();
    }

    public static function shouldRegisterNavigation(): bool
    {
        return static::canViewAny();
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
            $dudiIds = $user->getManagedDudiIds();

            return ! empty($dudiIds)
                ? $query->whereHas('placement', fn (Builder $q) => $q->whereIn('dudi_id', $dudiIds))
                : $query->whereRaw('1 = 0');
        }

        if ($user->isPklSupervisor()) {
            return $query->whereHas('placement', fn (Builder $q) => $q->where('supervisor_teacher_id', $user->id));
        }

        if ($user->hasRole('Siswa') || $user->role?->name === 'Siswa') {
            return $query->whereHas('placement', fn (Builder $q) => $q->where('student_id', $user->id));
        }

        if ($user->hasAnyRole(['Guru', 'Wali Kelas', 'Guru BK'])
            || in_array($user->role?->name, ['Guru', 'Wali Kelas', 'Guru BK'], true)) {
            return $query->whereRaw('1 = 0');
        }

        return $user->can('ViewAny:PklAssessment') ? $query : $query->whereRaw('1 = 0');
    }

    public static function form(Schema $schema): Schema
    {
        $objectiveComponents = [];

        foreach (PklAssessment::LEARNING_OBJECTIVES as $objective) {
            $objectiveComponents[] = Fieldset::make("Tujuan Pembelajaran {$objective['number']}")
                ->schema([
                    Grid::make(12)
                        ->schema([
                            TextInput::make($objective['score_column'])
                                ->label('Skor')
                                ->suffix('/ 100')
                                ->numeric()
                                ->minValue(0)
                                ->maxValue(100)
                                ->default(100)
                                ->required()
                                ->live(onBlur: true)
                                ->helperText(fn (Get $get): string => 'Kategori: '.PklAssessment::resolvePredicate((float) ($get($objective['score_column']) ?? 0)))
                                ->columnSpan(['default' => 12, 'md' => 3]),

                            Textarea::make($objective['description_column'])
                                ->label($objective['title'])
                                ->placeholder(fn (Get $get): string => PklAssessment::resolveDefaultObjectiveDescription(
                                    $objective['number'],
                                    (float) ($get($objective['score_column']) ?? 0)
                                ))
                                ->helperText('Jika dikosongkan, cetak raport otomatis menggunakan deskripsi capaian sesuai rentang skor di atas.')
                                ->rows(2)
                                ->columnSpan(['default' => 12, 'md' => 9]),
                        ])
                        ->columnSpanFull(),
                ])
                ->columnSpanFull();
        }

        return $schema
            ->components([
                Section::make('Identitas Peserta Didik & Penempatan PKL')
                    ->icon('heroicon-o-identification')
                    ->description('Data peserta didik, konsentrasi keahlian, tempat PKL, tanggal PKL dari kalender akademik, dan nama pembimbing diisi otomatis.')
                    ->schema([
                        Select::make('pkl_placement_id')
                            ->label('Siswa & Penempatan PKL')
                            ->options(function (?PklAssessment $record): array {
                                /** @var User|null $user */
                                $user = Auth::user();
                                $query = PklPlacement::query()
                                    ->where('pkl_placements.status', '!=', 'Dibatalkan')
                                    ->leftJoin('users', 'users.id', '=', 'pkl_placements.student_id')
                                    ->leftJoin('classrooms', 'classrooms.id', '=', 'users.classroom_id')
                                    ->leftJoin('dudis', 'dudis.id', '=', 'pkl_placements.dudi_id');

                                if ($user && $user->isIndustryMentor()) {
                                    $dudiIds = $user->getManagedDudiIds();
                                    $query->whereIn('pkl_placements.dudi_id', $dudiIds);
                                } elseif ($user
                                    && ! ($user->hasAnyRole(['Super Admin', 'Waka Kurikulum']) || in_array($user->role?->name, ['Super Admin', 'Waka Kurikulum'], true))
                                    && $user->isPklSupervisor()) {
                                    $query->where('pkl_placements.supervisor_teacher_id', $user->id);
                                }

                                if (! $record) {
                                    $query->whereDoesntHave('assessment');
                                }

                                return $query
                                    ->orderBy('users.full_name')
                                    ->toBase()
                                    ->get([
                                        'pkl_placements.id',
                                        'users.full_name as student_name',
                                        'classrooms.name as classroom_name',
                                        'dudis.name as dudi_name',
                                    ])
                                    ->mapWithKeys(function ($p): array {
                                        $studentName = $p->student_name ?? 'Siswa';
                                        $className = $p->classroom_name;
                                        $dudiName = $p->dudi_name ?? 'DUDI';
                                        $label = $className
                                            ? "{$studentName} ({$className}) - {$dudiName}"
                                            : "{$studentName} - {$dudiName}";

                                        return [(int) $p->id => $label];
                                    })
                                    ->all();
                            })
                            ->searchable()
                            ->preload()
                            ->optionsLimit(500)
                            ->live()
                            ->afterStateUpdated(function ($state, Set $set): void {
                                $placement = static::resolvePlacementForForm($state);
                                $set('instructor_name', $placement?->dudi?->contact_person ?: null);
                            })
                            ->required()
                            ->unique(
                                table: PklAssessment::class,
                                column: 'pkl_placement_id',
                                ignoreRecord: true
                            )
                            ->validationMessages([
                                'unique' => 'Nilai Raport PKL untuk penempatan siswa ini sudah pernah diinput.',
                            ])
                            ->rule(fn (): \Closure => function (string $attribute, mixed $value, \Closure $fail): void {
                                $placement = PklPlacement::find((int) $value);
                                if (! $placement || $placement->status === 'Dibatalkan') {
                                    $fail('Penempatan PKL tidak valid atau sudah dibatalkan.');

                                    return;
                                }

                                /** @var User|null $user */
                                $user = Auth::user();
                                if ($user && $user->isIndustryMentor()) {
                                    $allowed = in_array((int) $placement->dudi_id, $user->getManagedDudiIds(), true);
                                    if (! $allowed) {
                                        $fail('Anda tidak memiliki izin menilai siswa dari DUDI lain.');
                                    }
                                }
                            })
                            ->disabledOn('edit')
                            ->columnSpanFull(),

                        View::make('filament.resources.pkl-assessments.partials.placement-summary-card')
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
                    ->icon('heroicon-o-clipboard-document-check')
                    ->description('Masukkan skor (0-100) dan keterangan capaian untuk setiap tujuan pembelajaran berdasarkan lembar observasi PKL peserta didik.')
                    ->schema([
                        View::make('filament.resources.pkl-assessments.partials.score-range-guide')
                            ->columnSpanFull(),

                        ...$objectiveComponents,

                        View::make('filament.resources.pkl-assessments.partials.score-summary-bar')
                            ->columnSpanFull(),
                    ])
                    ->columnSpanFull(),

                Section::make('Catatan dari Pembimbing Dunia Kerja')
                    ->icon('heroicon-o-chat-bubble-bottom-center-text')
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
                    ->color(fn (?string $state): string => PklAssessment::resolveBadgeColor($state)),

                TextColumn::make('assessed_at')
                    ->label('Tanggal Dinilai')
                    ->date('d M Y')
                    ->sortable(),
            ])
            ->filters([
                SelectFilter::make('dudi_id')
                    ->label('Tempat PKL / DUDI')
                    ->visible(function (): bool {
                        /** @var User|null $user */
                        $user = Auth::user();
                        if (! $user) {
                            return false;
                        }

                        if ($user->hasRole('Siswa') || $user->role?->name === 'Siswa') {
                            return false;
                        }

                        if ($user->isIndustryMentor()) {
                            return count($user->getManagedDudiIds()) > 1;
                        }

                        return true;
                    })
                    ->relationship('placement.dudi', 'name', function (Builder $query): Builder {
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

                        if ($user->isPklSupervisor()) {
                            return $query->whereHas(
                                'placements',
                                fn (Builder $q) => $q->where('supervisor_teacher_id', $user->id)->where('status', '!=', 'Dibatalkan')
                            )->orderBy('name');
                        }

                        return $query->whereRaw('1 = 0');
                    }),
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
