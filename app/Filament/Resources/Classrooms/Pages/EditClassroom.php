<?php

namespace App\Filament\Resources\Classrooms\Pages;

use App\Filament\Concerns\HasEditConfirmation;
use App\Filament\Resources\Classrooms\ClassroomResource;
use App\Filament\Resources\Classrooms\RelationManagers\UsersRelationManager;
use Filament\Actions\DeleteAction;
use App\Filament\Concerns\PreservesListPaginationOnRedirect;
use Filament\Resources\Pages\EditRecord;

class EditClassroom extends EditRecord
{
    use PreservesListPaginationOnRedirect;
    use HasEditConfirmation;

    protected static string $resource = ClassroomResource::class;

    protected static ?string $title = 'Edit Kelas';

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make(),
        ];
    }

    public function getRelationManagers(): array
    {
        return [
            UsersRelationManager::class,
        ];
    }
}
