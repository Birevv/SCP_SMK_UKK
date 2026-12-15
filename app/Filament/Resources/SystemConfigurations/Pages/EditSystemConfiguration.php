<?php

namespace App\Filament\Resources\SystemConfigurations\Pages;

use App\Filament\Concerns\HasEditConfirmation;
use App\Filament\Resources\SystemConfigurations\SystemConfigurationResource;
use Filament\Actions\DeleteAction;
use App\Filament\Concerns\PreservesListPaginationOnRedirect;
use Filament\Resources\Pages\EditRecord;

class EditSystemConfiguration extends EditRecord
{
    use PreservesListPaginationOnRedirect;
    use HasEditConfirmation;

    protected static string $resource = SystemConfigurationResource::class;

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make(),
        ];
    }
}
