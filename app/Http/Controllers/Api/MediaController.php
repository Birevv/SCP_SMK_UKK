<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Journal;
use App\Models\LeaveRequest;
use App\Models\PklJournal;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class MediaController extends Controller
{
    private const ALLOWED_FOLDERS = [
        'pkl_journal_photos',
        'journal_photos',
        'leave_attachments',
        'pkl_monitoring_photos',
        'profile_photos',
        'avatars',
    ];

    /**
     * Stream an authorized media file over /api/media/{path} so mobile and
     * Flutter Web clients always receive CORS headers and Sanctum auth without
     * relying on public/storage symlinks or static Nginx CORS rules.
     */
    public function show(Request $request, string $path): BinaryFileResponse
    {
        $normalized = ltrim(str_replace('\\', '/', trim($path)), '/');
        if (str_starts_with($normalized, 'storage/')) {
            $normalized = substr($normalized, strlen('storage/'));
        }

        if (
            $normalized === ''
            || str_contains($normalized, '..')
            || str_contains($normalized, "\0")
        ) {
            abort(403, 'Path berkas tidak valid.');
        }

        $folder = explode('/', $normalized, 2)[0] ?? '';
        if (! in_array($folder, self::ALLOWED_FOLDERS, true)) {
            abort(403, 'Folder media tidak diizinkan.');
        }

        /** @var User $user */
        $user = $request->user();
        if (! $this->canAccessMedia($user, $folder, $normalized)) {
            abort(403, 'Anda tidak memiliki izin untuk mengakses berkas ini.');
        }

        $diskName = $this->resolveDiskWithFile($normalized);
        if ($diskName === null) {
            abort(404, 'File foto tidak ditemukan di penyimpanan server.');
        }

        $absolutePath = Storage::disk($diskName)->path($normalized);
        $mimeType = Storage::disk($diskName)->mimeType($normalized) ?: 'application/octet-stream';

        return response()->file($absolutePath, [
            'Content-Type' => $mimeType,
            'Cache-Control' => 'private, max-age=300',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    private function resolveDiskWithFile(string $relativePath): ?string
    {
        if (Storage::disk('public')->exists($relativePath)) {
            return 'public';
        }

        if (Storage::disk('local')->exists($relativePath)) {
            return 'local';
        }

        return null;
    }

    private function canAccessMedia(User $user, string $folder, string $relativePath): bool
    {
        if ($this->isAdminRole($user)) {
            return true;
        }

        if (in_array($folder, ['profile_photos', 'avatars'], true)) {
            return true;
        }

        $candidates = [$relativePath, 'storage/'.$relativePath];

        return match ($folder) {
            'pkl_journal_photos' => $this->canAccessPklJournalPhoto($user, $candidates),
            'journal_photos' => $this->canAccessTeachingJournalPhoto($user, $candidates),
            'leave_attachments' => $this->canAccessLeaveAttachment($user, $candidates),
            'pkl_monitoring_photos' => $this->isStaffRole($user),
            default => false,
        };
    }

    private function canAccessPklJournalPhoto(User $user, array $candidates): bool
    {
        $journal = PklJournal::where(function ($q) use ($candidates): void {
            $q->whereIn('activity_photo', $candidates);
            foreach ($candidates as $candidate) {
                $q->orWhereJsonContains('activity_photos', $candidate);
            }
        })->first();
        if (! $journal) {
            return $this->isStaffRole($user);
        }

        if ((int) $journal->student_id === (int) $user->id) {
            return true;
        }

        if (Gate::forUser($user)->allows('view', $journal)) {
            return true;
        }

        return $this->isStaffRole($user);
    }

    private function canAccessTeachingJournalPhoto(User $user, array $candidates): bool
    {
        if ($this->isStaffRole($user)) {
            return true;
        }

        $journal = Journal::with('schedule')->where(function ($q) use ($candidates): void {
            $q->whereIn('activity_photo', $candidates);
            foreach ($candidates as $candidate) {
                $q->orWhereJsonContains('activity_photos', $candidate);
            }
        })->first();
        if (! $journal) {
            return false;
        }

        $classroomId = $journal->schedule?->classroom_id;
        if (! $classroomId) {
            return false;
        }

        return (int) $user->classroom_id === (int) $classroomId
            || $user->classrooms()->where('classrooms.id', $classroomId)->exists();
    }

    private function canAccessLeaveAttachment(User $user, array $candidates): bool
    {
        $leave = LeaveRequest::with('student')->where(function ($q) use ($candidates): void {
            $q->whereIn('attachment_photo', $candidates);
            foreach ($candidates as $candidate) {
                $q->orWhereJsonContains('attachment_photos', $candidate);
            }
        })->first();
        if (! $leave) {
            return $this->isHomeroomOrBkRole($user);
        }

        if ((int) $leave->student_id === (int) $user->id) {
            return true;
        }

        if (! $this->isHomeroomOrBkRole($user)) {
            return false;
        }

        $assignedIds = $user->classrooms()->pluck('classrooms.id')->all();
        if (empty($assignedIds)) {
            return $user->hasRole('Guru BK') || $user->role?->name === 'Guru BK';
        }

        $student = $leave->student;
        if (! $student) {
            return false;
        }

        return in_array((int) $student->classroom_id, array_map('intval', $assignedIds), true)
            || $student->classrooms()->whereIn('classrooms.id', $assignedIds)->exists();
    }

    private function isAdminRole(User $user): bool
    {
        return $user->hasAnyRole(['Super Admin', 'Waka Kurikulum'])
            || in_array($user->role?->name, ['Super Admin', 'Waka Kurikulum'], true);
    }

    private function isStaffRole(User $user): bool
    {
        return $user->hasAnyRole(['Guru', 'Wali Kelas', 'Guru BK'])
            || in_array($user->role?->name, ['Guru', 'Wali Kelas', 'Guru BK'], true)
            || $user->isIndustryMentor();
    }

    private function isHomeroomOrBkRole(User $user): bool
    {
        return $user->hasAnyRole(['Wali Kelas', 'Guru BK'])
            || in_array($user->role?->name, ['Wali Kelas', 'Guru BK'], true);
    }
}
