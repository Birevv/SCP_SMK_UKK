<?php

namespace App\Filament\Resources\PklAssessments\Pages;

use App\Filament\Resources\PklAssessments\PklAssessmentResource;
use Carbon\Carbon;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Support\Facades\Auth;

class EditPklAssessment extends EditRecord
{
    protected static string $resource = PklAssessmentResource::class;

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make(),
        ];
    }

    protected function mutateFormDataBeforeSave(array $data): array
    {
        $data['graded_by'] = Auth::id();
        $data['assessed_at'] = Carbon::now('Asia/Jakarta');

        return $data;
    }

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }
}
