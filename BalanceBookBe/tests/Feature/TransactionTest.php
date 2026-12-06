<?php

namespace Tests\Feature;

use App\Models\Transaction;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TransactionTest extends TestCase
{
    use RefreshDatabase;

    public function test_index_returns_only_own_transactions(): void
    {
        $auth = $this->actingAsApiUser();
        Transaction::factory()->count(3)->create(['user_id' => $auth['user']->id]);
        Transaction::factory()->count(2)->create(); // user lain

        $this->getJson('/api/transactions', $auth['headers'])
            ->assertOk()
            ->assertJsonCount(3, 'transactions')
            ->assertJsonStructure(['transactions', 'meta' => ['total', 'page', 'per_page', 'last_page']]);
    }

    public function test_index_rejects_reversed_date_range(): void
    {
        $auth = $this->actingAsApiUser();

        $this->getJson('/api/transactions?from=2026-05-01&to=2026-01-01', $auth['headers'])
            ->assertStatus(422)
            ->assertJsonValidationErrors('to');
    }

    public function test_search_percent_does_not_leak_all_rows(): void
    {
        $auth = $this->actingAsApiUser();
        Transaction::factory()->create(['user_id' => $auth['user']->id, 'category' => 'Food']);
        Transaction::factory()->create(['user_id' => $auth['user']->id, 'category' => 'Transport']);

        // Tanpa escape, "%" akan cocok dengan SEMUA baris. Dengan escape harus 0.
        $this->getJson('/api/transactions?search=%25', $auth['headers'])
            ->assertOk()
            ->assertJsonCount(0, 'transactions');
    }

    public function test_store_creates_transaction(): void
    {
        $auth = $this->actingAsApiUser();

        $this->postJson('/api/transactions', [
            'type' => 'expense',
            'category' => '  Food  ',
            'note' => '  lunch  ',
            'amount' => 25000,
            'transaction_date' => now()->toDateString(),
        ], $auth['headers'])
            ->assertCreated()
            ->assertJsonPath('transaction.category', 'Food')
            ->assertJsonPath('transaction.note', 'lunch');

        $this->assertDatabaseHas('transactions', [
            'user_id' => $auth['user']->id,
            'category' => 'Food',
            'note' => 'lunch',
        ]);
    }

    public function test_store_rejects_blank_category(): void
    {
        $auth = $this->actingAsApiUser();

        $this->postJson('/api/transactions', [
            'type' => 'expense',
            'category' => '   ',
            'amount' => 10000,
            'transaction_date' => now()->toDateString(),
        ], $auth['headers'])->assertStatus(422);
    }

    public function test_store_rejects_tiny_amount(): void
    {
        $auth = $this->actingAsApiUser();

        $this->postJson('/api/transactions', [
            'type' => 'expense',
            'category' => 'Food',
            'amount' => 0.001,
            'transaction_date' => now()->toDateString(),
        ], $auth['headers'])->assertStatus(422);
    }

    public function test_store_rejects_future_date(): void
    {
        $auth = $this->actingAsApiUser();

        $this->postJson('/api/transactions', [
            'type' => 'expense',
            'category' => 'Food',
            'amount' => 10000,
            'transaction_date' => now()->addDay()->toDateString(),
        ], $auth['headers'])->assertStatus(422);
    }

    public function test_store_normalizes_empty_note_to_null(): void
    {
        $auth = $this->actingAsApiUser();

        $this->postJson('/api/transactions', [
            'type' => 'income',
            'category' => 'Salary',
            'note' => '   ',
            'amount' => 5_000_000,
            'transaction_date' => now()->toDateString(),
        ], $auth['headers'])->assertCreated()->assertJsonPath('transaction.note', null);
    }

    public function test_show_returns_own_transaction(): void
    {
        $auth = $this->actingAsApiUser();
        $tx = Transaction::factory()->create(['user_id' => $auth['user']->id]);

        $this->getJson("/api/transactions/{$tx->id}", $auth['headers'])
            ->assertOk()
            ->assertJsonPath('transaction.id', $tx->id);
    }

    public function test_show_other_users_transaction_returns_404(): void
    {
        $auth = $this->actingAsApiUser();
        $other = Transaction::factory()->create();

        $this->getJson("/api/transactions/{$other->id}", $auth['headers'])->assertStatus(404);
    }

    public function test_update_changes_own_transaction(): void
    {
        $auth = $this->actingAsApiUser();
        $tx = Transaction::factory()->create([
            'user_id' => $auth['user']->id,
            'type' => 'expense',
            'category' => 'Food',
            'amount' => 10000,
        ]);

        $this->patchJson("/api/transactions/{$tx->id}", [
            'type' => 'expense',
            'category' => 'Transport',
            'amount' => 20000,
            'transaction_date' => now()->toDateString(),
        ], $auth['headers'])
            ->assertOk()
            ->assertJsonPath('transaction.category', 'Transport');

        $this->assertDatabaseHas('transactions', ['id' => $tx->id, 'category' => 'Transport']);
    }

    public function test_categories_returns_sorted_distinct_own_categories(): void
    {
        $auth = $this->actingAsApiUser();
        Transaction::factory()->create(['user_id' => $auth['user']->id, 'category' => 'Transport']);
        Transaction::factory()->create(['user_id' => $auth['user']->id, 'category' => 'Food']);
        Transaction::factory()->create(['user_id' => $auth['user']->id, 'category' => 'Food']);
        Transaction::factory()->create(['category' => 'OtherUsersCategory']);

        $this->getJson('/api/transactions/categories', $auth['headers'])
            ->assertOk()
            ->assertExactJson([
                'categories' => ['Food', 'Transport'],
            ]);
    }

    public function test_update_other_users_transaction_returns_404(): void
    {
        $auth = $this->actingAsApiUser();
        $other = Transaction::factory()->create();

        $this->patchJson("/api/transactions/{$other->id}", [
            'type' => 'expense',
            'category' => 'Transport',
            'amount' => 20000,
            'transaction_date' => now()->toDateString(),
        ], $auth['headers'])->assertStatus(404);
    }

    public function test_destroy_removes_own_transaction(): void
    {
        $auth = $this->actingAsApiUser();
        $tx = Transaction::factory()->create(['user_id' => $auth['user']->id]);

        $this->deleteJson("/api/transactions/{$tx->id}", [], $auth['headers'])->assertOk();

        $this->assertDatabaseMissing('transactions', ['id' => $tx->id]);
    }

    public function test_destroy_other_users_transaction_returns_404(): void
    {
        $auth = $this->actingAsApiUser();
        $other = Transaction::factory()->create();

        $this->deleteJson("/api/transactions/{$other->id}", [], $auth['headers'])->assertStatus(404);
        $this->assertDatabaseHas('transactions', ['id' => $other->id]);
    }

    public function test_recent_route_is_not_shadowed_by_id_route(): void
    {
        $auth = $this->actingAsApiUser();
        Transaction::factory()->count(3)->create(['user_id' => $auth['user']->id]);

        $this->getJson('/api/transactions/recent?limit=2', $auth['headers'])
            ->assertOk()
            ->assertJsonCount(2, 'transactions');
    }

    public function test_pagination_works(): void
    {
        $auth = $this->actingAsApiUser();
        Transaction::factory()->count(5)->create(['user_id' => $auth['user']->id]);

        $this->getJson('/api/transactions?page=2&per_page=2', $auth['headers'])
            ->assertOk()
            ->assertJsonCount(2, 'transactions')
            ->assertJsonPath('meta.total', fn ($v) => (int) $v === 5)
            ->assertJsonPath('meta.page', fn ($v) => (int) $v === 2)
            ->assertJsonPath('meta.last_page', fn ($v) => (int) $v === 3);
    }
}
