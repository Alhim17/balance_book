<?php

namespace App\Filament\Widgets;

use App\Models\Transaction;
use App\Models\User;
use Filament\Widgets\Widget;
use Illuminate\Support\Carbon;

class AdminOverview extends Widget
{
    protected string $view = 'filament.widgets.admin-overview';

    protected int|string|array $columnSpan = 'full';

    /** Render di server agar kartu langsung tampil lengkap (tanpa placeholder). */
    protected static bool $isLazy = false;

    protected static ?int $sort = 1;

    public string $search = '';

    public function updatedSearch(): void
    {
        $this->dispatch('dashboard-search', search: $this->search);
    }

    protected function getViewData(): array
    {
        $today = Carbon::today();
        $monthStart = Carbon::now()->startOfMonth();
        $monthEnd = Carbon::now()->endOfMonth();
        $prevStart = $monthStart->copy()->subMonth()->startOfMonth();
        $prevEnd = $monthStart->copy()->subMonth()->endOfMonth();

        $incomeMonth = $this->sumByType('income', $monthStart, $monthEnd);
        $expenseMonth = $this->sumByType('expense', $monthStart, $monthEnd);
        $incomePrev = $this->sumByType('income', $prevStart, $prevEnd);
        $expensePrev = $this->sumByType('expense', $prevStart, $prevEnd);

        return [
            'userName' => auth()->user()?->name ?? 'Admin',
            'userInitial' => mb_strtoupper(mb_substr(auth()->user()?->name ?? 'A', 0, 1)),
            'today' => Carbon::now()->translatedFormat('l, d F Y'),
            'monthLabel' => Carbon::now()->translatedFormat('M'),
            'totalUsers' => User::query()->count(),
            'newUsersToday' => User::query()->whereDate('created_at', $today)->count(),
            'totalTransactions' => Transaction::query()->count(),
            'transactionsToday' => Transaction::query()->whereDate('transaction_date', $today)->count(),
            'incomeMonth' => $incomeMonth,
            'expenseMonth' => $expenseMonth,
            'netMonth' => $incomeMonth - $expenseMonth,
            'incomeDelta' => $this->delta($incomeMonth, $incomePrev),
            'expenseDelta' => $this->delta($expenseMonth, $expensePrev),
        ];
    }

    private function sumByType(string $type, Carbon $start, Carbon $end): float
    {
        return (float) Transaction::query()
            ->where('type', $type)
            ->whereDate('transaction_date', '>=', $start->toDateString())
            ->whereDate('transaction_date', '<=', $end->toDateString())
            ->sum('amount');
    }

    private function delta(float $current, float $previous): ?float
    {
        if ($previous <= 0.0) {
            return null;
        }

        return (($current - $previous) / $previous) * 100;
    }
}
