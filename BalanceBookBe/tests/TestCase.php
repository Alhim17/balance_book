<?php

namespace Tests;

use App\Models\User;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Str;

abstract class TestCase extends BaseTestCase
{
    /**
     * Autentikasi user via token kustom (bukan Sanctum/actingAs).
     *
     * Middleware `auth.api` mencocokkan header `Authorization: Bearer <token>`
     * dengan `users.api_token` yang disimpan sebagai sha256(token).
     *
     * @return array{user: User, headers: array<string, string>, token: string}
     */
    protected function actingAsApiUser(?User $user = null): array
    {
        $user ??= User::factory()->create();

        $plainToken = Str::random(64);
        $user->api_token = hash('sha256', $plainToken);
        $user->save();

        return [
            'user' => $user,
            'token' => $plainToken,
            'headers' => [
                'Authorization' => 'Bearer '.$plainToken,
                'Accept' => 'application/json',
            ],
        ];
    }
}
