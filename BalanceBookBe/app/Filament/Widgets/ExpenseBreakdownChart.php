<?php

namespace App\Filament\Widgets;

use App\Models\Transaction;
use Filament\Widgets\Widget;
use Illuminate\Support\Carbon;

/**
 * Donut "Alokasi Pengeluaran" berbasis SVG (bukan Chart.js) supaya total
 * pengeluaran bisa tampil di tengah lubang cincin.
 * Dipakai di dashboard & halaman Kelola Keuangan.
 */
class ExpenseBreakdownChart extends Widget
{
    protected string $view = 'filament.widgets.expense-donut-card';

    protected static ?int $sort = 3;

    /** Render di server agar donut langsung tampil lengkap. */
    protected static bool $isLazy = false;

    private const CATEGORY_COLORS = [
        'shopping' => '#8b5cf6',
        'belanja' => '#8b5cf6',
        'bills & utilities' => '#ef4444',
        'tagihan' => '#ef4444',
        'food & dining' => '#f59e0b',
        'makanan' => '#f59e0b',
        'transportation' => '#0ea5e9',
        'transportasi' => '#0ea5e9',
        'salary' => '#10b981',
        'gaji' => '#10b981',
        'freelance' => '#0d9488',
        'investment' => '#6366f1',
        'investasi' => '#6366f1',
        'entertainment' => '#ec4899',
        'hiburan' => '#ec4899',
        'health' => '#14b8a6',
        'kesehatan' => '#14b8a6',
        'education' => '#2563eb',
        'pendidikan' => '#2563eb',
        'bonus' => '#f59e0b',
        'hadiah' => '#f97316',
    ];

    private const FALLBACK_COLORS = ['#8b5cf6', '#ef4444', '#f59e0b', '#0ea5e9', '#10b981', '#6366f1', '#14b8a6'];

    /** @return array<string, string> */
    protected function getListeners(): array
    {
        return [
            'transaction-saved' => '$refresh',
        ];
    }

    protected function getViewData(): array
    {
        $expenses = Transaction::query()
            ->where('type', 'expense')
            ->whereDate('transaction_date', '>=', Carbon::now()->startOfMonth()->toDateString())
            ->whereDate('transaction_date', '<=', Carbon::now()->endOfMonth()->toDateString())
            ->selectRaw('category, SUM(amount) as total')
            ->groupBy('category')
            ->orderByDesc('total')
            ->get();

        $segments = $this->segments($expenses->map(fn ($expense): array => [
            'label' => filled($expense->category) ? (string) $expense->category : 'Tanpa Kategori',
            'value' => (float) $expense->total,
        ])->all());

        return [
            'heading' => 'Alokasi Pengeluaran',
            'description' => 'Persentase pengeluaran bulan ini per kategori.',
            'segments' => $segments,
            'total' => array_sum(array_column($segments, 'value')),
        ];
    }

    /**
     * Mengubah nilai mentah menjadi potongan cincin SVG.
     *
     * @param  array<int, array{label: string, value: float}>  $items
     * @return array<int, array{label: string, value: float, percent: float, color: string, dash: string, offset: float, circumference: float}>
     */
    public function segments(array $items): array
    {
        $items = array_values(array_filter($items, fn (array $item): bool => $item['value'] > 0));
        $total = array_sum(array_column($items, 'value'));

        if ($total <= 0.0) {
            return [];
        }

        $radius = 52.0;
        $circumference = 2 * M_PI * $radius;
        $gap = 1.6;
        $cursor = 0.0;

        return collect($items)->values()->map(function (array $item, int $index) use ($total, $circumference, $gap, &$cursor): array {
            $length = ($item['value'] / $total) * $circumference;
            $dash = max($length - $gap, 0.5);
            $offset = -$cursor;

            $cursor += $length;

            return [
                'label' => $item['label'],
                'value' => $item['value'],
                'percent' => ($item['value'] / $total) * 100,
                'color' => self::CATEGORY_COLORS[strtolower($item['label'])]
                    ?? self::FALLBACK_COLORS[$index % count(self::FALLBACK_COLORS)],
                'dash' => number_format($dash, 2, '.', ''),
                'offset' => round($offset, 2),
                'circumference' => round($circumference, 2),
            ];
        })->all();
    }
}
