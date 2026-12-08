<?php

namespace App\Filament\Resources\PklJournals\Pages;

use App\Filament\Concerns\HasCreateConfirmation;
use App\Filament\Resources\PklJournals\PklJournalResource;
use App\Models\AcademicYear;
use App\Models\User;
use App\Services\PklService;
use Carbon\Carbon;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

class CreatePklJournal extends CreateRecord
{
    use HasCreateConfirmation;

    protected static string $resource = PklJournalResource::class;

    protected static ?string $title = 'Isi Jurnal PKL';

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        /** @var User|null $currentUser */
        $currentUser = Auth::user();
        $student = $currentUser;

        if ($currentUser && ($currentUser->hasRole('Super Admin') || $currentUser->role?->name === 'Super Admin') && ! empty($data['student_id'])) {
            $student = User::find($data['student_id']) ?? $currentUser;
        }

        if (! $student) {
            throw ValidationException::withMessages([
                'student_id' => 'Data siswa tidak ditemukan.',
            ]);
        }

        $targetDate = ! empty($data['date'])
            ? Carbon::parse($data['date'])
            : Carbon::today('Asia/Jakarta');

        $pklService = app(PklService::class);
        $isSuperAdmin = $currentUser && ($currentUser->hasRole('Super Admin') || $currentUser->role?->name === 'Super Admin');

        if (! $isSuperAdmin) {
            $check = $pklService->canFillForDate($student, $targetDate, Carbon::now('Asia/Jakarta'));
            if (! $check['allowed']) {
                throw ValidationException::withMessages([
                    'date' => $check['reason'] ?? 'Pengisian Jurnal PKL tidak diizinkan untuk tanggal ini.',
                ]);
            }
            $event = $check['event'];
        } else {
            $event = $pklService->getActivePklEventForGrade($pklService->getStudentGrade($student), $targetDate);
        }

        $classroom = $student->classroom;
        $activePlacement = $student->activePklPlacement()->with('dudi')->first();

        $data['student_id'] = $student->id;
        $data['classroom_id'] = $classroom?->id ?? $student->classroom_id;
        $data['academic_year_id'] = AcademicYear::getActiveId();
        $data['academic_event_id'] = $event?->id;
        $data['pkl_placement_id'] = $activePlacement?->id;
        $data['dudi_id'] = $activePlacement?->dudi_id;
        if ($activePlacement?->dudi) {
            $data['workplace_name'] = $activePlacement->dudi->name;
        }
        $data['submitted_at'] = Carbon::now('Asia/Jakarta');

        return $data;
    }
}
