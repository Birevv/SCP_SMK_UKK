<?php

namespace App\Filament\Resources\PklJournals;

use App\Filament\Resources\PklJournals\Pages\CreatePklJournal;
use App\Filament\Resources\PklJournals\Pages\EditPklJournal;
use App\Filament\Resources\PklJournals\Pages\ListPklJournals;
use App\Filament\Resources\PklJournals\Pages\ViewPklJournal;
use App\Filament\Resources\PklJournals\Schemas\PklJournalForm;
use App\Filament\Resources\PklJournals\Tables\PklJournalsTable;
use App\Models\PklJournal;
use App\Models\User;
use App\Services\PklService;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use UnitEnum;

class PklJournalResource extends Resource
{
    protected static ?string $model = PklJournal::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-briefcase';

    protected static UnitEnum|string|null $navigationGroup = 'Manajemen PKL';

    protected static ?int $navigationSort = 4;

    protected static ?string $modelLabel = 'Jurnal Siswa PKL';

    protected static ?string $pluralModelLabel = 'Jurnal Siswa PKL';

    protected static ?string $navigationLabel = 'Jurnal Siswa PKL';

    protected static ?string $pluralLabel = 'Jurnal Siswa PKL';

    /**
     * Validasi/persetujuan Jurnal Siswa PKL hanya dapat dilakukan oleh Pembimbing Industri (DUDI)
     * yang mengelola instansi tempat siswa ditempatkan. Guru tidak dapat menyetujui jurnal siswa.
     */
    public static function canUserValidateRecord(?User $user, PklJournal $record): bool
    {
        if (! $user || ! $user->isIndustryMentor()) {
            return false;
        }

        $dudiIds = $user->getManagedDudiIds();
        if (empty($dudiIds)) {
            return false;
        }

        if ($record->dudi_id && in_array($record->dudi_id, $dudiIds, true)) {
            return ! $record->pkl_placement_id || $record->placement?->status !== 'Dibatalkan';
        }

        return $record->dudi_id === null
            && (bool) $record->student?->pklPlacements()
                ->whereIn('dudi_id', $dudiIds)
                ->where('status', '!=', 'Dibatalkan')
                ->exists();
    }

    public static function shouldRegisterNavigation(): bool
    {
        /** @var User|null $user */
        $user = Auth::user();
        if (! $user) {
            return false;
        }

        if ($user->hasAnyRole(['Super Admin', 'Waka Kurikulum', 'Wali Kelas', 'Pembimbing Industri'])
            || in_array($user->role?->name, ['Super Admin', 'Waka Kurikulum', 'Wali Kelas', 'Pembimbing Industri'], true)) {
            return true;
        }

        if ($user->isPklSupervisor()) {
            return true;
        }

        if ($user->hasRole('Siswa') || $user->role?->name === 'Siswa') {
            return app(PklService::class)->isStudentInPklWindow($user)
                || $user->hasPklJournals();
        }

        return false;
    }

    public static function getEloquentQuery(): Builder
    {
        $query = parent::getEloquentQuery()->with([
            'student',
            'classroom.classLevel',
            'classroom.major',
            'academicEvent',
            'dudi',
            'placement.supervisorTeacher',
        ]);

        /** @var User|null $user */
        $user = Auth::user();

        if (! $user) {
            return $query->whereRaw('1 = 0');
        }

        $isSchoolAdmin = $user->hasAnyRole(['Super Admin', 'Waka Kurikulum'])
            || in_array($user->role?->name, ['Super Admin', 'Waka Kurikulum'], true);

        if ($isSchoolAdmin) {
            return $query;
        }

        if ($user->isIndustryMentor()) {
            $dudiIds = $user->getManagedDudiIds();
            if (empty($dudiIds)) {
                return $query->whereRaw('1 = 0');
            }

            return $query->where(function (Builder $q) use ($dudiIds) {
                $q->where(function (Builder $byDudi) use ($dudiIds) {
                    $byDudi->whereIn('dudi_id', $dudiIds)
                        ->where(function (Builder $pl) {
                            $pl->whereNull('pkl_placement_id')
                                ->orWhereHas('placement', fn (Builder $p) => $p->where('status', '!=', 'Dibatalkan'));
                        });
                })->orWhere(function (Builder $legacy) use ($dudiIds) {
                    $legacy->whereNull('dudi_id')
                        ->whereHas('student.pklPlacements', fn (Builder $sub) => $sub
                            ->whereIn('dudi_id', $dudiIds)
                            ->where('status', '!=', 'Dibatalkan'));
                });
            });
        }

        $isWaliKelas = $user->hasRole('Wali Kelas') || $user->role?->name === 'Wali Kelas';
        $isSupervisor = $user->isPklSupervisor();

        if ($isWaliKelas || $isSupervisor) {
            $classroomIds = [];
            if ($isWaliKelas) {
                $classroomIds = $user->getPivotClassroomIds();
                if ($user->classroom_id) {
                    $classroomIds[] = $user->classroom_id;
                }
                $classroomIds = array_unique($classroomIds);
            }

            $supervisedStudentIds = $isSupervisor
                ? $user->supervisedPklPlacements()
                    ->where('status', '!=', 'Dibatalkan')
                    ->pluck('student_id')
                    ->unique()
                    ->all()
                : [];

            if (empty($classroomIds) && empty($supervisedStudentIds)) {
                return $query->whereRaw('1 = 0');
            }

            return $query->where(function (Builder $q) use ($classroomIds, $supervisedStudentIds) {
                if (! empty($classroomIds)) {
                    $q->whereIn('classroom_id', $classroomIds);
                }
                if (! empty($supervisedStudentIds)) {
                    $method = empty($classroomIds) ? 'whereIn' : 'orWhereIn';
                    $q->{$method}('student_id', $supervisedStudentIds);
                }
            });
        }

        return $query->where('student_id', $user->id);
    }

    public static function form(Schema $schema): Schema
    {
        return PklJournalForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return PklJournalsTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListPklJournals::route('/'),
            'create' => CreatePklJournal::route('/create'),
            'view' => ViewPklJournal::route('/{record}'),
            'edit' => EditPklJournal::route('/{record}/edit'),
        ];
    }
}
