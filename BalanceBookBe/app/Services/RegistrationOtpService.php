<?php

namespace App\Services;

use App\Mail\RegistrationOtpMail;
use App\Models\RegistrationOtp;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * RegistrationOtpService
 * ----------------------
 * Alur pendaftaran dua langkah:
 *
 *   1. request()  -> kode 6 digit dikirim ke email, akun BELUM dibuat.
 *   2. verify()   -> kode benar => user dibuat (email_verified_at terisi).
 *
 * Catatan keamanan:
 *  - Kode disimpan sebagai hash (Hash::make), bukan plaintext.
 *  - Password calon user juga sudah di-hash sebelum disimpan.
 *  - Ada batas percobaan salah, batas kirim ulang, dan masa berlaku kode.
 */
class RegistrationOtpService
{
    /**
     * Buat (atau perbarui) kode OTP lalu kirim ke email pendaftar.
     *
     * @return array{expires_in:int, resend_in:int, resend_count:int}
     */
    public function request(string $name, string $email, string $password): array
    {
        $email = $this->normalizeEmail($email);
        $expiryMinutes = max(1, (int) config('otp.expiry_minutes', 5));
        $resendSeconds = max(0, (int) config('otp.resend_seconds', 60));
        $maxResends = max(1, (int) config('otp.max_resends', 5));

        RegistrationOtp::query()->where('expires_at', '<', now())->delete();

        $existing = RegistrationOtp::query()->where('email', $email)->first();

        if ($existing && $existing->last_sent_at->greaterThan(now()->subSeconds($resendSeconds))) {
            // Sisa waktu tunggu = waktu buka kunci - sekarang.
            $unlockAt = $existing->last_sent_at->copy()->addSeconds($resendSeconds);
            $wait = max(1, (int) ceil(now()->diffInSeconds($unlockAt)));

            throw ValidationException::withMessages([
                'email' => "Kode baru bisa dikirim ulang dalam {$wait} detik.",
            ])->status(429);
        }

        if ($existing && $existing->resend_count >= $maxResends) {
            $existing->delete();

            throw ValidationException::withMessages([
                'email' => 'Terlalu banyak permintaan kode. Silakan mulai pendaftaran lagi.',
            ])->status(429);
        }

        $code = $this->generateCode();

        // Mode dev: kode juga ditulis ke log agar selalu bisa diambil
        // walau email telat/gagal. Dimatikan secara default.
        if ((bool) config('otp.log_code', false)) {
            Log::info('OTP pendaftaran (mode dev OTP_LOG_CODE)', [
                'email' => $email,
                'code' => $code,
                'expires_in_minutes' => $expiryMinutes,
            ]);
        }

        $record = RegistrationOtp::query()->updateOrCreate(
            ['email' => $email],
            [
                'name' => trim($name),
                'password' => Hash::make($password),
                'code_hash' => Hash::make($code),
                'attempts' => 0,
                'resend_count' => $existing ? $existing->resend_count + 1 : 1,
                'last_sent_at' => now(),
                'expires_at' => now()->addMinutes($expiryMinutes),
            ],
        );

        try {
            $this->sendOtpMail($email, $code, $expiryMinutes, trim($name));
        } catch (Throwable $e) {
            // Jangan biarkan baris "pending" menggantung saat SMTP gagal,
            // supaya user bisa langsung mencoba lagi.
            $record->delete();

            Log::error('Gagal mengirim email OTP pendaftaran', [
                'email' => $email,
                'error' => $e->getMessage(),
            ]);

            if ((bool) config('otp.log_code', false)) {
                Log::info('OTP pendaftaran (fallback log setelah SMTP gagal)', [
                    'email' => $email,
                    'code' => $code,
                ]);
            }

            throw ValidationException::withMessages([
                'email' => 'Gagal mengirim email OTP. Periksa pengaturan SMTP (MAIL_USERNAME & MAIL_PASSWORD).',
            ])->status(503);
        }

        return [
            'expires_in' => $expiryMinutes * 60,
            'resend_in' => $resendSeconds,
            'resend_count' => $record->resend_count,
        ];
    }

    /**
     * Verifikasi kode OTP. Bila benar: buat user baru dan hapus data pending.
     *
     * @throws ValidationException
     */
    public function verify(string $email, string $code): User
    {
        $email = $this->normalizeEmail($email);
        $maxAttempts = max(1, (int) config('otp.max_attempts', 5));

        // Commit increment/delete sebelum melempar ValidationException agar percobaan salah tidak ter-rollback.
        $outcome = DB::transaction(function () use ($email, $code, $maxAttempts): array {
            $record = RegistrationOtp::query()->where('email', $email)->lockForUpdate()->first();

            if (! $record) {
                return ['error' => ['code' => 'Kode OTP tidak ditemukan. Silakan kirim ulang kode.']];
            }

            if ($record->expires_at->isPast()) {
                $record->delete();

                return ['error' => ['code' => 'Kode OTP sudah kedaluwarsa. Silakan kirim ulang kode.']];
            }

            if (! Hash::check($code, $record->code_hash)) {
                $record->increment('attempts');
                $remaining = $maxAttempts - $record->attempts;

                if ($remaining <= 0) {
                    $record->delete();

                    return ['error' => ['code' => 'Terlalu banyak kode salah. Silakan kirim ulang kode.']];
                }

                return ['error' => ['code' => "Kode OTP salah. Sisa percobaan: {$remaining}."]];
            }

            if (User::query()->where('email', $email)->exists()) {
                $record->delete();

                return ['error' => ['email' => 'Email ini sudah terdaftar. Silakan masuk.']];
            }

            $user = User::query()->create([
                'name' => $record->name,
                'email' => $record->email,
                'password' => $record->password, // sudah di-hash saat request()
            ]);

            $user->forceFill(['email_verified_at' => now()])->save();
            $user->refresh();
            $record->delete();

            return ['user' => $user];
        });

        if (isset($outcome['error'])) {
            throw ValidationException::withMessages($outcome['error']);
        }

        return $outcome['user'];
    }

    /** Kode acak 6 digit (cryptographically secure). */
    protected function generateCode(): string
    {
        return str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
    }

    /**
     * Kirim email OTP dengan satu kali percobaan ulang.
     * Gangguan SMTP sesaat (rate limit / koneksi lambat) tidak langsung gagal.
     */
    protected function sendOtpMail(string $email, string $code, int $expiryMinutes, string $name): void
    {
        $maxTries = 2;

        for ($try = 1; $try <= $maxTries; $try++) {
            try {
                Mail::to($email)->send(new RegistrationOtpMail($code, $expiryMinutes, $name));

                return;
            } catch (Throwable $e) {
                if ($try === $maxTries) {
                    throw $e;
                }

                Log::warning('Kirim email OTP gagal, mencoba ulang sekali lagi', [
                    'email' => $email,
                    'error' => $e->getMessage(),
                ]);

                usleep(300_000); // 300 ms
            }
        }
    }

    protected function normalizeEmail(string $email): string
    {
        return strtolower(trim($email));
    }
}
