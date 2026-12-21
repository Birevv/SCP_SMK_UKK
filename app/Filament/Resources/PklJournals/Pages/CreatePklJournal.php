<?php

namespace App\Filament\Resources\PklJournals\Pages;

use App\Filament\Concerns\HasCreateConfirmation;
use App\Filament\Resources\PklJournals\PklJournalResource;
use App\Models\AcademicYear;
use App\Models\PklJournal;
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
        $isSuperAdmin = $currentUser && ($currentUser->hasRole('Super Admin') || $currentUser->role?->name === 'Super Admin');

        if ($isSuperAdmin) {
            $studentId = (int) ($data['student_id'] ?? 0);
            $student = $studentId > 0 ? User::find($studentId) : null;

            if (! $student || (! $student->hasRole('Siswa') && $student->role?->name !== 'Siswa')) {
                throw ValidationException::withMessages([
                    'data.student_id' => 'Silakan pilih siswa PKL yang valid.',
                ]);
            }

            $hasPklPlacement = $student->pklPlacements()
                ->where('status', '!=', 'Dibatalkan')
                ->exists();

            if (! $hasPklPlacement) {
                throw ValidationException::withMessages([
                    'data.student_id' => 'Hanya siswa yang terdaftar pada Penempatan PKL yang dapat diinputkan Jurnal PKL.',
                ]);
            }
        } else {
            $student = $currentUser;
        }

        if (! $student) {
            throw ValidationException::withMessages([
                'data.student_id' => 'Data siswa tidak ditemukan.',
            ]);
        }

        $targetDate = ! empty($data['date'])
            ? Carbon::parse($data['date'])
            : Carbon::today('Asia/Jakarta');

        $pklService = app(PklService::class);

        if (! $isSuperAdmin) {
            $check = $pklService->canFillForDate($student, $targetDate, Carbon::now('Asia/Jakarta'));
            if (! $check['allowed']) {
                throw ValidationException::withMessages([
                    'data.date' => $check['reason'] ?? 'Pengisian Jurnal PKL tidak diizinkan untuk tanggal ini.',
                ]);
            }
            $event = $check['event'];
        } else {
            $alreadyExists = PklJournal::where('student_id', $student->id)
                ->whereDate('date', $targetDate->toDateString())
                ->exists();

            if ($alreadyExists) {
                throw ValidationException::withMessages([
                    'data.date' => 'Jurnal PKL untuk siswa ini pada tanggal tersebut sudah ada.',
                ]);
            }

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
        if (($data['status'] ?? 'Hadir') === 'Libur') {
            $data['work_mode'] = null;
            $data['activity_description'] = null;
            $data['notes'] = null;
            $data['activity_photo'] = null;
            $data['activity_photos'] = null;
        } elseif (($data['status'] ?? 'Hadir') !== 'Hadir') {
            $data['work_mode'] = null;
        } elseif (empty($data['work_mode'])) {
            $data['work_mode'] = 'WFO';
        }
        $data['submitted_at'] = Carbon::now('Asia/Jakarta');

        return $data;
    }
}
