<?php

namespace App\Filament\Resources\Dudis\Pages;

use App\Filament\Resources\Dudis\DudiResource;
use App\Models\Dudi;
use App\Services\DudiAccountService;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;

class CreateDudi extends CreateRecord
{
    protected static string $resource = DudiResource::class;

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }

    protected function afterCreate(): void
    {
        $autoCreate = (bool) ($this->form->getRawState()['auto_create_account'] ?? true);

        /** @var Dudi $record */
        $record = $this->record;

        if ($autoCreate) {
            $result = app(DudiAccountService::class)->ensureIndustryMentorAccount($record);

            if ($result['created']) {
                Notification::make()
                    ->success()
                    ->title('Akun Pembimbing Industri Dibuat Otomatis')
                    ->body("Username: {$result['user']->username} | Password default: {$result['default_password']}")
                    ->send();
            }
        }
    }
}
