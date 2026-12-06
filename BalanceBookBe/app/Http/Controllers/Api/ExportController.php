<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ExportController extends Controller
{
    public function csv(Request $request): StreamedResponse
    {
        // Paritas filter dengan TransactionController@index.
        $payload = $request->validate([
            'search' => ['nullable', 'string', 'max:255'],
            'type' => ['nullable', 'in:income,expense'],
            'category' => ['nullable', 'string', 'max:120'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
        ]);

        $query = $request->user()
            ->transactions()
            ->latest('transaction_date')
            ->latest('id');

        if (! empty($payload['search'])) {
            $search = $this->escapeLike($payload['search']);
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

        $columns = ['id', 'transaction_date', 'type', 'category', 'note', 'amount'];
        $filename = 'balancebook-transactions-'.now()->format('Y-m-d').'.csv';

        return response()->streamDownload(function () use ($query) {
            $out = fopen('php://output', 'w');

            // BOM UTF-8 agar Excel Windows membaca karakter non-ASCII dengan benar.
            fwrite($out, "\xEF\xBB\xBF");

            fputcsv($out, ['ID', 'Date', 'Type', 'Category', 'Note', 'Amount']);

            // cursor() menghindari memuat seluruh histori ke memori sekaligus.
            foreach ($query->cursor() as $transaction) {
                fputcsv($out, [
                    $transaction->id,
                    $transaction->transaction_date?->toDateString() ?? '',
                    $transaction->type,
                    $transaction->category,
                    $transaction->note ?? '',
                    $transaction->amount,
                ]);
            }

            fclose($out);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    /** Escape karakter wildcard LIKE agar input user tidak mengubah semantik filter. */
    private function escapeLike(string $value): string
    {
        return str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $value);
    }
}
