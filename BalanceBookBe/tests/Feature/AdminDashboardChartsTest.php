<?php

namespace Tests\Feature;

use App\Filament\Widgets\CashflowChart;
use App\Filament\Widgets\ExpenseBreakdownChart;
use App\Models\Transaction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use ReflectionMethod;
use Tests\TestCase;

class AdminDashboardChartsTest extends TestCase
{
    use RefreshDatabase;

    public function test_charts_aggregate_real_transactions_for_the_correct_periods(): void
    {
        $today = now()->toDateString();

        Transaction::factory()->expense()->create([
            'category' => 'Food',
            'amount' => 100,
            'transaction_date' => $today,
        ]);
        Transaction::factory()->expense()->create([
            'category' => 'Food',
            'amount' => 25,
            'transaction_date' => $today,
        ]);
        Transaction::factory()->expense()->create([
            'category' => 'Transport',
            'amount' => 40,
            'transaction_date' => $today,
        ]);
        Transaction::factory()->income()->create([
            'category' => 'Salary',
            'amount' => 500,
            'transaction_date' => $today,
        ]);
        Transaction::factory()->expense()->create([
            'category' => 'Other',
            'amount' => 300,
            'transaction_date' => now()->subMonth()->toDateString(),
        ]);

        $expenseData = $this->invoke(new ExpenseBreakdownChart, 'getViewData');
        $cashflowMonths = (new CashflowChart)->months();

        // Donut: hanya pengeluaran bulan ini, dari besar ke kecil.
        $this->assertSame(['Food', 'Transport'], array_column($expenseData['segments'], 'label'));
        $this->assertSame([125.0, 40.0], array_column($expenseData['segments'], 'value'));
        $this->assertSame(165.0, $expenseData['total']);
        $this->assertSame(100.0, round(array_sum(array_column($expenseData['segments'], 'percent')), 2));

        // Bar chart: 6 bulan, dua seri, tinggi ternormalisasi ke nilai terbesar.
        $currentMonthIndex = count($cashflowMonths) - 1;
        $previousMonthIndex = $currentMonthIndex - 1;

        $this->assertCount(6, $cashflowMonths);
        $this->assertSame(now()->translatedFormat('M'), $cashflowMonths[$currentMonthIndex]['label']);
        $this->assertSame(500.0, $cashflowMonths[$currentMonthIndex]['income']);
        $this->assertSame(165.0, $cashflowMonths[$currentMonthIndex]['expense']);
        $this->assertSame(300.0, $cashflowMonths[$previousMonthIndex]['expense']);
        $this->assertSame(100.0, $cashflowMonths[$currentMonthIndex]['incomeHeight']);
    }

    private function invoke(object $widget, string $method): array
    {
        $reflection = new ReflectionMethod($widget, $method);
        $reflection->setAccessible(true);

        return $reflection->invoke($widget);
    }
}
