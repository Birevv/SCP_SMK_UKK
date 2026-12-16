<?php

namespace App\Http\Resources\Api;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class PklJournalResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'student_id' => $this->student_id,
            'classroom_id' => $this->classroom_id,
            'classroom_name' => $this->classroom?->name,
            'academic_event_id' => $this->academic_event_id,
            'event_title' => $this->academicEvent?->title,
            'date' => $this->date?->format('Y-m-d'),
            'date_formatted' => $this->date?->copy()->locale('id')->translatedFormat('d M Y'),
            'status' => $this->status,
            'work_mode' => $this->work_mode,
            'validation_status' => $this->validation_status ?? 'pending',
            'can_edit' => ($this->validation_status ?? 'pending') !== 'approved'
                && $this->date !== null
                && now('Asia/Jakarta')->lessThanOrEqualTo($this->date->copy()->addDay()->endOfDay()),
            'dudi_id' => $this->dudi_id,
            'pkl_placement_id' => $this->pkl_placement_id,
            'dudi_name' => $this->resolved_workplace_name,
            'workplace_name' => $this->resolved_workplace_name,
            'activity_description' => $this->activity_description,
            'activity_photo' => $this->activity_photo,
            'activity_photo_url' => $this->resolveActivityPhotoUrl($request->getSchemeAndHttpHost()),
            'activity_photos' => $this->getAllPhotoPaths(),
            'activity_photo_urls' => $this->resolveAllPhotoUrls($request->getSchemeAndHttpHost()),
            'notes' => $this->notes,
            'submitted_at' => $this->submitted_at?->toIso8601String(),
            'edited_at' => $this->edited_at?->toIso8601String(),
            'edit_logs_count' => is_array($this->edit_logs) ? count($this->edit_logs) : 0,
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
