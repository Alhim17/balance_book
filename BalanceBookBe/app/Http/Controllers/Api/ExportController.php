<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Transaction;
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
                    $this->csvCell($transaction->category),
                    $this->csvCell($transaction->note ?? ''),
                    $transaction->amount,
                ]);
            }

            fclose($out);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    /** Cegah CSV formula injection saat dibuka di spreadsheet (Excel/Calc). */
    private function csvCell(string $value): string
    {
        if ($value !== '' && in_array($value[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
            return "'".$value;
        }

        return $value;
    }
}
