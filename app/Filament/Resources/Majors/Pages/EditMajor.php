<?php

namespace App\Filament\Resources\Majors\Pages;

use App\Filament\Concerns\HasEditConfirmation;
use App\Filament\Resources\Majors\MajorResource;
use Filament\Actions\DeleteAction;
use App\Filament\Concerns\PreservesListPaginationOnRedirect;
use Filament\Resources\Pages\EditRecord;

class EditMajor extends EditRecord
{
    use PreservesListPaginationOnRedirect;
    use HasEditConfirmation;

    protected static string $resource = MajorResource::class;

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make(),
        ];
    }
}
