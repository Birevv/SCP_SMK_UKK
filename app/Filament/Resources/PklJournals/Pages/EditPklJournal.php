<?php

namespace App\Filament\Resources\PklJournals\Pages;

use App\Filament\Concerns\HasEditConfirmation;
use App\Filament\Resources\PklJournals\PklJournalResource;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditPklJournal extends EditRecord
{
    use HasEditConfirmation;

    protected static string $resource = PklJournalResource::class;

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make(),
        ];
    }

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }
}
