<?php

namespace App\Http\Resources\Api;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Storage;

class LeaveRequestResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $student = $this->relationLoaded('student') ? $this->student : null;
        $classroomName = null;

        if ($student) {
            if ($student->relationLoaded('classrooms')) {
                $activeClass = $student->classrooms
                    ->first(fn ($c) => ($c->pivot?->status ?? 'Aktif') === 'Aktif')
                    ?? $student->classrooms->first();
                $classroomName = $activeClass?->name;
            }
            if (! $classroomName && $student->relationLoaded('classroom')) {
                $classroomName = $student->classroom?->name;
            }
        }

        return [
            'id' => $this->id,
            'student_id' => $this->student_id,
            'student_name' => $student?->full_name,
            'identity_number' => $student?->identity_number,
            'classroom' => $classroomName,
            'student_phone' => $student?->phone,
            'reason_type' => $this->reason_type instanceof \App\Enums\ReasonTypeEnum ? $this->reason_type->value : (string) $this->reason_type,
            'start_date' => $this->start_date?->format('Y-m-d'),
            'end_date' => $this->end_date?->format('Y-m-d'),
            'leave_time' => $this->leave_time ? substr((string) $this->leave_time, 0, 5) : null,
            'description' => $this->description,
            'attachment_url' => $this->attachment_photo ? Storage::disk('public')->url($this->attachment_photo) : null,
            'attachment_photos' => $this->getAllPhotoPaths(),
            'attachment_urls' => $this->resolveAllPhotoUrls($request->getSchemeAndHttpHost()),
            'status' => $this->status,
            'rejection_note' => $this->rejection_note,
            'verified_by' => $this->verifiedBy?->full_name,
            'created_at' => $this->created_at?->format('Y-m-d H:i:s'),
        ];
    }
}
