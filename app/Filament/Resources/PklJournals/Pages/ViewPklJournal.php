<?php

namespace App\Filament\Resources\PklJournals\Pages;

use App\Filament\Resources\PklJournals\PklJournalResource;
use Filament\Actions\EditAction;
use Filament\Resources\Pages\ViewRecord;

class ViewPklJournal extends ViewRecord
{
    protected static string $resource = PklJournalResource::class;

    protected function getHeaderActions(): array
    {
        return [
            EditAction::make(),
        ];
    }
}
