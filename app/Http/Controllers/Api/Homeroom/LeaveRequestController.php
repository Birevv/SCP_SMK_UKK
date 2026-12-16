<?php

namespace App\Http\Controllers\Api\Homeroom;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\VerifyLeaveRequest;
use App\Http\Resources\Api\LeaveRequestResource;
use App\Models\LeaveRequest;
use App\Models\User;
use App\Traits\ApiResponser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class LeaveRequestController extends Controller
{
    use ApiResponser;

    protected function isSuperAdmin(User $teacher): bool
    {
        return $teacher->hasRole('Super Admin') || $teacher->role?->name === 'Super Admin';
    }

    protected function isBk(User $teacher): bool
    {
        return $teacher->hasRole('Guru BK') || $teacher->role?->name === 'Guru BK';
    }

    /**
     * Resolve assigned classrooms for Wali Kelas / Guru BK.
     *
     * @return \Illuminate\Support\Collection<int, \App\Models\Classroom>
     */
    protected function getAccessibleClassrooms(User $teacher)
    {
        if ($this->isBk($teacher)) {
            $classrooms = $teacher->classrooms()->get();
            if ($classrooms->isEmpty() && $teacher->classroom_id && $teacher->classroom) {
                return collect([$teacher->classroom]);
            }

            return $classrooms;
        }

        // Wali Kelas mengampu 1 kelas
        $single = $teacher->classroom ?? $teacher->classrooms()->first();

        return $single ? collect([$single]) : collect();
    }

    /**
     * @param  \Illuminate\Support\Collection<int, int>|array<int, int>  $classroomIds
     * @return \Illuminate\Support\Collection<int, int>
     */
    protected function getStudentIdsForClassrooms($classroomIds)
    {
        $ids = collect($classroomIds)->filter()->values();
        if ($ids->isEmpty()) {
            return collect();
        }

        return User::where(function ($query) {
            $query->whereHas('role', fn ($q) => $q->where('name', 'Siswa'))
                ->orWhereHas('roles', fn ($q) => $q->where('name', 'Siswa'));
        })
            ->where('status', 'Aktif')
            ->where(function ($query) use ($ids) {
                $query->whereHas('classrooms', fn ($q) => $q->whereIn('classrooms.id', $ids)->where('user_class.status', 'Aktif'))
                    ->orWhere(function ($legacy) use ($ids) {
                        $legacy->whereIn('classroom_id', $ids)
                            ->whereDoesntHave('classrooms');
                    });
            })
            ->pluck('id');
    }

    public function index(Request $request): JsonResponse
    {
        $teacher = $request->user();
        $isSuperAdmin = $this->isSuperAdmin($teacher);
        $isBK = $this->isBk($teacher);
        $accessibleClassrooms = $isSuperAdmin ? collect() : $this->getAccessibleClassrooms($teacher);

        if (! $isSuperAdmin && ! $isBK && $accessibleClassrooms->isEmpty()) {
            return $this->errorResponse('Anda Belum Ditugaskan Sebagai Wali Kelas', 403);
        }

        $query = LeaveRequest::with(['student.classrooms', 'student.classroom', 'verifiedBy'])->latest();

        if (! $isSuperAdmin) {
            $classroomIds = $accessibleClassrooms->pluck('id');

            if ($request->filled('classroom_id') && $request->classroom_id !== 'all' && $request->classroom_id !== '0') {
                $requestedId = (int) $request->classroom_id;
                if ($classroomIds->isNotEmpty() && ! $classroomIds->contains($requestedId)) {
                    return $this->errorResponse('Anda tidak memiliki akses ke kelas ini', 403);
                }
                $classroomIds = collect([$requestedId]);
            }

            // Wali Kelas selalu dibatasi ke kelasnya; Guru BK dibatasi ke kelas binaannya jika memiliki penugasan kelas spesifik.
            if ($classroomIds->isNotEmpty()) {
                $studentIds = $this->getStudentIdsForClassrooms($classroomIds);
                if ($studentIds->isEmpty()) {
                    $query->whereRaw('1 = 0');
                } else {
                    $query->whereIn('student_id', $studentIds);
                }
            }
        } elseif ($request->filled('classroom_id') && $request->classroom_id !== 'all' && $request->classroom_id !== '0') {
            $studentIds = $this->getStudentIdsForClassrooms([(int) $request->classroom_id]);
            $query->whereIn('student_id', $studentIds);
        }

        if ($request->filled('status') && $request->status !== 'All') {
            $query->where('status', $request->status);
        }

        $perPage = $request->input('per_page', 15);
        $leaveRequests = $query->paginate($perPage);

        return $this->successResponse([
            'leave_requests' => LeaveRequestResource::collection($leaveRequests)->response()->getData(true),
        ], 'Data Permintaan Izin Berhasil Diambil');
    }

    public function show(LeaveRequest $leaveRequest, Request $request): JsonResponse
    {
        $teacher = $request->user();
        $isSuperAdmin = $this->isSuperAdmin($teacher);
        $isBK = $this->isBk($teacher);
        $accessibleClassrooms = $isSuperAdmin ? collect() : $this->getAccessibleClassrooms($teacher);

        if (! $isSuperAdmin && ! $isBK && $accessibleClassrooms->isEmpty()) {
            return $this->errorResponse('Anda Belum Ditugaskan Sebagai Wali Kelas', 403);
        }

        if (! $isSuperAdmin && $accessibleClassrooms->isNotEmpty()) {
            $studentIds = $this->getStudentIdsForClassrooms($accessibleClassrooms->pluck('id'));
            if (! $studentIds->contains($leaveRequest->student_id)) {
                return $this->errorResponse('Pengajuan Izin Ini Bukan Milik Siswa Di Kelas Binaan Anda', 403);
            }
        }

        $leaveRequest->load(['student.classrooms', 'student.classroom', 'verifiedBy']);
        $activeClass = $leaveRequest->student?->classrooms
            ?->first(fn ($c) => ($c->pivot?->status ?? 'Aktif') === 'Aktif')
            ?? $leaveRequest->student?->classrooms?->first();
        $studentClassroomName = $activeClass?->name ?? $leaveRequest->student?->classroom?->name ?? '-';

        return $this->successResponse([
            'id' => $leaveRequest->id,
            'student' => [
                'full_name' => $leaveRequest->student?->full_name,
                'identity_number' => $leaveRequest->student?->identity_number,
                'classroom' => $studentClassroomName,
                'phone' => $leaveRequest->student?->phone,
            ],
            'leave_info' => [
                'reason_type' => $leaveRequest->reason_type instanceof \App\Enums\ReasonTypeEnum ? $leaveRequest->reason_type->value : (string) $leaveRequest->reason_type,
                'start_date' => $leaveRequest->start_date?->format('Y-m-d'),
                'end_date' => $leaveRequest->end_date?->format('Y-m-d'),
                'leave_time' => $leaveRequest->leave_time ? substr((string) $leaveRequest->leave_time, 0, 5) : null,
                'duration_days' => $leaveRequest->start_date && $leaveRequest->end_date ? $leaveRequest->start_date->diffInDays($leaveRequest->end_date) + 1 : null,
                'duartion_days' => $leaveRequest->start_date && $leaveRequest->end_date ? $leaveRequest->start_date->diffInDays($leaveRequest->end_date) + 1 : null,
                'description' => $leaveRequest->description,
                'attachment_url' => $leaveRequest->attachment_photo ? Storage::url($leaveRequest->attachment_photo) : null,
                'attachment_photos' => $leaveRequest->getAllPhotoPaths(),
                'attachment_urls' => $leaveRequest->resolveAllPhotoUrls($request->getSchemeAndHttpHost()),
                'status' => $leaveRequest->status,
                'rejection_note' => $leaveRequest->rejection_note,
                'verified_by' => $leaveRequest->verifiedBy?->full_name,
            ],
            'submitted_at' => $leaveRequest->created_at?->format('Y-m-d H:i:s'),
        ], 'Detail Pengajuan Izin Berhasil Diambil');
    }

    public function verify(VerifyLeaveRequest $request, LeaveRequest $leaveRequest): JsonResponse
    {
        $teacher = $request->user();
        $isSuperAdmin = $this->isSuperAdmin($teacher);
        $isBK = $this->isBk($teacher);
        $accessibleClassrooms = $isSuperAdmin ? collect() : $this->getAccessibleClassrooms($teacher);

        if (! $isSuperAdmin && ! $isBK && $accessibleClassrooms->isEmpty()) {
            return $this->errorResponse('Anda Belum Ditugaskan Sebagai Wali Kelas', 403);
        }

        if (! $isSuperAdmin && $accessibleClassrooms->isNotEmpty()) {
            $studentIds = $this->getStudentIdsForClassrooms($accessibleClassrooms->pluck('id'));
            if (! $studentIds->contains($leaveRequest->student_id)) {
                return $this->errorResponse('Pengajuan Izin Ini Bukan Milik Siswa Di Kelas Binaan Anda', 403);
            }
        }

        if ($leaveRequest->status !== 'Pending') {
            return $this->errorResponse('Pengajuan Izin Ini Sudah Diverifikasi Sebelumnya', 403);
        }

        $data = $request->validated();
        $rejectionNote = $data['status'] === 'Rejected'
            ? ($data['rejection_note'] ?? $data['notes'] ?? null)
            : null;

        $leaveRequest->update([
            'status' => $data['status'],
            'rejection_note' => $rejectionNote,
            'verified_by' => $teacher->id,
        ]);

        $statusText = $data['status'] === 'Approved' ? 'Disetujui' : 'Ditolak';

        return $this->successResponse(
            new LeaveRequestResource($leaveRequest->fresh()->load(['student.classrooms', 'student.classroom', 'verifiedBy'])),
            "Pengajuan Izin Berhasil {$statusText}"
        );
    }

    public function leaveRequests(Request $request): JsonResponse
    {
        return $this->index($request);
    }
}
