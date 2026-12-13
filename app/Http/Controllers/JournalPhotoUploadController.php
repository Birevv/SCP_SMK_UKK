<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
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

            $geoValidated = $request->validate([
                'latitude' => ['nullable', 'numeric', 'between:-90,90'],
                'longitude' => ['nullable', 'numeric', 'between:-180,180'],
                'accuracy' => ['nullable', 'numeric', 'min:0'],
                'location_label' => ['nullable', 'string', 'max:255'],
            ]);

            $locationMeta = null;
            if (isset($geoValidated['latitude'], $geoValidated['longitude'])) {
                $locationMeta = [
                    'latitude' => round((float) $geoValidated['latitude'], 6),
                    'longitude' => round((float) $geoValidated['longitude'], 6),
                    'accuracy' => isset($geoValidated['accuracy']) ? round((float) $geoValidated['accuracy'], 1) : null,
                    'label' => $geoValidated['location_label'] ?? null,
                ];
            }

            return response()->json([
                'success' => true,
                'path' => $storagePath,
                'url' => Storage::disk('public')->url($storagePath),
                'filename' => $filename,
                'size' => $size,
                'size_formatted' => $this->formatBytes($size),
                'mime' => $mimeType,
                'captured_at' => now('Asia/Jakarta')->translatedFormat('d M Y, H:i:s'),
                'location' => $locationMeta,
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

    /**
     * Resolve human-readable Indonesian address from GPS coordinates (cached server-side).
     * When accuracy is coarse (> 50m, typical on desktop/Wi-Fi), omit street/hamlet level
     * to avoid misleading neighbouring hamlet/road names.
     */
    public function reverseGeocode(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'lat' => ['required', 'numeric', 'between:-90,90'],
            'lng' => ['required', 'numeric', 'between:-180,180'],
            'accuracy' => ['nullable', 'numeric', 'min:0'],
        ]);

        $lat = (float) $validated['lat'];
        $lng = (float) $validated['lng'];
        $accuracy = isset($validated['accuracy']) ? (float) $validated['accuracy'] : null;
        $isCoarse = $accuracy !== null && $accuracy > 50.0;

        $precision = $isCoarse ? 3 : 4;
        $mode = $isCoarse ? 'coarse' : 'fine';
        $cacheKey = "geo_rev_{$mode}_".number_format($lat, $precision, '.', '').'_'.number_format($lng, $precision, '.', '');

        $address = Cache::remember($cacheKey, now()->addMinutes(30), function () use ($lat, $lng, $isCoarse): ?string {
            return $this->fetchNominatimAddress($lat, $lng, $isCoarse)
                ?? $this->fetchBigDataCloudAddress($lat, $lng, $isCoarse);
        });

        return response()->json([
            'success' => filled($address),
            'address' => $address,
            'granularity' => $mode,
        ]);
    }

    protected function fetchNominatimAddress(float $lat, float $lng, bool $isCoarse = false): ?string
    {
        try {
            $response = Http::timeout(4)
                ->withHeaders([
                    'User-Agent' => 'SCP-SMK-Terpadu/1.0 (Attendance Geolocation)',
                    'Accept-Language' => 'id,en;q=0.8',
                ])
                ->get('https://nominatim.openstreetmap.org/reverse', [
                    'format' => 'jsonv2',
                    'lat' => $lat,
                    'lon' => $lng,
                    'zoom' => $isCoarse ? 14 : 17,
                    'addressdetails' => 1,
                ]);

            if (! $response->successful()) {
                return null;
            }

            $addr = $response->json('address');
            if (! is_array($addr)) {
                return null;
            }

            if ($isCoarse) {
                $rawParts = [
                    $addr['city_district'] ?? $addr['subdistrict'] ?? $addr['municipality'] ?? $addr['town'] ?? null,
                    $addr['county'] ?? $addr['city'] ?? $addr['regency'] ?? null,
                    $addr['state'] ?? null,
                ];
            } else {
                $rawParts = [
                    $addr['road'] ?? $addr['amenity'] ?? $addr['building'] ?? null,
                    $addr['village'] ?? $addr['suburb'] ?? null,
                    $addr['city_district'] ?? $addr['subdistrict'] ?? $addr['municipality'] ?? null,
                    $addr['city'] ?? $addr['town'] ?? $addr['county'] ?? $addr['regency'] ?? null,
                    $addr['state'] ?? null,
                ];
            }

            return $this->joinUniqueAddressParts($rawParts);
        } catch (\Throwable) {
            return null;
        }
    }

    protected function fetchBigDataCloudAddress(float $lat, float $lng, bool $isCoarse = false): ?string
    {
        try {
            $response = Http::timeout(4)->get('https://api.bigdatacloud.net/data/reverse-geocode-client', [
                'latitude' => $lat,
                'longitude' => $lng,
                'localityLanguage' => 'id',
            ]);

            if (! $response->successful()) {
                return null;
            }

            $data = $response->json();
            if (! is_array($data)) {
                return null;
            }

            $rawParts = $isCoarse
                ? [
                    $data['city'] ?? $data['locality'] ?? null,
                    $data['principalSubdivision'] ?? null,
                ]
                : [
                    $data['locality'] ?? null,
                    $data['city'] ?? null,
                    $data['principalSubdivision'] ?? null,
                ];

            return $this->joinUniqueAddressParts($rawParts);
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * @param  array<int, mixed>  $parts
     */
    protected function joinUniqueAddressParts(array $parts): ?string
    {
        $seen = [];
        $clean = [];

        foreach ($parts as $part) {
            if (! is_string($part)) {
                continue;
            }
            $trimmed = trim($part);
            if ($trimmed === '') {
                continue;
            }
            $key = mb_strtolower($trimmed);
            if (isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;
            $clean[] = $trimmed;
        }

        return ! empty($clean) ? implode(', ', array_slice($clean, 0, 4)) : null;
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
