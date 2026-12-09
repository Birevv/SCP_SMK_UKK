<?php

namespace App\Filament\Resources\PklAssessments\Pages;

use App\Filament\Resources\PklAssessments\PklAssessmentResource;
use Carbon\Carbon;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Support\Facades\Auth;

class CreatePklAssessment extends CreateRecord
{
    protected static string $resource = PklAssessmentResource::class;

    protected function mutateFormDataBeforeCreate(array $data): array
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
