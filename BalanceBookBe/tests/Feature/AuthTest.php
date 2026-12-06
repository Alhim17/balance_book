<?php

namespace Tests\Feature;

use App\Mail\RegistrationOtpMail;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class AuthTest extends TestCase
{
    use RefreshDatabase;

    public function test_register_sends_otp_and_does_not_create_user_yet(): void
    {
        Mail::fake();

        $response = $this->postJson('/api/register', [
            'name' => '  Budi  ',
            'email' => '  Budi@Example.COM ',
            'password' => 'Secret123',
            'password_confirmation' => 'Secret123',
        ]);

        $response->assertOk()
            ->assertJsonStructure(['message', 'email', 'expires_in', 'resend_in']);

        // Email dinormalisasi (lowercase + trim).
        $this->assertSame('budi@example.com', $response->json('email'));

        // Akun BELUM dibuat sebelum OTP diverifikasi.
        $this->assertDatabaseMissing('users', ['email' => 'budi@example.com']);
        $this->assertDatabaseHas('registration_otps', ['email' => 'budi@example.com']);

        Mail::assertSent(RegistrationOtpMail::class);
    }

    public function test_login_with_valid_credentials_succeeds(): void
    {
        $user = User::factory()->create([
            'email' => 'user@example.com',
            'password' => 'secret123',
        ]);

        $this->postJson('/api/login', [
            'email' => 'user@example.com',
            'password' => 'secret123',
        ])->assertOk()->assertJsonStructure(['token', 'user']);
    }

    public function test_login_with_wrong_credentials_returns_401(): void
    {
        User::factory()->create([
            'email' => 'user@example.com',
            'password' => 'secret123',
        ]);

        $this->postJson('/api/login', [
            'email' => 'user@example.com',
            'password' => 'wrong-password',
        ])->assertStatus(401);
    }

    public function test_login_with_unknown_email_returns_401(): void
    {
        $this->postJson('/api/login', [
            'email' => 'nobody@example.com',
            'password' => 'secret123',
        ])->assertStatus(401);
    }

    public function test_me_requires_token(): void
    {
        $this->getJson('/api/me')->assertStatus(401);
    }

    public function test_me_returns_authenticated_user(): void
    {
        $auth = $this->actingAsApiUser();

        $this->getJson('/api/me', $auth['headers'])
            ->assertOk()
            ->assertJsonPath('user.id', $auth['user']->id)
            ->assertJsonPath('user.email', $auth['user']->email);
    }

    public function test_logout_invalidates_token(): void
    {
        $auth = $this->actingAsApiUser();

        $this->postJson('/api/logout', [], $auth['headers'])->assertOk();

        $this->assertNull($auth['user']->fresh()->api_token);

        // Token lama tidak berlaku lagi.
        $this->getJson('/api/me', $auth['headers'])->assertStatus(401);
    }

    public function test_register_rejects_duplicate_email(): void
    {
        User::factory()->create(['email' => 'dupe@example.com']);

        $this->postJson('/api/register', [
            'name' => 'X',
            'email' => 'dupe@example.com',
            'password' => 'Secret123',
            'password_confirmation' => 'Secret123',
        ])->assertStatus(422);
    }

    public function test_register_rejects_password_without_uppercase_letter(): void
    {
        Mail::fake();

        $this->postJson('/api/register', [
            'name' => 'Budi',
            'email' => 'budi-lower@example.com',
            'password' => 'secret123',
            'password_confirmation' => 'secret123',
        ])->assertStatus(422)
            ->assertJsonValidationErrors('password');

        $this->assertDatabaseMissing('registration_otps', ['email' => 'budi-lower@example.com']);
        Mail::assertNothingSent();
    }

    public function test_register_rejects_password_without_digit(): void
    {
        Mail::fake();

        $this->postJson('/api/register', [
            'name' => 'Budi',
            'email' => 'budi-nodigit@example.com',
            'password' => 'SecretPass',
            'password_confirmation' => 'SecretPass',
        ])->assertStatus(422)
            ->assertJsonValidationErrors('password');

        $this->assertDatabaseMissing('registration_otps', ['email' => 'budi-nodigit@example.com']);
        Mail::assertNothingSent();
    }

    public function test_register_rejects_password_without_uppercase_and_digit(): void
    {
        Mail::fake();

        $this->postJson('/api/register', [
            'name' => 'Budi',
            'email' => 'budi-weak@example.com',
            'password' => 'secretpass',
            'password_confirmation' => 'secretpass',
        ])->assertStatus(422)
            ->assertJsonValidationErrors('password');

        $this->assertDatabaseMissing('registration_otps', ['email' => 'budi-weak@example.com']);
    }

    public function test_register_rejects_short_password(): void
    {
        Mail::fake();

        $this->postJson('/api/register', [
            'name' => 'Budi',
            'email' => 'budi-short@example.com',
            'password' => 'Ab123',
            'password_confirmation' => 'Ab123',
        ])->assertStatus(422)
            ->assertJsonValidationErrors('password');
    }

    public function test_register_rejects_case_insensitive_duplicate_email(): void
    {
        Mail::fake();
        User::factory()->create(['email' => 'dupe@example.com']);

        $this->postJson('/api/register', [
            'name' => 'Dupe',
            'email' => '  DUPE@Example.COM ',
            'password' => 'Secret123',
            'password_confirmation' => 'Secret123',
        ])->assertStatus(422)
            ->assertJsonValidationErrors('email');

        Mail::assertNothingSent();
    }

    public function test_google_login_requires_configured_client_id(): void
    {
        config(['services.google.client_id' => null]);

        Http::fake([
            'oauth2.googleapis.com/*' => Http::response([
                'aud' => 'some-client',
                'email_verified' => 'true',
                'email' => 'user@gmail.com',
            ], 200),
        ]);

        $this->postJson('/api/google-login', [
            'id_token' => 'fake-token',
        ])->assertStatus(503);
    }

    public function test_google_login_rejects_mismatched_audience(): void
    {
        config(['services.google.client_id' => 'expected-client-id']);

        Http::fake([
            'oauth2.googleapis.com/*' => Http::response([
                'aud' => 'other-client-id',
                'email_verified' => 'true',
                'email' => 'user@gmail.com',
            ], 200),
        ]);

        $this->postJson('/api/google-login', [
            'id_token' => 'fake-token',
        ])->assertStatus(422);
    }

    public function test_google_login_normalizes_email_and_verifies_user(): void
    {
        config(['services.google.client_id' => 'expected-client-id']);

        Http::fake([
            'oauth2.googleapis.com/*' => Http::response([
                'aud' => 'expected-client-id',
                'email_verified' => 'true',
                'email' => '  Siti@Gmail.COM ',
                'name' => 'Siti Rahma',
            ], 200),
        ]);

        $this->postJson('/api/google-login', [
            'id_token' => 'valid-token',
        ])->assertOk()
            ->assertJsonPath('user.email', 'siti@gmail.com');

        $user = User::query()->where('email', 'siti@gmail.com')->firstOrFail();
        $this->assertNotNull($user->email_verified_at);
    }
}
