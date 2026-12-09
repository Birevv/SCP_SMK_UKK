<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class JournalPhotoUploadController extends Controller
{
    /**
     * Upload realtime photo taken from camera or file picker (base64 or multipart file).
     * Supports both journal photos (up to 5MB) and leave request attachments (up to 2MB).
     */
    public function upload(Request $request): JsonResponse
    {
        try {
            $folder = (string) $request->input('folder', 'journal_photos');
            if (! in_array($folder, ['journal_photos', 'pkl_journal_photos', 'pkl_monitoring_photos', 'leave_attachments'], true)) {
                return response()->json([
                    'success' => false,
                    'message' => 'Folder tujuan unggahan tidak valid.',
                ], 422);
            }

            /** @var User|null $user */
            $user = Auth::user();
            if (! $user || ! $this->canUploadToFolder($user, $folder)) {
                return response()->json([
                    'success' => false,
                    'message' => 'Anda tidak memiliki izin mengunggah berkas ke folder ini.',
                ], 403);
            }

            $isLeaveAttachment = $folder === 'leave_attachments';
            $maxBytes = $isLeaveAttachment ? (2048 * 1024) : (5120 * 1024);
            $maxKb = $isLeaveAttachment ? 2048 : 5120;
            $prefix = match ($folder) {
                'leave_attachments' => 'leave_doc_',
                'pkl_journal_photos' => 'pkl_realtime_',
                'pkl_monitoring_photos' => 'pkl_mon_',
                default => 'realtime_',
            };

            $filePayload = $request->file('photo')
                ?? $request->file('attachment_photo')
                ?? $request->file('file');

            if ($request->has('photo_base64') && ! empty($request->input('photo_base64'))) {
                $base64Data = trim((string) $request->input('photo_base64'));

                if (! preg_match('/^data:image\/(png|webp|jpeg|jpg);base64,/', $base64Data)) {
                    return response()->json([
                        'success' => false,
                        'message' => 'Format gambar realtime harus berupa JPG, PNG, atau WEBP.',
                    ], 422);
                }

                $base64Payload = substr($base64Data, strpos($base64Data, ',') + 1);
                $decodedData = base64_decode($base64Payload, true);
                if ($decodedData === false || $decodedData === '') {
                    return response()->json([
                        'success' => false,
                        'message' => 'Format gambar realtime tidak valid.',
                    ], 422);
                }

                $size = strlen($decodedData);
                if ($size > $maxBytes) {
                    return response()->json([
                        'success' => false,
                        'message' => "Ukuran berkas ({$this->formatBytes($size)}) melebihi batas maksimal {$maxKb} KB.",
                    ], 422);
                }

                $imageInfo = @getimagesizefromstring($decodedData);
                $detectedMime = is_array($imageInfo) ? ($imageInfo['mime'] ?? null) : null;
                $extension = $this->resolveSafeExtensionFromMime($detectedMime, false);

                if (! $extension) {
                    return response()->json([
                        'success' => false,
                        'message' => 'Konten berkas bukan gambar valid (JPG, PNG, atau WEBP).',
                    ], 422);
                }

                $filename = $prefix.now()->format('Ymd_His').'_'.Str::random(10).'.'.$extension;
                $storagePath = $folder.'/'.$filename;

                Storage::disk('public')->put($storagePath, $decodedData);
                $mimeType = (string) $detectedMime;
            } elseif ($filePayload) {
                $allowedMimes = $isLeaveAttachment
                    ? ['jpg', 'jpeg', 'png', 'webp', 'pdf']
                    : ['jpg', 'jpeg', 'png', 'webp'];
                $allowedCsv = implode(',', $allowedMimes);

                $request->validate([
                    'photo' => "sometimes|file|mimes:{$allowedCsv}|extensions:{$allowedCsv}|max:{$maxKb}",
                    'attachment_photo' => "sometimes|file|mimes:{$allowedCsv}|extensions:{$allowedCsv}|max:{$maxKb}",
                    'file' => "sometimes|file|mimes:{$allowedCsv}|extensions:{$allowedCsv}|max:{$maxKb}",
                ], [
                    'mimes' => 'Format berkas harus berupa '.strtoupper(implode(', ', $allowedMimes)).'.',
                    'extensions' => 'Ekstensi berkas harus berupa '.strtoupper(implode(', ', $allowedMimes)).'.',
                    'max' => "Ukuran berkas maksimal {$maxKb} KB.",
                ]);

                $detectedMime = $filePayload->getMimeType();
                $extension = $this->resolveSafeExtensionFromMime($detectedMime, $isLeaveAttachment);

                if (! $extension) {
                    return response()->json([
                        'success' => false,
                        'message' => 'Format berkas tidak diizinkan.',
                    ], 422);
                }

                if ($extension !== 'pdf') {
                    $realPath = $filePayload->getRealPath();
                    $imageInfo = $realPath ? @getimagesize($realPath) : false;
                    if (! is_array($imageInfo)) {
                        return response()->json([
                            'success' => false,
                            'message' => 'Konten berkas bukan gambar yang valid.',
                        ], 422);
                    }
                }

                $filename = $prefix.now()->format('Ymd_His').'_'.Str::random(10).'.'.$extension;
                $storagePath = $filePayload->storeAs($folder, $filename, 'public');
                $size = $filePayload->getSize();
                $mimeType = (string) $detectedMime;
            } else {
                return response()->json([
                    'success' => false,
                    'message' => 'Tidak ada data foto atau berkas yang dikirim.',
                ], 422);
            }

            return response()->json([
                'success' => true,
                'path' => $storagePath,
                'url' => Storage::disk('public')->url($storagePath),
                'filename' => $filename,
                'size' => $size,
                'size_formatted' => $this->formatBytes($size),
                'mime' => $mimeType,
                'captured_at' => now()->translatedFormat('d M Y, H:i:s'),
            ]);
        } catch (\Illuminate\Validation\ValidationException $ve) {
            return response()->json([
                'success' => false,
                'message' => $ve->validator->errors()->first(),
                'errors' => $ve->errors(),
            ], 422);
        } catch (\Throwable $e) {
            report($e);

            return response()->json([
                'success' => false,
                'message' => 'Gagal memproses berkas. Silakan coba lagi.',
            ], 500);
        }
    }

    protected function canUploadToFolder(User $user, string $folder): bool
    {
        $roleName = $user->role?->name;

        if ($user->hasRole('Super Admin') || $roleName === 'Super Admin') {
            return true;
        }

        return match ($folder) {
            'journal_photos', 'pkl_monitoring_photos' => $user->hasAnyRole(['Waka Kurikulum', 'Guru', 'Wali Kelas', 'Guru BK'])
                || in_array($roleName, ['Waka Kurikulum', 'Guru', 'Wali Kelas', 'Guru BK'], true),
            'pkl_journal_photos' => $user->hasRole('Siswa') || $roleName === 'Siswa',
            'leave_attachments' => $user->hasAnyRole(['Waka Kurikulum', 'Wali Kelas', 'Guru BK', 'Siswa'])
                || in_array($roleName, ['Waka Kurikulum', 'Wali Kelas', 'Guru BK', 'Siswa'], true),
            default => false,
        };
    }

    protected function resolveSafeExtensionFromMime(?string $mime, bool $allowPdf): ?string
    {
        return match ($mime) {
            'image/jpeg', 'image/pjpeg' => 'jpg',
            'image/png' => 'png',
            'image/webp' => 'webp',
            'application/pdf' => $allowPdf ? 'pdf' : null,
            default => null,
        };
    }

    protected function formatBytes(int $bytes): string
    {
        if ($bytes < 1024) {
            return $bytes.' B';
        }
        if ($bytes < 1048576) {
            return round($bytes / 1024, 1).' KB';
        }

        return round($bytes / 1048576, 2).' MB';
    }
}
