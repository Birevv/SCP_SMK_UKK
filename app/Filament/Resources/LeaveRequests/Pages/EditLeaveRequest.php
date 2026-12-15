<?php

namespace App\Filament\Resources\LeaveRequests\Pages;

use App\Filament\Concerns\HasEditConfirmation;
use App\Filament\Resources\LeaveRequests\LeaveRequestResource;
use Filament\Actions\DeleteAction;
use App\Filament\Concerns\PreservesListPaginationOnRedirect;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Support\Facades\Auth;

class EditLeaveRequest extends EditRecord
{
    use PreservesListPaginationOnRedirect;
    use HasEditConfirmation;

    protected static string $resource = LeaveRequestResource::class;

    protected function mutateFormDataBeforeSave(array $data): array
    {
        if (isset($data['status']) && in_array($data['status'], ['Approved', 'Rejected'])) {
            $data['verified_by'] = Auth::id();
        }

        if (isset($data['status']) && $data['status'] !== 'Rejected') {
            $data['rejection_note'] = null;
        }

        return $data;
    }

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make(),
        ];
    }
}
