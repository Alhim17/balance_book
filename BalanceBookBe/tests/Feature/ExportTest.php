<?php

namespace Tests\Feature;

use App\Models\Transaction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ExportTest extends TestCase
{
    use RefreshDatabase;

    public function test_export_returns_csv_with_bom_and_header(): void
    {
        $auth = $this->actingAsApiUser();
        Transaction::factory()->create(['user_id' => $auth['user']->id, 'category' => 'Food']);

        $response = $this->get('/api/export/csv', $auth['headers']);

        $response->assertOk();
        $this->assertStringContainsString('text/csv', $response->headers->get('Content-Type'));

        $csv = $response->streamedContent();
        $this->assertStringStartsWith("\xEF\xBB\xBF", $csv);
        $this->assertStringContainsString('ID,Date,Type,Category,Note,Amount', $csv);
    }

    public function test_export_only_contains_own_transactions(): void
    {
        $auth = $this->actingAsApiUser();
        Transaction::factory()->create(['user_id' => $auth['user']->id, 'category' => 'MineCategory']);
        Transaction::factory()->create(['category' => 'OtherCategory']);

        $csv = $this->get('/api/export/csv', $auth['headers'])->streamedContent();

        $this->assertStringContainsString('MineCategory', $csv);
        $this->assertStringNotContainsString('OtherCategory', $csv);
    }

    public function test_export_filter_by_type_matches_index(): void
    {
        $auth = $this->actingAsApiUser();
        Transaction::factory()->income()->create(['user_id' => $auth['user']->id, 'category' => 'SalaryOnly']);
        Transaction::factory()->expense()->create(['user_id' => $auth['user']->id, 'category' => 'FoodOnly']);

        $csv = $this->get('/api/export/csv?type=income', $auth['headers'])->streamedContent();

        $this->assertStringContainsString('SalaryOnly', $csv);
        $this->assertStringNotContainsString('FoodOnly', $csv);
    }

    public function test_export_filename_is_dated(): void
    {
        $auth = $this->actingAsApiUser();

        $response = $this->get('/api/export/csv', $auth['headers']);

        $disposition = $response->headers->get('Content-Disposition');
        $this->assertStringContainsString('balancebook-transactions-'.now()->format('Y-m-d').'.csv', $disposition);
    }

    public function test_export_requires_auth(): void
    {
        $this->get('/api/export/csv', ['Accept' => 'application/json'])->assertStatus(401);
    }

    public function test_export_neutralizes_formula_injection(): void
    {
        $auth = $this->actingAsApiUser();
        Transaction::factory()->create([
            'user_id' => $auth['user']->id,
            'category' => '=CMD()',
            'note' => '+SUM(A1:A2)',
        ]);

        $csv = $this->get('/api/export/csv', $auth['headers'])->streamedContent();

        $this->assertStringContainsString("'=CMD()", $csv);
        $this->assertStringContainsString("'+SUM(A1:A2)", $csv);
    }
}
