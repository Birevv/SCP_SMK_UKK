<?php

namespace App\Filament\Resources\PklMonitoringReports\Pages;

use App\Filament\Resources\PklMonitoringReports\PklMonitoringReportResource;
use App\Models\User;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Support\Facades\Auth;

class EditPklMonitoringReport extends EditRecord
{
    protected static string $resource = PklMonitoringReportResource::class;

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make(),
        ];
    }

    protected function mutateFormDataBeforeSave(array $data): array
    {
        /** @var User|null $user */
        $user = Auth::user();
        $isSuperAdmin = $user && ($user->hasRole('Super Admin') || $user->role?->name === 'Super Admin');

        if (! $isSuperAdmin) {
            $data['teacher_id'] = $this->record->teacher_id;
        }

        return $data;
    }

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }
}
