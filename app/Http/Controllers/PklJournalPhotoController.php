<?php

namespace App\Http\Controllers;

use App\Models\PklJournal;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use ZipArchive;

class PklJournalPhotoController extends Controller
{
    private const MAX_BULK_DOWNLOAD_ITEMS = 50;

    public function download(Request $request, PklJournal $pklJournal): BinaryFileResponse
    {
        Gate::authorize('view', $pklJournal);

        $allPhotos = $pklJournal->getAllPhotoPaths();
        $index = max(0, (int) $request->query('index', 0));
        $selectedPhoto = $allPhotos[$index] ?? $allPhotos[0] ?? null;

        if (! $selectedPhoto) {
            abort(404, 'Bukti foto tidak ditemukan untuk jurnal PKL ini.');
        }

        $relativePath = ltrim(str_replace('\\', '/', $selectedPhoto), '/');
        if (str_contains($relativePath, '..') || ! Storage::disk('public')->exists($relativePath)) {
            abort(404, 'File bukti foto tidak ditemukan di penyimpanan server.');
        }

        $absolutePath = Storage::disk('public')->path($relativePath);
        $ext = pathinfo($absolutePath, PATHINFO_EXTENSION) ?: 'jpg';
        $studentSlug = Str::slug($pklJournal->student?->full_name ?? 'siswa', '_');
        $dateStr = $pklJournal->date?->format('Y-m-d') ?? now()->format('Y-m-d');
        $suffix = count($allPhotos) > 1 ? '_'.($index + 1) : '';
        $downloadName = "PKL_{$studentSlug}_{$dateStr}{$suffix}.{$ext}";

        return response()->download($absolutePath, $downloadName);
    }

    public function downloadBulk(Request $request): BinaryFileResponse
    {
        $idsParam = $request->query('ids', '');
        $rawIds = is_array($idsParam)
            ? array_map('intval', $idsParam)
            : array_map('intval', explode(',', (string) $idsParam));

        $ids = array_values(array_unique(array_filter($rawIds, fn (int $id): bool => $id > 0)));

        if (empty($ids)) {
            abort(422, 'Pilih minimal satu jurnal PKL untuk mengunduh foto.');
        }

        if (count($ids) > self::MAX_BULK_DOWNLOAD_ITEMS) {
            abort(422, 'Maksimal '.self::MAX_BULK_DOWNLOAD_ITEMS.' bukti foto yang dapat diunduh sekaligus dalam satu arsip ZIP.');
        }

        $journals = PklJournal::with('student')
            ->whereIn('id', $ids)
            ->whereNotNull('activity_photo')
            ->orderBy('date')
            ->get()
            ->filter(fn (PklJournal $j) => Gate::allows('view', $j));

        if ($journals->isEmpty()) {
            abort(404, 'Tidak ada bukti foto yang tersedia untuk diunduh.');
        }

        if (! class_exists(ZipArchive::class)) {
            abort(500, 'Ekstensi ZIP PHP tidak aktif di server.');
        }

        $tmpBase = tempnam(sys_get_temp_dir(), 'pkl_photos_');
        if ($tmpBase === false) {
            abort(500, 'Gagal menyiapkan berkas sementara arsip ZIP.');
        }
        $tmpZip = $tmpBase.'.zip';
        @unlink($tmpBase);

        $zip = new ZipArchive;
        if ($zip->open($tmpZip, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            abort(500, 'Gagal membuat arsip ZIP bukti foto.');
        }

        $added = 0;
        $usedNames = [];

        foreach ($journals as $journal) {
            foreach ($journal->getAllPhotoPaths() as $photoPath) {
                $relativePath = ltrim(str_replace('\\', '/', $photoPath), '/');
                if (str_contains($relativePath, '..') || ! Storage::disk('public')->exists($relativePath)) {
                    continue;
                }

                $absolutePath = Storage::disk('public')->path($relativePath);
                $ext = pathinfo($absolutePath, PATHINFO_EXTENSION) ?: 'jpg';
                $studentSlug = Str::slug($journal->student?->full_name ?? 'siswa', '_');
                $dateStr = $journal->date?->format('Y-m-d') ?? 'tanggal';
                $entryName = "PKL_{$studentSlug}_{$dateStr}.{$ext}";

                if (isset($usedNames[$entryName])) {
                    $usedNames[$entryName]++;
                    $entryName = "PKL_{$studentSlug}_{$dateStr}_{$usedNames[$entryName]}.{$ext}";
                } else {
                    $usedNames[$entryName] = 1;
                }

                $zip->addFile($absolutePath, $entryName);
                $added++;
            }
        }

        $zip->close();

        if ($added === 0) {
            @unlink($tmpZip);
            abort(404, 'Tidak ada file foto fisik yang ditemukan di penyimpanan.');
        }

        $zipFileName = 'Bukti_Foto_PKL_'.now('Asia/Jakarta')->format('Ymd_His').'.zip';

        return response()->download($tmpZip, $zipFileName)->deleteFileAfterSend(true);
    }
}
