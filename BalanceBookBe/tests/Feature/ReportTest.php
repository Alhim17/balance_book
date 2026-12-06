<?php

namespace Tests\Feature;

use App\Models\Transaction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class ReportTest extends TestCase
{
    use RefreshDatabase;

    public function test_overview_returns_expected_structure(): void
    {
        $auth = $this->actingAsApiUser();

        $this->getJson('/api/reports/overview?period=monthly', $auth['headers'])
            ->assertOk()
            ->assertJsonStructure(['report' => [
                'period', 'start_date', 'end_date', 'period_expenses', 'monthly_expenses',
                'expense_change_percent', 'expense_change_is_new', 'income', 'expenses',
                'savings', 'net_cash_flow', 'top_categories', 'timeline',
            ]]);
    }

    public function test_monthly_timeline_has_six_buckets(): void
    {
        $auth = $this->actingAsApiUser();

        $response = $this->getJson('/api/reports/overview?period=monthly', $auth['headers'])->assertOk();

        $this->assertCount(6, $response->json('report.timeline'));
    }

    public function test_quarterly_timeline_has_four_buckets(): void
    {
        $auth = $this->actingAsApiUser();

        $response = $this->getJson('/api/reports/overview?period=quarterly', $auth['headers'])->assertOk();

        $timeline = $response->json('report.timeline');
        $this->assertCount(4, $timeline);
        $this->assertStringStartsWith('Q', $timeline[0]['month_key']);
    }

    public function test_yearly_timeline_has_twelve_buckets(): void
    {
        $auth = $this->actingAsApiUser();

        $response = $this->getJson('/api/reports/overview?period=yearly', $auth['headers'])->assertOk();

        $this->assertCount(12, $response->json('report.timeline'));
    }

    public function test_expenses_are_aggregated_into_correct_month_bucket(): void
    {
        $auth = $this->actingAsApiUser();
        Carbon::setTestNow(Carbon::parse('2026-04-15'));

        Transaction::factory()->expense()->create([
            'user_id' => $auth['user']->id,
            'amount' => 100000,
            'transaction_date' => '2026-04-10',
        ]);

        $response = $this->getJson('/api/reports/overview?period=monthly', $auth['headers'])->assertOk();
        $timeline = collect($response->json('report.timeline'));

        $april = $timeline->firstWhere('month_key', '2026-04');
        $this->assertNotNull($april);
        $this->assertSame(100000.0, (float) $april['amount']);
    }

    public function test_monthly_and_quarterly_timelines_include_previous_buckets(): void
    {
        $auth = $this->actingAsApiUser();
        Carbon::setTestNow(Carbon::parse('2026-04-15'));

        Transaction::factory()->expense()->create([
            'user_id' => $auth['user']->id,
            'amount' => 75000,
            'transaction_date' => '2026-03-10',
        ]);
        Transaction::factory()->expense()->create([
            'user_id' => $auth['user']->id,
            'amount' => 120000,
            'transaction_date' => '2025-11-20',
        ]);

        $monthly = $this->getJson('/api/reports/overview?period=monthly', $auth['headers'])->assertOk();
        $marchBucket = collect($monthly->json('report.timeline'))->firstWhere('month_key', '2026-03');
        $this->assertSame(75000.0, (float) ($marchBucket['amount'] ?? 0));

        $quarterly = $this->getJson('/api/reports/overview?period=quarterly', $auth['headers'])->assertOk();
        $q1Bucket = collect($quarterly->json('report.timeline'))->firstWhere('month_key', 'Q1 2026');
        $q4Bucket = collect($quarterly->json('report.timeline'))->firstWhere('month_key', 'Q4 2025');
        $this->assertSame(75000.0, (float) ($q1Bucket['amount'] ?? 0));
        $this->assertSame(120000.0, (float) ($q4Bucket['amount'] ?? 0));
    }

    public function test_baseline_zero_yields_null_and_is_new(): void
    {
        $auth = $this->actingAsApiUser();
        Carbon::setTestNow(Carbon::parse('2026-04-15'));

        // Expense hanya di bulan ini; bulan lalu nol -> baseline nol.
        Transaction::factory()->expense()->create([
            'user_id' => $auth['user']->id,
            'amount' => 50000,
            'transaction_date' => '2026-04-05',
        ]);

        $response = $this->getJson('/api/reports/overview?period=monthly', $auth['headers'])->assertOk();

        $this->assertNull($response->json('report.expense_change_percent'));
        $this->assertTrue($response->json('report.expense_change_is_new'));
    }

    public function test_invalid_period_returns_422(): void
    {
        $auth = $this->actingAsApiUser();

        $this->getJson('/api/reports/overview?period=daily', $auth['headers'])->assertStatus(422);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }
}
