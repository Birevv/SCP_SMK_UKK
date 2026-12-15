<?php

namespace App\Filament\Resources\Schedules\Pages;

use App\Filament\Concerns\HasEditConfirmation;
use App\Filament\Resources\Schedules\ScheduleResource;
use Filament\Actions\DeleteAction;
use App\Filament\Concerns\PreservesListPaginationOnRedirect;
use Filament\Resources\Pages\EditRecord;

class EditSchedule extends EditRecord
{
    use PreservesListPaginationOnRedirect;
    use HasEditConfirmation;

    protected static string $resource = ScheduleResource::class;

    protected static ?string $title = 'Edit Jadwal';

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make(),
        ];
    }
}
