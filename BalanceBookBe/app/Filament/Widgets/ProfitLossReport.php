<?php

namespace App\Filament\Widgets;

use App\Models\Transaction;
use Filament\Widgets\Widget;
use Illuminate\Support\Carbon;

/** Ringkasan laba rugi tiga bulan terakhir. */
class ProfitLossReport extends Widget
{
    protected string $view = 'filament.widgets.profit-loss';

    protected static ?int $sort = 4;

    /** Render di server agar tabel langsung tampil lengkap. */
    protected static bool $isLazy = false;

    /** @return array<string, string> */
    protected function getListeners(): array
    {
        return [
            'transaction-saved' => '$refresh',
        ];
    }

    protected function getViewData(): array
    {
        $firstMonth = Carbon::now()->startOfMonth()->subMonths(2);

        $totals = Transaction::query()
            ->whereDate('transaction_date', '>=', $firstMonth->toDateString())
            ->whereDate('transaction_date', '<=', Carbon::now()->endOfMonth()->toDateString())
            ->selectRaw('transaction_date, type, SUM(amount) as total')
            ->groupBy('transaction_date', 'type')
            ->get();

        $monthly = [];

        foreach ($totals as $row) {
            $key = Carbon::parse($row->transaction_date)->format('Y-m');
            $monthly[$key][$row->type] = ($monthly[$key][$row->type] ?? 0) + (float) $row->total;
        }

        $rows = collect(range(0, 2))->map(function (int $offset) use ($firstMonth, $monthly): array {
            $month = $firstMonth->copy()->addMonths($offset);
            $key = $month->format('Y-m');
            $income = (float) ($monthly[$key]['income'] ?? 0);
            $expense = (float) ($monthly[$key]['expense'] ?? 0);

            return [
                'label' => $month->translatedFormat('F Y'),
                'income' => $income,
                'expense' => $expense,
                'net' => $income - $expense,
            ];
        })->all();

        return [
            'heading' => 'Laporan Laba Rugi',
            'description' => 'Tiga bulan terakhir.',
            'rows' => $rows,
            'totalIncome' => array_sum(array_column($rows, 'income')),
            'totalExpense' => array_sum(array_column($rows, 'expense')),
            'totalNet' => array_sum(array_column($rows, 'net')),
        ];
    }
}
