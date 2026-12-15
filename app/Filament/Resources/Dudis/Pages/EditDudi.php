<?php

namespace App\Filament\Resources\Dudis\Pages;

use App\Filament\Resources\Dudis\DudiResource;
use App\Models\Dudi;
use Filament\Actions\DeleteAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;

class EditDudi extends EditRecord
{
    protected static string $resource = DudiResource::class;

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make()
                ->before(function (DeleteAction $action, Dudi $record): void {
                    $placementCount = $record->placements()->count();
                    if ($placementCount > 0) {
                        Notification::make()
                            ->danger()
                            ->title('DUDI Tidak Dapat Dihapus')
                            ->body("Instansi '{$record->name}' masih memiliki {$placementCount} data penempatan PKL. Pindahkan atau hapus data penempatan terlebih dahulu.")
                            ->send();

                        $action->cancel();
                    }
                }),
        ];
    }

    protected function mutateFormDataBeforeFill(array $data): array
    {
        /** @var Dudi $record */
        $record = $this->record;
        $data['industry_mentor_username'] = $record->industryMentor?->username;

        return $data;
    }

    protected function afterSave(): void
    {
        /** @var Dudi $record */
        $record = $this->record;
        $mentor = $record->industryMentor;

        if (! $mentor) {
            return;
        }

        $newUsername = trim((string) ($this->form->getRawState()['industry_mentor_username'] ?? ''));

        if ($newUsername !== '' && $newUsername !== $mentor->username) {
            $mentor->update([
                'username' => $newUsername,
            ]);
        }
    }

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }
}
