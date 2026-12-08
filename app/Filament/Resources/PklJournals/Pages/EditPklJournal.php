<?php

namespace App\Filament\Resources\PklJournals\Pages;

use App\Filament\Concerns\HasEditConfirmation;
use App\Filament\Resources\PklJournals\PklJournalResource;
use App\Models\PklJournal;
use Carbon\Carbon;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Support\Facades\Auth;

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

    protected function mutateFormDataBeforeSave(array $data): array
    {
        /** @var PklJournal $record */
        $record = $this->record;

        if (($data['status'] ?? $record->status) !== 'Hadir') {
            $data['work_mode'] = null;
        } elseif (empty($data['work_mode'])) {
            $data['work_mode'] = 'WFO';
        }

        $data['edit_logs'] = $record->appendEditLog(
            $record->only(['status', 'work_mode', 'workplace_name', 'activity_description', 'notes', 'activity_photo']),
            $data,
            Auth::id()
        );
        $data['edited_at'] = Carbon::now('Asia/Jakarta');

        return $data;
    }

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }
}
