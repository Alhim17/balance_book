<?php

namespace Tests\Feature;

use App\Filament\Pages\KelolaKeuangan;
use App\Models\Transaction;
use App\Models\User;
use App\Models\Wallet;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class KelolaKeuanganTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Wallet $wallet;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->admin()->create(['name' => 'Admin BalanceBook']);
        $this->wallet = Wallet::query()->create([
            'name' => 'Bank Utama',
            'type' => 'bank',
            'color' => '#16a34a',
            'is_active' => true,
        ]);

        $this->actingAs($this->user);
    }

    public function test_page_is_reachable_over_http(): void
    {
        $this->get('/admin/kelola-keuangan')->assertOk();
    }

    public function test_page_renders_for_authenticated_admin(): void
    {
        Livewire::test(KelolaKeuangan::class)
            ->assertOk()
            ->assertSee('Catat Transaksi Baru')
            ->assertSee('Riwayat Transaksi')
            ->assertSee('Alokasi Pengeluaran');
    }

    public function test_it_creates_a_transaction_from_the_form(): void
    {
        Livewire::test(KelolaKeuangan::class)
            ->set('type', 'expense')
            ->set('amount', '45000')
            ->set('note', 'Makan Siang')
            ->set('category', 'Makanan')
            ->set('wallet_id', $this->wallet->id)
            ->set('transaction_date', now()->toDateString())
            ->call('save')
            ->assertHasNoErrors()
            ->assertSet('status', 'Transaksi berhasil disimpan.');

        $this->assertDatabaseHas('transactions', [
            'user_id' => $this->user->id,
            'wallet_id' => $this->wallet->id,
            'type' => 'expense',
            'category' => 'Makanan',
            'note' => 'Makan Siang',
            'amount' => 45000,
        ]);
    }

    public function test_it_validates_required_fields(): void
    {
        Livewire::test(KelolaKeuangan::class)
            ->set('amount', '')
            ->set('note', '')
            ->set('category', null)
            ->call('save')
            ->assertHasErrors(['amount', 'note', 'category']);

        $this->assertDatabaseCount('transactions', 0);
    }

    public function test_it_edits_an_existing_transaction(): void
    {
        $transaction = Transaction::factory()->expense()->create([
            'user_id' => $this->user->id,
            'wallet_id' => $this->wallet->id,
        ]);

        Livewire::test(KelolaKeuangan::class)
            ->call('edit', $transaction->id)
            ->assertSet('editingId', $transaction->id)
            ->set('amount', '99000')
            ->set('note', 'Belanja Mingguan')
            ->call('save')
            ->assertHasNoErrors()
            ->assertSet('editingId', null);

        $this->assertDatabaseHas('transactions', [
            'id' => $transaction->id,
            'note' => 'Belanja Mingguan',
            'amount' => 99000,
        ]);
    }

    public function test_it_filters_the_history_list(): void
    {
        Transaction::factory()->expense()->create([
            'user_id' => $this->user->id,
            'category' => 'Makanan',
            'note' => 'Kopi Kenangan',
        ]);
        Transaction::factory()->income()->create([
            'user_id' => $this->user->id,
            'category' => 'Gaji',
            'note' => 'Slip Gaji November',
        ]);

        Livewire::test(KelolaKeuangan::class)
            ->set('filterType', 'income')
            ->assertSee('Slip Gaji November')
            ->assertDontSee('Kopi Kenangan')
            ->set('search', 'Kopi')
            ->set('filterType', 'all')
            ->assertSee('Kopi Kenangan')
            ->assertDontSee('Slip Gaji November');
    }

    public function test_it_deletes_a_single_transaction_and_all_transactions(): void
    {
        $first = Transaction::factory()->expense()->create(['user_id' => $this->user->id]);
        $second = Transaction::factory()->income()->create(['user_id' => $this->user->id]);

        Livewire::test(KelolaKeuangan::class)
            ->call('delete', $first->id)
            ->assertHasNoErrors();

        $this->assertDatabaseMissing('transactions', ['id' => $first->id]);

        Livewire::test(KelolaKeuangan::class)
            ->call('deleteAll')
            ->assertHasNoErrors();

        $this->assertDatabaseCount('transactions', 0);
        $this->assertDatabaseMissing('transactions', ['id' => $second->id]);
    }
}
