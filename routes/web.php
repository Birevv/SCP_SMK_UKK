<?php

use App\Http\Controllers\AttendanceReportExportController;
use App\Http\Controllers\AttendanceReportPrintController;
use App\Http\Controllers\DocsController;
use App\Http\Controllers\DownloadPageController;
use App\Http\Controllers\JournalPhotoUploadController;
use App\Http\Controllers\LandingController;
use App\Http\Controllers\PklAssessmentPrintController;
use App\Http\Controllers\PklJournalExportController;
use App\Http\Controllers\PklJournalPhotoController;
use App\Http\Controllers\PklMonitoringReportPrintController;
use App\Http\Middleware\DisableBrowserCache;
use App\Http\Middleware\EnforceWebIdleTimeout;
use App\Http\Middleware\LandingSecurityHeaders;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Session\Middleware\AuthenticateSession;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Route;
use Illuminate\View\Middleware\ShareErrorsFromSession;

/*
|--------------------------------------------------------------------------
| Web Routes
|--------------------------------------------------------------------------
|
| Halaman landing publik berada di root ('/').
| Panel Filament dipasang pada path '/app'.
|
*/

// Halaman Landing Publik (Stateless - Tanpa Session, Cookie, & DB Query)
Route::get('/', LandingController::class)
    ->withoutMiddleware([
        EncryptCookies::class,
        AddQueuedCookiesToResponse::class,
        StartSession::class,
        AuthenticateSession::class,
        ShareErrorsFromSession::class,
        PreventRequestForgery::class,
        VerifyCsrfToken::class,
    ])
    ->middleware(LandingSecurityHeaders::class)
    ->name('landing');

// Halaman Unduh Aplikasi Mobile SCP (Stateless)
Route::get('/download', DownloadPageController::class)
    ->withoutMiddleware([
        EncryptCookies::class,
        AddQueuedCookiesToResponse::class,
        StartSession::class,
        AuthenticateSession::class,
        ShareErrorsFromSession::class,
        PreventRequestForgery::class,
        VerifyCsrfToken::class,
    ])
    ->middleware(LandingSecurityHeaders::class)
    ->name('download');

// Direct Download Endpoint APK Mobile SCP (Redirect / Direct file download)
Route::get('/download/apk', [DownloadPageController::class, 'directDownload'])
    ->withoutMiddleware([
        EncryptCookies::class,
        AddQueuedCookiesToResponse::class,
        StartSession::class,
        AuthenticateSession::class,
        ShareErrorsFromSession::class,
        PreventRequestForgery::class,
        VerifyCsrfToken::class,
    ])
    ->middleware(LandingSecurityHeaders::class)
    ->name('download.apk');

// Halaman Dokumentasi Resmi SCP (Laravel Docs Style - Inspirasi UKK)
Route::get('/docs/{section?}', [DocsController::class, 'index'])
    ->withoutMiddleware([
        EncryptCookies::class,
        AddQueuedCookiesToResponse::class,
        StartSession::class,
        AuthenticateSession::class,
        ShareErrorsFromSession::class,
        PreventRequestForgery::class,
        VerifyCsrfToken::class,
    ])
    ->middleware(LandingSecurityHeaders::class)
    ->name('docs');

// Redirect Permanen URL Auth Lama ke Panel (/app)
Route::get('/login', [LandingController::class, 'redirectToLogin'])
    ->name('login');

Route::get('/password-reset/{any}', [LandingController::class, 'redirectToPasswordReset'])
    ->where('any', '.*')
    ->name('legacy.password-reset');

// Cetak Laporan Rekap Presensi (PDF / Print View)
Route::get('/attendance-report/print', [AttendanceReportPrintController::class, 'print'])
    ->middleware(['auth'])
    ->name('attendance-report.print');

// Ekspor Laporan Rekap Presensi (Excel / .xlsx)
Route::get('/attendance-report/export-excel', [AttendanceReportExportController::class, 'export'])
    ->middleware(['auth'])
    ->name('attendance-report.export-excel');

// Route terautentikasi PKL & Upload Foto Realtime (wajib auth + idle timeout + no-cache)
Route::middleware(['auth', EnforceWebIdleTimeout::class, DisableBrowserCache::class])->group(function () {
    // Upload Foto Realtime Jurnal Mengajar & Jurnal PKL
    Route::post('/journals/upload-realtime-photo', [JournalPhotoUploadController::class, 'upload'])
        ->middleware(['throttle:30,1'])
        ->name('admin.journals.upload-realtime-photo');

    // Reverse Geocoding untuk keterangan alamat lokasi pada watermark foto realtime
    Route::get('/journals/reverse-geocode', [JournalPhotoUploadController::class, 'reverseGeocode'])
        ->middleware(['throttle:60,1'])
        ->name('admin.journals.reverse-geocode');

    // Download Bukti Foto Jurnal PKL (Satuan & Bulk ZIP untuk Print)
    Route::get('/pkl-journals/download-photos-bulk', [PklJournalPhotoController::class, 'downloadBulk'])
        ->name('pkl-journals.download-photos-bulk');

    Route::get('/pkl-journals/{pklJournal}/download-photo', [PklJournalPhotoController::class, 'download'])
        ->name('pkl-journals.download-photo');

    // Export Jurnal PKL Bulanan (PDF/Print & Excel) - PKL-01
    Route::get('/pkl-journals/export-monthly-print', [PklJournalExportController::class, 'printMonthly'])
        ->name('pkl-journals.export-monthly-print');

    Route::get('/pkl-journals/export-monthly-excel', [PklJournalExportController::class, 'exportMonthlyExcel'])
        ->name('pkl-journals.export-monthly-excel');

    // Download Template Laporan Akhir PKL (Auto-Fill Biodata Siswa & DUDI) - PKL-18
    Route::get('/pkl/report-template/download', [PklJournalExportController::class, 'downloadReportTemplate'])
        ->name('pkl.report-template.download');

    // Cetak Raport PKL Industri (PDF/Print) - PKL-10
    Route::get('/pkl-assessments/{pklAssessment}/print', [PklAssessmentPrintController::class, 'print'])
        ->name('pkl-assessments.print');

    // Cetak Lembar Monitoring Pembimbing Sekolah (PDF/Print)
    Route::get('/pkl-monitoring-reports/print', [PklMonitoringReportPrintController::class, 'print'])
        ->name('pkl-monitoring-reports.print');
});
