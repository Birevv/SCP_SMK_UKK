<?php

namespace App\Filament\Resources\Rombels\Pages;

use App\Filament\Concerns\HasEditConfirmation;
use App\Filament\Resources\Rombels\RombelResource;
use Filament\Actions\DeleteAction;
use App\Filament\Concerns\PreservesListPaginationOnRedirect;
use Filament\Resources\Pages\EditRecord;

class EditRombel extends EditRecord
{
    use PreservesListPaginationOnRedirect;
    use HasEditConfirmation;

    protected static string $resource = RombelResource::class;

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make(),
        ];
    }
}
