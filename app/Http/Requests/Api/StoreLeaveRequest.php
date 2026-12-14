<?php

namespace App\Http\Requests\Api;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use Override;

class StoreLeaveRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $minPastDate = now()->timezone('Asia/Jakarta')->subDays(7)->toDateString();

        return [
            'start_date' => ['required', 'date', 'after_or_equal:'.$minPastDate],
            'end_date' => ['required', 'date', 'after_or_equal:start_date'],
            'reason_type' => ['required', 'in:Sakit,Izin,Pulang Cepat,Kegiatan Luar,sakit,izin,pulang_cepat,kegiatan_luar'],
            'leave_time' => ['nullable', 'string', 'required_if:reason_type,Pulang Cepat,Kegiatan Luar,pulang_cepat,kegiatan_luar'],
            'description' => ['required', 'string', 'max:500'],
            'attachment_photo' => ['required', 'file', 'mimes:jpg,jpeg,png,pdf', 'max:2048'],
        ];
    }

    public function messages(): array
    {
        return [
            'start_date.after_or_equal' => 'Tanggal mulai perizinan maksimal 7 hari ke belakang dari hari ini.',
            'end_date.after_or_equal' => 'Tanggal selesai harus sama dengan atau setelah tanggal mulai.',
            'attachment_photo.required' => 'Dokumen bukti / surat perizinan wajib diunggah.',
            'attachment_photo.mimes' => 'Format berkas dokumen bukti harus berupa JPG, JPEG, PNG, atau PDF.',
            'attachment_photo.max' => 'Ukuran dokumen bukti maksimal 2 MB (2048 KB).',
        ];
    }

    #[Override]
    protected function failedValidation(Validator $validator): void
    {
        $firstError = $validator->errors()->first();

        throw new HttpResponseException(response()->json([
            'success' => false,
            'message' => $firstError ?: 'Validasi Pengajuan Izin Gagal.',
            'errors' => $validator->errors(),
        ], 422));
    }
}
