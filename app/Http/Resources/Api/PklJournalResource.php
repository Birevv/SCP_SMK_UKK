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
            'workplace_name' => $this->workplace_name,
            'activity_description' => $this->activity_description,
            'activity_photo' => $this->activity_photo,
            'activity_photo_url' => $this->activity_photo_url,
            'notes' => $this->notes,
            'submitted_at' => $this->submitted_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
