<?php

namespace App\Filament\Concerns;

use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Illuminate\Validation\ValidationException;

trait HasEditConfirmation
{
    public function mountAction(string $name, array $arguments = [], array $context = []): mixed
    {
        if ($name === 'save') {
            try {
                $this->form->validate();
            } catch (ValidationException $e) {
                $firstError = collect($e->errors())->flatten()->first();
                if ($firstError) {
                    Notification::make()
                        ->danger()
                        ->title('Validasi Belum Lengkap')
                        ->body((string) $firstError)
                        ->send();
                }

                throw $e;
            }
        }

        return parent::mountAction($name, $arguments, $context);
    }

    public function saveAction(): Action
    {
        return $this->getSaveFormAction();
    }

    protected function getSaveFormAction(): Action
    {
        $label = method_exists($this, 'getResource') ? ($this::getResource()::getNavigationLabel() ?? 'Data') : 'Data';

        return parent::getSaveFormAction()
            ->submit(null)
            ->requiresConfirmation()
            ->modalHeading("Konfirmasi Perubahan {$label}")
            ->modalDescription("Pastikan seluruh perubahan data sudah benar dan sesuai. Apakah Anda yakin ingin memperbarui {$label} ini?")
            ->modalSubmitActionLabel('Ya, Simpan Perubahan')
            ->modalCancelActionLabel('Batal / Periksa Kembali')
            ->modalIcon('heroicon-o-pencil-square')
            ->action(function (Action $action): void {
                try {
                    $this->save();
                } catch (ValidationException $e) {
                    $firstError = collect($e->errors())->flatten()->first();
                    Notification::make()
                        ->danger()
                        ->title('Gagal Memperbarui Data')
                        ->body((string) ($firstError ?: 'Periksa kembali isian formulir Anda.'))
                        ->send();
                    $action->cancel();
                }
            });
    }
}
