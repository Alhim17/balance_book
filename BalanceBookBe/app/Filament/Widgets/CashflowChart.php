<?php

namespace App\Filament\Widgets;

use App\Models\Transaction;
use Filament\Widgets\Widget;
use Illuminate\Support\Carbon;

/**
 * Grafik batang "Pendapatan vs Pengeluaran" berbasis CSS gradient
 * (teal → emerald untuk pendapatan, sky → royal blue untuk pengeluaran).
 */
class CashflowChart extends Widget
{
    protected string $view = 'filament.widgets.cashflow-bars';

    protected int|string|array $columnSpan = 'full';

    /** Render di server agar grafik langsung tampil lengkap. */
    protected static bool $isLazy = false;

    protected static ?int $sort = 2;

    /** @return array<string, string> */
    protected function getListeners(): array
    {
        return [
            'transaction-saved' => '$refresh',
        ];
    }

    protected function getViewData(): array
    {
        $firstMonth = Carbon::now()->startOfMonth()->subMonths(5);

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

        $months = collect(range(0, 5))
            ->map(function (int $offset) use ($firstMonth, $monthly): array {
                $month = $firstMonth->copy()->addMonths($offset);
                $key = $month->format('Y-m');

                return [
                    'label' => $month->translatedFormat('M'),
                    'fullLabel' => $month->translatedFormat('F Y'),
                    'income' => (float) ($monthly[$key]['income'] ?? 0),
                    'expense' => (float) ($monthly[$key]['expense'] ?? 0),
                ];
            })
            ->all();

        return [
            'heading' => 'Grafik Pendapatan Dan Pengeluaran',
            'description' => 'Perbandingan enam bulan terakhir.',
            'months' => $this->withHeights($months),
        ];
    }

    /**
     * @param  array<int, array{label: string, fullLabel: string, income: float, expense: float}>  $months
     */
    private function withHeights(array $months): array
    {
        $max = max(1.0, ...array_merge(array_column($months, 'income'), array_column($months, 'expense')));

        return array_map(fn (array $month): array => [
            ...$month,
            'incomeHeight' => round(($month['income'] / $max) * 100, 2),
            'expenseHeight' => round(($month['expense'] / $max) * 100, 2),
            'incomeText' => 'Rp '.number_format($month['income'], 0, ',', '.'),
            'expenseText' => 'Rp '.number_format($month['expense'], 0, ',', '.'),
        ], $months);
    }

    /** Dipakai unit test / kebutuhan lain. @return array<int, array<string, mixed>> */
    public function months(): array
    {
        return $this->getViewData()['months'];
    }
}
