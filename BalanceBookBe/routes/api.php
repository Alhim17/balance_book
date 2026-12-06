<?php

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\DashboardController;
use App\Http\Controllers\Api\ExportController;
use App\Http\Controllers\Api\ReportController;
use App\Http\Controllers\Api\SettingsController;
use App\Http\Controllers\Api\TransactionController;
use Illuminate\Support\Facades\Route;

// Pendaftaran dua langkah (OTP via email).
// Langkah 1: kirim kode. Langkah 2: verifikasi -> akun dibuat + token.
Route::post('/register', [AuthController::class, 'register'])->middleware('throttle:6,1');
Route::post('/register/verify', [AuthController::class, 'verifyRegistrationOtp'])->middleware('throttle:12,1');
Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:15,1');
Route::post('/google-login', [AuthController::class, 'googleLogin'])->middleware('throttle:15,1');

Route::middleware('auth.api')->group(function () {
    Route::get('/me', [AuthController::class, 'me']);
    Route::post('/logout', [AuthController::class, 'logout']);

    Route::get('/dashboard/summary', [DashboardController::class, 'summary']);
    Route::get('/reports/overview', [ReportController::class, 'overview']);

    Route::get('/settings', [SettingsController::class, 'show']);
    Route::patch('/settings', [SettingsController::class, 'update']);

    Route::get('/transactions', [TransactionController::class, 'index']);
    Route::post('/transactions', [TransactionController::class, 'store']);
    Route::get('/transactions/recent', [TransactionController::class, 'recent']);
    Route::get('/transactions/categories', [TransactionController::class, 'categories']);

    // PENTING: /recent harus terdaftar SEBELUM /{id} agar tidak tertangkap sebagai id.
    Route::get('/transactions/{id}', [TransactionController::class, 'show'])->whereNumber('id');
    Route::match(['put', 'patch'], '/transactions/{id}', [TransactionController::class, 'update'])->whereNumber('id');
    Route::delete('/transactions/{id}', [TransactionController::class, 'destroy'])->whereNumber('id');

    Route::get('/export/csv', [ExportController::class, 'csv']);
});
