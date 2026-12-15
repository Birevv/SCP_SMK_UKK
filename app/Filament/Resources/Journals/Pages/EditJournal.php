<?php

namespace App\Filament\Resources\Journals\Pages;

use App\Filament\Concerns\HasEditConfirmation;
use App\Filament\Resources\Journals\JournalResource;
use Filament\Actions\DeleteAction;
use App\Filament\Concerns\PreservesListPaginationOnRedirect;
use Filament\Resources\Pages\EditRecord;

class EditJournal extends EditRecord
{
    use PreservesListPaginationOnRedirect;
    use HasEditConfirmation;

    protected static string $resource = JournalResource::class;

    protected static ?string $title = 'Ubah Jurnal';

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make(),
        ];
    }
}
