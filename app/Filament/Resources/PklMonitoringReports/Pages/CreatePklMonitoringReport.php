<?php

namespace App\Filament\Resources\PklMonitoringReports\Pages;

use App\Filament\Resources\PklMonitoringReports\PklMonitoringReportResource;
use App\Models\AcademicYear;
use App\Models\User;
use Carbon\Carbon;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Support\Facades\Auth;

class CreatePklMonitoringReport extends CreateRecord
{
    protected static string $resource = PklMonitoringReportResource::class;

    protected function afterFill(): void
    {
        $requestedDudiId = request()->query('dudi_id');
        if (! $requestedDudiId) {
            return;
        }

        $options = PklMonitoringReportResource::getAccessibleDudiOptions(Auth::user(), true);
        if (! array_key_exists((int) $requestedDudiId, $options)) {
            return;
        }

        $this->form->fill(array_merge($this->data ?? [], [
            'dudi_id' => (int) $requestedDudiId,
        ]));
    }

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        /** @var User|null $user */
        $user = Auth::user();
        $isSuperAdmin = $user && ($user->hasRole('Super Admin') || $user->role?->name === 'Super Admin');

        if (! $isSuperAdmin || empty($data['teacher_id'])) {
            $data['teacher_id'] = Auth::id();
        }

        $data['academic_year_id'] ??= AcademicYear::getActiveId();
        $data['submitted_at'] = Carbon::now('Asia/Jakarta');

        return $data;
    }

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }
}
