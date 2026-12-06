<?php

namespace Tests\Feature;

use App\Mail\RegistrationOtpMail;
use App\Models\RegistrationOtp;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class RegistrationOtpTest extends TestCase
{
    use RefreshDatabase;

    private const PAYLOAD = [
        'name' => 'Budi',
        'email' => 'budi@example.com',
        'password' => 'Secret123',
        'password_confirmation' => 'Secret123',
    ];

    /** Minta OTP lalu kembalikan kode asli dari email yang "terkirim". */
    private function requestOtp(): string
    {
        $this->postJson('/api/register', self::PAYLOAD)->assertOk();

        $code = null;
        Mail::assertSent(RegistrationOtpMail::class, function (RegistrationOtpMail $mail) use (&$code) {
            $code = $mail->code;

            return true;
        });

        $this->assertNotNull($code);

        return $code;
    }

    public function test_otp_is_emailed_and_account_is_not_created_before_verification(): void
    {
        Mail::fake();

        $this->postJson('/api/register', self::PAYLOAD)
            ->assertOk()
            ->assertJsonPath('email', 'budi@example.com')
            ->assertJsonStructure(['message', 'expires_in', 'resend_in']);

        $this->assertDatabaseMissing('users', ['email' => 'budi@example.com']);
        Mail::assertSent(RegistrationOtpMail::class);
    }

    public function test_verifying_correct_code_creates_verified_user_and_returns_token(): void
    {
        Mail::fake();
        $code = $this->requestOtp();

        $response = $this->postJson('/api/register/verify', [
            'email' => 'budi@example.com',
            'code' => $code,
        ]);

        $response->assertCreated()
            ->assertJsonStructure(['message', 'token', 'user' => ['id', 'name', 'email', 'currency', 'dark_mode']]);

        $this->assertSame('budi@example.com', $response->json('user.email'));
        $this->assertNotEmpty($response->json('token'));

        $user = User::query()->where('email', 'budi@example.com')->firstOrFail();
        $this->assertNotNull($user->email_verified_at, 'email_verified_at harus terisi setelah OTP benar');
        $this->assertTrue(Hash::check('Secret123', $user->password), 'password user harus tersimpan benar');

        // Kode sekali pakai + data pending dibersihkan.
        $this->assertDatabaseMissing('registration_otps', ['email' => 'budi@example.com']);
    }

    public function test_wrong_code_is_rejected_and_counts_remaining_attempts(): void
    {
        Mail::fake();
        $code = $this->requestOtp();
        $wrong = $code === '000000' ? '111111' : '000000';

        $this->postJson('/api/register/verify', [
            'email' => 'budi@example.com',
            'code' => $wrong,
        ])->assertStatus(422)
            ->assertJsonPath('errors.code.0', 'Kode OTP salah. Sisa percobaan: 4.');

        $this->assertDatabaseMissing('users', ['email' => 'budi@example.com']);
        $this->assertSame(1, RegistrationOtp::query()->where('email', 'budi@example.com')->value('attempts'));
    }

    public function test_account_is_locked_after_max_attempts(): void
    {
        Mail::fake();
        $code = $this->requestOtp();
        $wrong = $code === '000000' ? '111111' : '000000';

        for ($i = 0; $i < 4; $i++) {
            $this->postJson('/api/register/verify', [
                'email' => 'budi@example.com',
                'code' => $wrong,
            ])->assertStatus(422);
        }

        $this->postJson('/api/register/verify', [
            'email' => 'budi@example.com',
            'code' => $wrong,
        ])->assertStatus(422)
            ->assertJsonPath('errors.code.0', 'Terlalu banyak kode salah. Silakan kirim ulang kode.');

        // Pendaftaran dibatalkan: kode asli pun tidak berlaku lagi.
        $this->postJson('/api/register/verify', [
            'email' => 'budi@example.com',
            'code' => $code,
        ])->assertStatus(422);

        $this->assertDatabaseMissing('users', ['email' => 'budi@example.com']);
    }

    public function test_expired_code_is_rejected(): void
    {
        Mail::fake();
        $code = $this->requestOtp();

        // Majukan waktu melewati masa berlaku (default 5 menit).
        $this->travel(config('otp.expiry_minutes') + 1)->minutes();

        $this->postJson('/api/register/verify', [
            'email' => 'budi@example.com',
            'code' => $code,
        ])->assertStatus(422)
            ->assertJsonPath('errors.code.0', 'Kode OTP sudah kedaluwarsa. Silakan kirim ulang kode.');

        $this->assertDatabaseMissing('users', ['email' => 'budi@example.com']);
    }

    public function test_resend_is_throttled(): void
    {
        Mail::fake();
        $this->requestOtp();

        // Langsung minta lagi -> ditolak karena masih dalam jeda.
        $response = $this->postJson('/api/register', self::PAYLOAD)->assertStatus(429);

        $message = $response->json('errors.email.0');
        $this->assertMatchesRegularExpression(
            '/^Kode baru bisa dikirim ulang dalam \\d+ detik\\.$/',
            $message,
        );

        // Sisa waktu tunggu harus masuk akal (1..resend_seconds).
        preg_match('/(\d+)/', $message, $matches);
        $this->assertGreaterThanOrEqual(1, (int) $matches[1]);
        $this->assertLessThanOrEqual(config('otp.resend_seconds'), (int) $matches[1]);
    }

    public function test_resend_after_cooldown_issues_a_new_code(): void
    {
        Mail::fake();
        $firstCode = $this->requestOtp();

        $this->travel(config('otp.resend_seconds') + 1)->seconds();

        $secondCode = $this->requestOtp();

        // Kode lama tidak berlaku, kode baru bisa dipakai.
        $this->postJson('/api/register/verify', [
            'email' => 'budi@example.com',
            'code' => $secondCode === $firstCode ? '000000' : $firstCode,
        ])->assertStatus(422);

        $this->postJson('/api/register/verify', [
            'email' => 'budi@example.com',
            'code' => $secondCode,
        ])->assertCreated();
    }

    public function test_verify_without_request_returns_422(): void
    {
        Mail::fake();

        $this->postJson('/api/register/verify', [
            'email' => 'nobody@example.com',
            'code' => '123456',
        ])->assertStatus(422)
            ->assertJsonPath('errors.code.0', 'Kode OTP tidak ditemukan. Silakan kirim ulang kode.');
    }

    public function test_verify_rejects_code_with_wrong_length(): void
    {
        Mail::fake();

        $this->postJson('/api/register/verify', [
            'email' => 'budi@example.com',
            'code' => '123',
        ])->assertStatus(422)
            ->assertJsonValidationErrors('code');
    }

    public function test_password_is_stored_hashed_in_pending_registration(): void
    {
        Mail::fake();
        $this->requestOtp();

        $pending = RegistrationOtp::query()->where('email', 'budi@example.com')->firstOrFail();

        $this->assertNotSame('Secret123', $pending->password);
        $this->assertNotSame($pending->code_hash, '123456');
        $this->assertTrue(Hash::check('Secret123', $pending->password));
    }
}
