<?php

namespace App\Filament\Resources\PklJournals\Pages;

use App\Filament\Resources\PklJournals\PklJournalResource;
use App\Models\PklJournal;
use App\Models\User;
use Carbon\Carbon;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Illuminate\Support\Facades\Auth;

class ViewPklJournal extends ViewRecord
{
    protected static string $resource = PklJournalResource::class;

    protected function canValidateRecord(): bool
    {
        /** @var User|null $user */
        $user = Auth::user();
        if (! $user || $user->isIndustryMentor()) {
            return false;
        }

        if ($user->hasAnyRole(['Super Admin', 'Waka Kurikulum'])
            || in_array($user->role?->name, ['Super Admin', 'Waka Kurikulum'], true)) {
            return true;
        }

        return $user->isPklSupervisor();
    }

    protected function getHeaderActions(): array
    {
        /** @var PklJournal $record */
        $record = $this->record;

        return [
            Action::make('download_photo')
                ->label('Download Foto')
                ->icon('heroicon-o-arrow-down-tray')
                ->color('info')
                ->visible(fn (): bool => filled($record->activity_photo))
                ->url(fn (): string => route('pkl-journals.download-photo', $record))
                ->openUrlInNewTab(),

            Action::make('approve_journal')
                ->label('Setujui Jurnal')
                ->icon('heroicon-o-check-circle')
                ->color('success')
                ->visible(fn (): bool => $this->canValidateRecord() && $record->validation_status !== 'approved')
                ->requiresConfirmation()
                ->modalHeading('Setujui Jurnal PKL')
                ->modalDescription('Setelah disetujui, siswa tidak dapat mengubah jurnal ini lagi.')
                ->action(function () use ($record): void {
                    $record->update([
                        'validation_status' => 'approved',
                        'validated_by' => Auth::id(),
                        'validated_at' => Carbon::now('Asia/Jakarta'),
                    ]);

                    Notification::make()
                        ->success()
                        ->title('Jurnal PKL Disetujui')
                        ->send();
                }),

            Action::make('reject_journal')
                ->label('Minta Revisi')
                ->icon('heroicon-o-x-circle')
                ->color('danger')
                ->visible(fn (): bool => $this->canValidateRecord() && $record->validation_status !== 'rejected')
                ->requiresConfirmation()
                ->action(function () use ($record): void {
                    $record->update([
                        'validation_status' => 'rejected',
                        'validated_by' => Auth::id(),
                        'validated_at' => Carbon::now('Asia/Jakarta'),
                    ]);

                    Notification::make()
                        ->warning()
                        ->title('Jurnal Ditandai Perlu Revisi')
                        ->send();
                }),

            EditAction::make(),
        ];
    }
}
