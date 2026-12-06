<?php

namespace Tests\Feature;

use App\Models\Transaction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use RefreshDatabase;

    public function test_summary_structure_and_default_month(): void
    {
        $auth = $this->actingAsApiUser();

        $this->getJson('/api/dashboard/summary', $auth['headers'])
            ->assertOk()
            ->assertJsonStructure(['summary' => [
                'month', 'current_balance', 'month_income', 'month_expense',
                'month_savings', 'chart_total', 'top_categories',
            ]]);
    }

    public function test_current_balance_is_all_time_income_minus_expense(): void
    {
        $auth = $this->actingAsApiUser();

        Transaction::factory()->income()->create([
            'user_id' => $auth['user']->id,
            'amount' => 1_000_000,
            'transaction_date' => now()->subYear()->toDateString(),
        ]);
        Transaction::factory()->expense()->create([
            'user_id' => $auth['user']->id,
            'amount' => 250_000,
            'transaction_date' => now()->subYear()->toDateString(),
        ]);

        $this->getJson('/api/dashboard/summary', $auth['headers'])
            ->assertOk()
            ->assertJsonPath('summary.current_balance', fn ($v) => (float) $v === 750000.0);
    }

    public function test_month_filter_selects_specific_month(): void
    {
        $auth = $this->actingAsApiUser();

        Transaction::factory()->expense()->create([
            'user_id' => $auth['user']->id,
            'amount' => 300_000,
            'transaction_date' => '2025-03-15',
        ]);

        $this->getJson('/api/dashboard/summary?month=2025-03', $auth['headers'])
            ->assertOk()
            ->assertJsonPath('summary.month', '2025-03')
            ->assertJsonPath('summary.month_expense', fn ($v) => (float) $v === 300000.0);
    }

    public function test_chart_total_equals_month_expense(): void
    {
        $auth = $this->actingAsApiUser();

        Transaction::factory()->expense()->create([
            'user_id' => $auth['user']->id,
            'amount' => 120_000,
            'transaction_date' => now()->toDateString(),
        ]);

        $response = $this->getJson('/api/dashboard/summary', $auth['headers'])->assertOk();

        $this->assertSame(
            $response->json('summary.month_expense'),
            $response->json('summary.chart_total'),
        );
    }

    public function test_invalid_month_format_returns_422(): void
    {
        $auth = $this->actingAsApiUser();

        $this->getJson('/api/dashboard/summary?month=2025-3', $auth['headers'])->assertStatus(422);
    }
}
