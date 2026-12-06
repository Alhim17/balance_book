<?php

namespace App\Filament\Widgets;

use App\Models\Transaction;
use Filament\Support\RawJs;
use Filament\Widgets\ChartWidget;
use Illuminate\Support\Carbon;

class KeuanganCashflowBars extends ChartWidget
{
    protected ?string $heading = 'Arus Kas: Pemasukan vs Pengeluaran';

    protected ?string $description = 'Perbandingan enam bulan terakhir.';

    protected ?string $maxHeight = '300px';

    protected static ?int $sort = 2;

    /** Hanya dipakai di halaman Kelola Keuangan, bukan dashboard. */
    protected static bool $isDiscovered = false;

    protected const INCOME_COLOR = '#0f766e';

    protected const EXPENSE_COLOR = '#ef4444';

    protected function getType(): string
    {
        return 'bar';
    }

    /** @return array<string, string> */
    protected function getListeners(): array
    {
        return [
            'transaction-saved' => 'updateChartData',
        ];
    }

    protected function getData(): array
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
            $month = Carbon::parse($row->transaction_date)->format('Y-m');
            $monthly[$month][$row->type] = ($monthly[$month][$row->type] ?? 0) + (float) $row->total;
        }

        $months = collect(range(0, 5))->map(fn (int $offset) => $firstMonth->copy()->addMonths($offset));

        return [
            'labels' => $months->map(fn (Carbon $month): string => $month->translatedFormat('M Y'))->all(),
            'datasets' => [
                [
                    'label' => 'Pemasukan',
                    'data' => $months->map(fn (Carbon $month): float => $monthly[$month->format('Y-m')]['income'] ?? 0)->all(),
                    'backgroundColor' => self::INCOME_COLOR,
                    'hoverBackgroundColor' => '#115e59',
                    'borderRadius' => 8,
                    'borderSkipped' => false,
                    'maxBarThickness' => 34,
                ],
                [
                    'label' => 'Pengeluaran',
                    'data' => $months->map(fn (Carbon $month): float => $monthly[$month->format('Y-m')]['expense'] ?? 0)->all(),
                    'backgroundColor' => self::EXPENSE_COLOR,
                    'hoverBackgroundColor' => '#dc2626',
                    'borderRadius' => 8,
                    'borderSkipped' => false,
                    'maxBarThickness' => 34,
                ],
            ],
        ];
    }

    protected function getOptions(): array|RawJs|null
    {
        return [
            'maintainAspectRatio' => false,
            'scales' => [
                'x' => [
                    'grid' => ['display' => false],
                    'border' => ['display' => false],
                    'ticks' => ['color' => '#64748b', 'font' => ['size' => 11]],
                ],
                'y' => [
                    'beginAtZero' => true,
                    'grid' => ['color' => 'rgb(104 120 109 / 12%)'],
                    'border' => ['display' => false],
                    'ticks' => [
                        'color' => '#64748b',
                        'font' => ['size' => 11],
                        'callback' => RawJs::make("(value) => 'Rp ' + Number(value).toLocaleString('id-ID')"),
                    ],
                ],
            ],
            'plugins' => [
                'legend' => [
                    'position' => 'top',
                    'align' => 'end',
                    'labels' => [
                        'usePointStyle' => true,
                        'pointStyle' => 'circle',
                        'boxWidth' => 8,
                        'boxHeight' => 8,
                        'padding' => 16,
                        'color' => '#64748b',
                        'font' => ['size' => 12, 'weight' => '500'],
                    ],
                ],
                'tooltip' => [
                    'callbacks' => RawJs::make(<<<'JS'
                        {
                            label: (context) => ` ${context.dataset.label}: Rp ${Number(context.parsed.y).toLocaleString('id-ID')}`,
                        }
                    JS),
                ],
            ],
        ];
    }
}
