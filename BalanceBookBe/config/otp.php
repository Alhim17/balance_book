<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Konfigurasi OTP Pendaftaran
    |--------------------------------------------------------------------------
    |
    | Dipakai oleh App\Services\RegistrationOtpService. Bisa diubah lewat .env
    | tanpa perlu mengubah kode.
    |
    */

    // Masa berlaku satu kode OTP.
    'expiry_minutes' => (int) env('OTP_EXPIRY_MINUTES', 5),

    // Batas salah memasukkan kode sebelum pendaftaran dibatalkan.
    'max_attempts' => (int) env('OTP_MAX_ATTEMPTS', 5),

    // Jeda minimal sebelum boleh "kirim ulang" kode.
    'resend_seconds' => (int) env('OTP_RESEND_SECONDS', 60),

    // Batas jumlah kode per satu sesi pendaftaran (anti-spam).
    'max_resends' => (int) env('OTP_MAX_RESENDS', 5),

    // Mode pengembangan: tulis kode OTP ke storage/logs/laravel.log supaya
    // kode selalu bisa diambil walau email gagal/masuk spam.
    // JANGAN diaktifkan di produksi.
    'log_code' => (bool) env('OTP_LOG_CODE', false),

];
