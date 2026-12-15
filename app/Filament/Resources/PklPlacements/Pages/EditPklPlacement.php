<?php

namespace App\Filament\Resources\PklPlacements\Pages;

use App\Filament\Resources\PklPlacements\PklPlacementResource;
use Filament\Actions\DeleteAction;
use App\Filament\Concerns\PreservesListPaginationOnRedirect;
use Filament\Resources\Pages\EditRecord;

class EditPklPlacement extends EditRecord
{
    use PreservesListPaginationOnRedirect;
    protected static string $resource = PklPlacementResource::class;

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make(),
        ];
    }
}
