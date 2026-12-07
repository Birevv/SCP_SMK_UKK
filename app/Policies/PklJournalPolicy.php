<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\PklJournal;
use App\Models\User;
use App\Services\PklService;
use Carbon\Carbon;
use Illuminate\Auth\Access\HandlesAuthorization;
use Illuminate\Foundation\Auth\User as AuthUser;

class PklJournalPolicy
{
    use HandlesAuthorization;

    public function viewAny(AuthUser $authUser): bool
    {
        if (! $authUser instanceof User) {
            return false;
        }

        if ($authUser->hasAnyRole(['Super Admin', 'Waka Kurikulum', 'Wali Kelas'])
            || in_array($authUser->role?->name, ['Super Admin', 'Waka Kurikulum', 'Wali Kelas'], true)) {
            return true;
        }

        if ($authUser->hasRole('Siswa') || $authUser->role?->name === 'Siswa') {
            return app(PklService::class)->isStudentInPklWindow($authUser);
        }

        return false;
    }

    public function view(AuthUser $authUser, PklJournal $pklJournal): bool
    {
        if (! $authUser instanceof User) {
            return false;
        }

        if ($authUser->hasAnyRole(['Super Admin', 'Waka Kurikulum'])
            || in_array($authUser->role?->name, ['Super Admin', 'Waka Kurikulum'], true)) {
            return true;
        }

        if ($authUser->hasRole('Wali Kelas') || $authUser->role?->name === 'Wali Kelas') {
            $classroomIds = $authUser->classrooms()->pluck('classrooms.id')->toArray();
            if ($authUser->classroom_id) {
                $classroomIds[] = $authUser->classroom_id;
            }

            return in_array($pklJournal->classroom_id, $classroomIds, true);
        }

        if ($authUser->hasRole('Siswa') || $authUser->role?->name === 'Siswa') {
            return $pklJournal->student_id === $authUser->id
                && app(PklService::class)->isStudentInPklWindow($authUser);
        }

        return false;
    }

    public function create(AuthUser $authUser): bool
    {
        if (! $authUser instanceof User) {
            return false;
        }

        if ($authUser->hasRole('Super Admin') || $authUser->role?->name === 'Super Admin') {
            return true;
        }

        if ($authUser->hasRole('Siswa') || $authUser->role?->name === 'Siswa') {
            return app(PklService::class)->isStudentInPklWindow($authUser);
        }

        return false;
    }

    public function update(AuthUser $authUser, PklJournal $pklJournal): bool
    {
        if (! $authUser instanceof User) {
            return false;
        }

        if ($authUser->hasRole('Super Admin') || $authUser->role?->name === 'Super Admin') {
            return true;
        }

        if (($authUser->hasRole('Siswa') || $authUser->role?->name === 'Siswa')
            && $pklJournal->student_id === $authUser->id) {
            $deadline = $pklJournal->date->copy()->addDay()->endOfDay();

            return Carbon::now('Asia/Jakarta')->lessThanOrEqualTo($deadline);
        }

        return false;
    }

    public function delete(AuthUser $authUser, PklJournal $pklJournal): bool
    {
        return $this->update($authUser, $pklJournal);
    }

    public function deleteAny(AuthUser $authUser): bool
    {
        return $authUser->hasRole('Super Admin') || $authUser->role?->name === 'Super Admin';
    }
}
