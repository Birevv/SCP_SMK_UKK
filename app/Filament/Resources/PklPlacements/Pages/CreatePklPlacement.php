<?php

namespace App\Filament\Resources\PklPlacements\Pages;

use App\Filament\Resources\PklPlacements\PklPlacementResource;
use Filament\Resources\Pages\CreateRecord;

class CreatePklPlacement extends CreateRecord
{
    protected static string $resource = PklPlacementResource::class;

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }
}
