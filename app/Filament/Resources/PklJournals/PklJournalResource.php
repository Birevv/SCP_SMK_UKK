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

    protected static UnitEnum|string|null $navigationGroup = 'Manajemen Akademik';

    protected static ?string $modelLabel = 'Jurnal PKL';

    protected static ?string $pluralModelLabel = 'Jurnal PKL';

    protected static ?string $navigationLabel = 'Jurnal PKL';

    protected static ?string $pluralLabel = 'Jurnal PKL';

    public static function shouldRegisterNavigation(): bool
    {
        /** @var User|null $user */
        $user = Auth::user();
        if (! $user) {
            return false;
        }

        if ($user->hasAnyRole(['Super Admin', 'Waka Kurikulum', 'Wali Kelas'])
            || in_array($user->role?->name, ['Super Admin', 'Waka Kurikulum', 'Wali Kelas'], true)) {
            return true;
        }

        if ($user->hasRole('Siswa') || $user->role?->name === 'Siswa') {
            return app(PklService::class)->isStudentInPklWindow($user);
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

        if ($user->hasRole('Wali Kelas') || $user->role?->name === 'Wali Kelas') {
            $classroomIds = $user->classrooms()->pluck('classrooms.id')->toArray();
            if ($user->classroom_id) {
                $classroomIds[] = $user->classroom_id;
            }

            return ! empty($classroomIds)
                ? $query->whereIn('classroom_id', array_unique($classroomIds))
                : $query->whereRaw('1 = 0');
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
