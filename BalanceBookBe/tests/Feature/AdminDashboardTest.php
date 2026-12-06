<?php

namespace Tests\Feature;

use App\Filament\Widgets\AdminOverview;
use App\Filament\Widgets\CashflowChart;
use App\Filament\Widgets\ExpenseBreakdownChart;
use App\Filament\Widgets\ProfitLossReport;
use App\Filament\Widgets\RecentTransactions;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class AdminDashboardTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->admin()->create(['name' => 'Ibrahim']);
        $this->actingAs($this->user);

        Transaction::factory()->income()->create([
            'user_id' => $this->user->id,
            'note' => 'Gaji Bulanan',
            'category' => 'Gaji',
            'amount' => 10_250_000,
            'transaction_date' => now()->toDateString(),
        ]);

        Transaction::factory()->expense()->create([
            'user_id' => $this->user->id,
            'note' => 'Makan Siang',
            'category' => 'Makanan',
            'amount' => 990_000,
            'transaction_date' => now()->toDateString(),
        ]);
    }

    public function test_dashboard_page_loads(): void
    {
        $this->get('/admin')->assertOk();
    }

    public function test_non_admin_user_cannot_access_admin_panel(): void
    {
        $regularUser = User::factory()->create(['name' => 'Regular User']);

        $this->actingAs($regularUser)
            ->get('/admin')
            ->assertStatus(403);
    }

    public function test_header_has_brand_profile_and_logout_button(): void
    {
        Livewire::test(AdminOverview::class)
            ->assertOk()
            ->assertSee('BalanceBook Admin')
            ->assertSee('Selamat datang')
            ->assertSee('Ibrahim')
            ->assertSee('Keluar')
            ->assertDontSee('Cari transaksi');
    }

    public function test_kpi_cards_show_monthly_totals_and_net_cashflow(): void
    {
        Livewire::test(AdminOverview::class)
            ->assertOk()
            ->assertSee('Total Pengguna')
            ->assertSee('Arus Kas Bersih')
            ->assertSee('Pendapatan ('.now()->translatedFormat('M').')')
            ->assertSee('Rp 10.250.000')
            ->assertSee('Rp 990.000')
            ->assertSee('Rp 9.260.000');
    }

    public function test_chart_widgets_render_with_new_headings(): void
    {
        Livewire::test(CashflowChart::class)
            ->assertOk()
            ->assertSee('Grafik Pendapatan Dan Pengeluaran')
            ->assertSee('bb-bar--income', escape: false);

        Livewire::test(ExpenseBreakdownChart::class)
            ->assertOk()
            ->assertSee('Alokasi Pengeluaran')
            ->assertSee('Rp 990.000');
    }

    public function test_profit_loss_report_and_recent_transactions_table_render(): void
    {
        Livewire::test(ProfitLossReport::class)
            ->assertOk()
            ->assertSee('Laporan Laba Rugi')
            ->assertSee('Laba Bersih');

        Livewire::test(RecentTransactions::class)
            ->assertOk()
            ->assertSee('Data Transaksi Terbaru')
            ->assertSee('Gaji Bulanan')
            ->assertSee('Makan Siang')
            ->assertSee('Selesai');
    }

    public function test_recent_transactions_follows_the_header_search(): void
    {
        Livewire::test(RecentTransactions::class)
            ->dispatch('dashboard-search', search: 'Makan')
            ->assertSee('Makan Siang')
            ->assertDontSee('Gaji Bulanan');
    }

    public function test_recent_transactions_can_delete_a_row(): void
    {
        $transaction = Transaction::query()->where('note', 'Makan Siang')->firstOrFail();

        Livewire::test(RecentTransactions::class)
            ->call('delete', $transaction->id)
            ->assertOk();

        $this->assertDatabaseMissing('transactions', ['id' => $transaction->id]);
    }
}
