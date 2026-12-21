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
            'status' => ['required', 'in:Hadir,Sakit,Izin,Libur'],
            'work_mode' => ['nullable', 'in:WFO,WFA,WFC,WFH'],
            'workplace_name' => [$status === 'Hadir' ? 'required' : 'nullable', 'string', 'max:150'],
            'activity_description' => [$status === 'Libur' ? 'nullable' : 'required', 'string'],
            'notes' => ['nullable', 'string'],
            'activity_photo' => ['nullable', 'image', 'mimes:jpg,jpeg,png', 'max:5120'],
            'activity_photos' => ['nullable', 'array', 'max:5'],
            'activity_photos.*' => ['image', 'mimes:jpg,jpeg,png', 'max:5120'],
            'existing_photos' => ['nullable', 'array', 'max:5'],
            'existing_photos.*' => ['nullable', 'string'],
        ];
    }

    public function messages(): array
    {
        return [
            'activity_photos.max' => 'Maksimal 5 bukti foto kegiatan PKL yang dapat diunggah.',
            'activity_photos.*.image' => 'Setiap bukti foto kegiatan harus berupa file gambar.',
            'activity_photos.*.mimes' => 'Format foto kegiatan harus JPG, JPEG, atau PNG.',
            'activity_photos.*.max' => 'Ukuran setiap foto kegiatan maksimal 5 MB.',
        ];
    }
}
