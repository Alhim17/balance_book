<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Transaction;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class TransactionController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $payload = $request->validate([
            'search' => ['nullable', 'string', 'max:255'],
            'type' => ['nullable', 'in:income,expense'],
            'category' => ['nullable', 'string', 'max:120'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
            'limit' => ['nullable', 'integer', 'min:1', 'max:200'],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:200'],
        ]);

        $query = $request->user()
            ->transactions()
            ->latest('transaction_date')
            ->latest('id');

        if (! empty($payload['search'])) {
            $search = Transaction::escapeLike($payload['search']);
            $query->where(function ($builder) use ($search) {
                $builder->where('category', 'like', "%{$search}%")
                    ->orWhere('note', 'like', "%{$search}%");
            });
        }

        if (! empty($payload['type'])) {
            $query->where('type', $payload['type']);
        }

        if (! empty($payload['category'])) {
            $query->where('category', $payload['category']);
        }

        if (! empty($payload['from'])) {
            $query->whereDate('transaction_date', '>=', $payload['from']);
        }

        if (! empty($payload['to'])) {
            $query->whereDate('transaction_date', '<=', $payload['to']);
        }

        // Pagination (page/per_page) — backward compatible dengan `limit`.
        $perPage = $payload['per_page'] ?? $payload['limit'] ?? 100;
        $page = $payload['page'] ?? 1;

        $total = (clone $query)->count();
        $transactions = $query->forPage($page, $perPage)->get();

        return response()->json([
            'transactions' => $transactions,
            'meta' => [
                'total' => $total,
                'page' => $page,
                'per_page' => $perPage,
                'last_page' => (int) ceil($total / max($perPage, 1)),
            ],
        ]);
    }

    public function recent(Request $request): JsonResponse
    {
        $payload = $request->validate([
            'limit' => ['nullable', 'integer', 'min:1', 'max:20'],
        ]);

        $limit = $payload['limit'] ?? 5;

        $transactions = $request->user()
            ->transactions()
            ->latest('transaction_date')
            ->latest('id')
            ->limit($limit)
            ->get();

        return response()->json([
            'transactions' => $transactions,
        ]);
    }

    public function categories(Request $request): JsonResponse
    {
        $categories = $request->user()
            ->transactions()
            ->select('category')
            ->distinct()
            ->orderBy('category')
            ->pluck('category')
            ->values();

        return response()->json([
            'categories' => $categories,
        ]);
    }

    public function show(Request $request, int $id): JsonResponse
    {
        $transaction = $request->user()->transactions()->findOrFail($id);

        return response()->json([
            'transaction' => $transaction,
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $payload = $this->validatedPayload($request);

        $transaction = $request->user()->transactions()->create($payload);

        return response()->json([
            'message' => 'Transaksi berhasil disimpan',
            'transaction' => $transaction,
        ], 201);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $transaction = $request->user()->transactions()->findOrFail($id);

        $payload = $this->validatedPayload($request);

        $transaction->update($payload);

        return response()->json([
            'message' => 'Transaksi berhasil diperbarui',
            'transaction' => $transaction->fresh(),
        ]);
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        $transaction = $request->user()->transactions()->findOrFail($id);

        $transaction->delete();

        return response()->json([
            'message' => 'Transaksi berhasil dihapus',
        ]);
    }

    /**
     * Validasi bersama untuk store & update (kontrak identik).
     *
     * - `category`: di-trim, spasi kosong ditolak.
     * - `amount`: 2 desimal, minimal 0.01 (mencegah pembulatan diam-diam ke 0.00).
     * - `transaction_date`: format tegas Y-m-d, tidak boleh tanggal masa depan.
     * - `note`: string kosong dinormalisasi jadi null.
     */
    private function validatedPayload(Request $request): array
    {
        $payload = $request->validate([
            'type' => ['required', 'in:income,expense'],
            'category' => ['required', 'string', 'max:120'],
            'note' => ['nullable', 'string', 'max:1000'],
            'amount' => ['required', 'numeric', 'decimal:0,2', 'min:0.01'],
            'transaction_date' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
        ]);

        $payload['category'] = trim($payload['category']);

        if ($payload['category'] === '') {
            throw ValidationException::withMessages([
                'category' => ['Kategori tidak boleh kosong.'],
            ]);
        }

        $payload['note'] = $this->normalizeNote($payload['note'] ?? null);

        return $payload;
    }

    private function normalizeNote(?string $note): ?string
    {
        if ($note === null) {
            return null;
        }

        $note = trim($note);

        return $note === '' ? null : $note;
    }
}
