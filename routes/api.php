<?php

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\ForgotPasswordOtpController;
use App\Http\Controllers\Api\Homeroom\DashboardController as HomeroomDashboardController;
use App\Http\Controllers\Api\Homeroom\LeaveRequestController as HomeroomLeaveRequestController;
use App\Http\Controllers\Api\Homeroom\StudentController as HomeroomStudentController;
use App\Http\Controllers\Api\IndustryMentorController;
use App\Http\Controllers\Api\MediaController;
use App\Http\Controllers\Api\ReferenceController;
use App\Http\Controllers\Api\StudentApiController;
use App\Http\Controllers\Api\StudentPklJournalController;
use App\Http\Controllers\Api\Teacher\DashboardController as TeacherDashboardController;
use App\Http\Controllers\Api\Teacher\JournalController as TeacherJournalController;
use App\Http\Controllers\Api\Teacher\ScheduleController as TeacherScheduleController;
use App\Http\Controllers\JournalPhotoUploadController;
use App\Http\Middleware\EnforceSanctumIdleTimeout;
use Illuminate\Support\Facades\Route;

// Public Routes
Route::post('/login', [AuthController::class, 'login']);
Route::post('/forgot-password/send-otp', [ForgotPasswordOtpController::class, 'sendOtp']);
Route::post('/forgot-password/reset', [ForgotPasswordOtpController::class, 'resetPassword']);

// Authenticated Routes (Memerlukan Token Sanctum & Auto-Logout Idle Timeout)
Route::middleware([EnforceSanctumIdleTimeout::class, 'auth:sanctum'])->group(function () {

    // Auth & Profile (Semua role bisa akses)
    Route::post('/logout', [AuthController::class, 'logout']);
    Route::get('/me', [AuthController::class, 'me']);
    Route::get('/user', [AuthController::class, 'me']);
    Route::put('/profile', [AuthController::class, 'updateProfile']);
    Route::put('/profile/password', [AuthController::class, 'changePassword']);

    // Reverse Geocoding untuk keterangan alamat lokasi pada watermark foto mobile
    Route::get('/reverse-geocode', [JournalPhotoUploadController::class, 'reverseGeocode'])
        ->middleware(['throttle:60,1']);

    // Streaming media/foto terautentikasi untuk Mobile & Flutter Web (CORS + bebas ketergantungan symlink)
    Route::get('/media/{path}', [MediaController::class, 'show'])
        ->where('path', '.*');

    // Reference Data (Untuk Dropdown Form - Semua role bisa akses)
    Route::prefix('references')->group(function () {
        Route::get('/classrooms', [ReferenceController::class, 'classrooms']);
        Route::get('/rooms', [ReferenceController::class, 'rooms']);
        Route::get('/subjects', [ReferenceController::class, 'subjects']);
        Route::get('/calendar-events', [ReferenceController::class, 'calendarEvents']);
    });

    // Student API (Hanya Siswa)
    Route::prefix('student')->middleware('role:Siswa')->group(function () {
        Route::get('/dashboard', [StudentApiController::class, 'dashboard']);
        Route::get('/schedules', [StudentApiController::class, 'schedules']);
        Route::get('/schedules/today', [StudentApiController::class, 'todaySchedule']);
        Route::get('/attendance-summary', [StudentApiController::class, 'attendanceSummary']);
        Route::get('/attendance-history', [StudentApiController::class, 'attendanceHistory']);
        Route::get('/leave-requests', [StudentApiController::class, 'leaveRequests']);
        Route::post('/leave-requests', [StudentApiController::class, 'storeLeaveRequest']);
        Route::delete('/leave-requests/{leaveRequest}', [StudentApiController::class, 'destroyLeaveRequest']);
        Route::get('/pkl-journals', [StudentPklJournalController::class, 'index']);
        Route::post('/pkl-journals', [StudentPklJournalController::class, 'store']);
        Route::get('/pkl-journals/{pklJournal}', [StudentPklJournalController::class, 'show']);
        Route::put('/pkl-journals/{pklJournal}', [StudentPklJournalController::class, 'update']);
        Route::post('/pkl-journals/{pklJournal}', [StudentPklJournalController::class, 'update']);
    });

    // Teacher API (Guru, Wali Kelas & Guru BK yang Mengajar)
    Route::prefix('teacher')->middleware('role:Guru|Wali Kelas|Guru BK')->group(function () {
        Route::get('/dashboard', [TeacherDashboardController::class, 'index']);
        Route::get('/schedules', [TeacherScheduleController::class, 'index']);
        Route::post('/schedules', [TeacherScheduleController::class, 'store']);
        Route::get('/schedules/{schedule}/students', [TeacherScheduleController::class, 'students']);
        Route::post('/journals', [TeacherJournalController::class, 'store']);
        Route::get('/journals', [TeacherJournalController::class, 'index']);
        Route::get('/journals/{journal}', [TeacherJournalController::class, 'show']);
        Route::put('/journals/{journal}', [TeacherJournalController::class, 'update']);
        Route::post('/journals/{journal}', [TeacherJournalController::class, 'update']);
    });

    // Homeroom & Tim Kesiswaan (Wali Kelas & Guru BK) API
    Route::prefix('homeroom')->middleware('role:Wali Kelas|Guru BK')->group(function () {
        Route::get('/dashboard', [HomeroomDashboardController::class, 'index']);
        Route::get('/classrooms', [HomeroomDashboardController::class, 'classrooms']);
        Route::get('/students', [HomeroomStudentController::class, 'index']);
        Route::get('/leave-requests', [HomeroomLeaveRequestController::class, 'index']);
        Route::get('/leave-requests/{leaveRequest}', [HomeroomLeaveRequestController::class, 'show']);
        Route::put('/leave-requests/{leaveRequest}/verify', [HomeroomLeaveRequestController::class, 'verify']);
    });

    // Industry Mentor (Pembimbing Industri / DUDI) API
    Route::prefix('industry')->middleware('role:Pembimbing Industri')->group(function () {
        Route::get('/dashboard', [IndustryMentorController::class, 'dashboard']);
        Route::get('/journals', [IndustryMentorController::class, 'journals']);
        Route::put('/journals/{pklJournal}/validate', [IndustryMentorController::class, 'validateJournal']);
        Route::get('/placements', [IndustryMentorController::class, 'placements']);
        Route::put('/placements/{pklPlacement}/assessment', [IndustryMentorController::class, 'saveAssessment']);
    });

});
