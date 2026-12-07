<?php

namespace App\Filament\Resources\PklJournals\Pages;

use App\Filament\Resources\PklJournals\PklJournalResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListPklJournals extends ListRecords
{
    protected static string $resource = PklJournalResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()
                ->label('Isi Jurnal PKL'),
        ];
    }
}
