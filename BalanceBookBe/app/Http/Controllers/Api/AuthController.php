<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\RegistrationOtpService;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

class AuthController extends Controller
{
    public function __construct(
        private readonly RegistrationOtpService $registrationOtp,
    ) {}

    /**
     * Langkah 1 pendaftaran: kirim kode OTP ke email.
     * Akun BELUM dibuat di sini — baru dibuat setelah kode diverifikasi.
     */
    public function register(Request $request): JsonResponse
    {
        if ($request->has('email')) {
            $request->merge(['email' => strtolower(trim((string) $request->input('email')))]);
        }

        $payload = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'password' => [
                'required',
                'string',
                'min:8',
                function (string $attribute, mixed $value, Closure $fail): void {
                    $password = (string) $value;
                    $hasUppercase = preg_match('/[A-Z]/', $password) === 1;
                    $hasDigit = preg_match('/[0-9]/', $password) === 1;

                    if (! $hasUppercase && ! $hasDigit) {
                        $fail('Kata sandi harus mengandung minimal 1 huruf kapital (A-Z) dan 1 angka (0-9).');
                    } elseif (! $hasUppercase) {
                        $fail('Kata sandi harus mengandung minimal 1 huruf kapital (A-Z).');
                    } elseif (! $hasDigit) {
                        $fail('Kata sandi harus mengandung minimal 1 angka (0-9).');
                    }
                },
                'confirmed',
            ],
        ]);

        $result = $this->registrationOtp->request(
            $payload['name'],
            $payload['email'],
            $payload['password'],
        );

        return response()->json([
            'message' => 'Kode OTP sudah dikirim ke email Anda',
            'email' => strtolower(trim($payload['email'])),
            'expires_in' => $result['expires_in'],
            'resend_in' => $result['resend_in'],
        ], 200);
    }

    /**
     * Langkah 2 pendaftaran: verifikasi OTP.
     * Kode benar -> user dibuat, token diterbitkan (user langsung login).
     */
    public function verifyRegistrationOtp(Request $request): JsonResponse
    {
        $payload = $request->validate([
            'email' => ['required', 'email', 'max:255'],
            'code' => ['required', 'string', 'digits:6'],
        ]);

        $user = $this->registrationOtp->verify($payload['email'], $payload['code']);
        $token = $this->issueToken($user);

        return response()->json([
            'message' => 'Pendaftaran berhasil',
            'token' => $token,
            'user' => $this->userPayload($user),
        ], 201);
    }

    public function login(Request $request): JsonResponse
    {
        $payload = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        $user = User::query()->where('email', strtolower(trim($payload['email'])))->first();

        if (! $user || ! Hash::check($payload['password'], $user->password)) {
            return response()->json([
                'message' => 'Email atau kata sandi salah',
            ], 401);
        }

        $token = $this->issueToken($user);

        return response()->json([
            'message' => 'Login berhasil',
            'token' => $token,
            'user' => $this->userPayload($user),
        ]);
    }

    public function googleLogin(Request $request): JsonResponse
    {
        $payload = $request->validate([
            'id_token' => ['required', 'string'],
        ]);

        $tokenInfoResponse = Http::timeout(15)->get('https://oauth2.googleapis.com/tokeninfo', [
            'id_token' => $payload['id_token'],
        ]);

        if (! $tokenInfoResponse->ok()) {
            return response()->json([
                'message' => 'Token Google tidak valid',
            ], 422);
        }

        $tokenInfo = $tokenInfoResponse->json();
        $googleClientId = config('services.google.client_id');

        if (empty($googleClientId)) {
            return response()->json([
                'message' => 'Login Google belum dikonfigurasi di server',
            ], 503);
        }

        if (($tokenInfo['aud'] ?? null) !== $googleClientId) {
            return response()->json([
                'message' => 'Client Google tidak sesuai',
            ], 422);
        }

        if (($tokenInfo['email_verified'] ?? 'false') !== 'true') {
            return response()->json([
                'message' => 'Email Google belum terverifikasi',
            ], 422);
        }

        $email = strtolower(trim((string) ($tokenInfo['email'] ?? '')));
        if ($email === '') {
            return response()->json([
                'message' => 'Email dari Google tidak ditemukan',
            ], 422);
        }

        $name = trim((string) ($tokenInfo['name'] ?? ''));

        $user = User::query()->firstOrCreate(
            ['email' => $email],
            [
                'name' => $name !== '' ? $name : Str::before($email, '@'),
                'password' => Str::random(36).'A1b2',
            ]
        );

        $dirty = false;
        if ($user->email_verified_at === null) {
            $user->forceFill(['email_verified_at' => now()]);
            $dirty = true;
        }
        if ($name !== '' && $user->name !== $name) {
            $user->name = $name;
            $dirty = true;
        }
        if ($dirty) {
            $user->save();
        }

        $token = $this->issueToken($user);

        return response()->json([
            'message' => 'Login Google berhasil',
            'token' => $token,
            'user' => $this->userPayload($user),
        ]);
    }

    public function me(Request $request): JsonResponse
    {
        return response()->json([
            'user' => $this->userPayload($request->user()),
        ]);
    }

    public function logout(Request $request): JsonResponse
    {
        $user = $request->user();
        $user->api_token = null;
        $user->save();

        return response()->json([
            'message' => 'Logout berhasil',
        ]);
    }

    private function issueToken(User $user): string
    {
        $plainToken = Str::random(64);
        $user->api_token = hash('sha256', $plainToken);
        $user->save();

        return $plainToken;
    }

    private function userPayload(User $user): array
    {
        return [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'currency' => $user->currency,
            'dark_mode' => (bool) $user->dark_mode,
        ];
    }
}
