<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SettingsController extends Controller
{
    public function show(Request $request): JsonResponse
    {
        $user = $request->user();

        return response()->json([
            'settings' => [
                'currency' => $user->currency,
                'dark_mode' => (bool) $user->dark_mode,
            ],
        ]);
    }

    public function update(Request $request): JsonResponse
    {
        $payload = $request->validate([
            // `nullable`: null (dan "" yang dikonversi ke null) diabaikan, tidak 500.
            'name' => ['sometimes', 'nullable', 'string', 'max:255'],
            'currency' => ['sometimes', 'nullable', 'string', 'in:IDR'],
            'dark_mode' => ['sometimes', 'nullable', 'boolean'],
        ]);

        $user = $request->user();

        // `name`: hanya perbarui bila hadir DAN tidak null (mencegah NULL pada kolom NOT NULL).
        if (array_key_exists('name', $payload) && $payload['name'] !== null) {
            $user->name = trim((string) $payload['name']);
        }

        // Kunci IDR: currency hanya boleh IDR (validasi di atas menolak selain itu).
        if (array_key_exists('currency', $payload) && $payload['currency'] !== null) {
            $user->currency = 'IDR';
        }

        if (array_key_exists('dark_mode', $payload) && $payload['dark_mode'] !== null) {
            $user->dark_mode = (bool) $payload['dark_mode'];
        }

        $user->save();

        return response()->json([
            'message' => 'Pengaturan diperbarui',
            'user' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'currency' => $user->currency,
                'dark_mode' => (bool) $user->dark_mode,
            ],
        ]);
    }
}
