<?php

namespace App\Filament\Resources\PklAssessments\Pages;

use App\Filament\Resources\PklAssessments\PklAssessmentResource;
use App\Models\PklAssessment;
use App\Models\PklPlacement;
use App\Models\User;
use Carbon\Carbon;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

class CreatePklAssessment extends CreateRecord
{
    protected static string $resource = PklAssessmentResource::class;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $placementId = (int) ($data['pkl_placement_id'] ?? 0);
        $placement = PklPlacement::find($placementId);

        if (! $placement || $placement->status === 'Dibatalkan') {
            throw ValidationException::withMessages([
                'pkl_placement_id' => 'Penempatan PKL tidak valid atau sudah dibatalkan.',
            ]);
        }

        /** @var User|null $user */
        $user = Auth::user();
        if ($user && $user->isIndustryMentor()) {
            $ownsDudi = $user->managedDudis()->whereKey($placement->dudi_id)->exists();
            if (! $ownsDudi) {
                throw ValidationException::withMessages([
                    'pkl_placement_id' => 'Anda tidak memiliki izin menilai siswa dari DUDI lain.',
                ]);
            }
        }

        if (PklAssessment::where('pkl_placement_id', $placement->id)->exists()) {
            throw ValidationException::withMessages([
                'pkl_placement_id' => 'Nilai Raport PKL untuk penempatan siswa ini sudah pernah diinput.',
            ]);
        }

        $data['graded_by'] = Auth::id();
        $data['assessed_at'] = Carbon::now('Asia/Jakarta');

        return $data;
    }

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }
}
