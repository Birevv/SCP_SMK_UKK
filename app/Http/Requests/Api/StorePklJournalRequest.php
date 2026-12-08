<?php

namespace App\Http\Requests\Api;

use Illuminate\Foundation\Http\FormRequest;

class StorePklJournalRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $isUpdate = $this->isMethod('PUT')
            || $this->isMethod('PATCH')
            || $this->route('pklJournal') !== null;
        $status = $this->input('status', 'Hadir');

        return [
            'date' => [$isUpdate ? 'sometimes' : 'required', 'date'],
            'status' => ['required', 'in:Hadir,Sakit,Izin'],
            'work_mode' => ['nullable', 'in:WFO,WFA,WFC,WFH'],
            'workplace_name' => [$status === 'Hadir' ? 'required' : 'nullable', 'string', 'max:150'],
            'activity_description' => ['required', 'string'],
            'notes' => ['nullable', 'string'],
            'activity_photo' => ['nullable', 'image', 'mimes:jpg,jpeg,png', 'max:5120'],
        ];
    }
}
