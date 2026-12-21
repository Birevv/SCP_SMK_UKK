<?php

namespace App\Filament\Resources\PklJournals\Pages;

use App\Filament\Concerns\HasEditConfirmation;
use App\Filament\Resources\PklJournals\PklJournalResource;
use App\Models\PklJournal;
use Carbon\Carbon;
use Filament\Actions\DeleteAction;
use App\Filament\Concerns\PreservesListPaginationOnRedirect;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;

class EditPklJournal extends EditRecord
{
    use PreservesListPaginationOnRedirect;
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

        /** @var \App\Models\User|null $user */
        $user = Auth::user();
        $isSuperAdmin = $user && ($user->hasRole('Super Admin') || $user->role?->name === 'Super Admin');

        // Kunci kepemilikan & field audit agar tidak dapat dimanipulasi via Livewire state
        unset($data['validation_status'], $data['validated_by'], $data['validated_at']);
        if (! $isSuperAdmin) {
            $data['student_id'] = $record->student_id;
            $data['classroom_id'] = $record->classroom_id;
            $data['dudi_id'] = $record->dudi_id;
            $data['pkl_placement_id'] = $record->pkl_placement_id;

            $lockedDudiName = $record->dudi?->name
                ?? $record->student?->activePklPlacement()->with('dudi')->first()?->dudi?->name;

            if ($lockedDudiName) {
                $data['workplace_name'] = $lockedDudiName;
            }
        }

        $effectiveStatus = $data['status'] ?? $record->status;
        if ($effectiveStatus === 'Libur') {
            foreach ($record->getAllPhotoPaths() as $oldPath) {
                $isSharedLeaveAttachment = $record->leave_request_id !== null
                    && str_starts_with($oldPath, 'leave_attachments/');
                if (! $isSharedLeaveAttachment && Storage::disk('public')->exists($oldPath)) {
                    Storage::disk('public')->delete($oldPath);
                }
            }
            $data['work_mode'] = null;
            $data['activity_description'] = null;
            $data['notes'] = null;
            $data['activity_photo'] = null;
            $data['activity_photos'] = null;
        } elseif ($effectiveStatus !== 'Hadir') {
            $data['work_mode'] = null;
        } elseif (empty($data['work_mode'])) {
            $data['work_mode'] = 'WFO';
        }

        $data['edit_logs'] = $record->appendEditLog(
            $record->only(['status', 'work_mode', 'workplace_name', 'activity_description', 'notes', 'activity_photo', 'activity_photos']),
            $data,
            Auth::id()
        );
        $data['edited_at'] = Carbon::now('Asia/Jakarta');

        return $data;
    }
}
