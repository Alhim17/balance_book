<?php

namespace App\Filament\Widgets;

use App\Models\Transaction;
use Filament\Notifications\Notification;
use Filament\Widgets\Widget;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\On;

/** Tabel "Data Transaksi Terbaru" di dashboard. */
class RecentTransactions extends Widget
{
    protected string $view = 'filament.widgets.recent-transactions';

    protected int|string|array $columnSpan = 'full';

    /** Render di server agar tabel langsung tampil lengkap. */
    protected static bool $isLazy = false;

    protected static ?int $sort = 5;

    public string $search = '';

    /** @return array<string, string> */
    protected function getListeners(): array
    {
        return [
            'transaction-saved' => '$refresh',
        ];
    }

    #[On('dashboard-search')]
    public function applySearch(?string $search = null): void
    {
        $this->search = (string) $search;
        unset($this->transactions);
    }

    public function updatedSearch(): void
    {
        unset($this->transactions);
    }

    /** @return Collection<int, Transaction> */
    #[Computed]
    public function transactions(): Collection
    {
        return Transaction::query()
            ->with(['user:id,name', 'wallet:id,name'])
            ->when($this->search !== '', function ($query): void {
                $term = '%'.Transaction::escapeLike(trim($this->search)).'%';

                $query->where(function ($query) use ($term): void {
                    $query
                        ->where('note', 'like', $term)
                        ->orWhere('category', 'like', $term)
                        ->orWhereHas('user', fn ($query) => $query->where('name', 'like', $term));
                });
            })
            ->orderByDesc('transaction_date')
            ->orderByDesc('id')
            ->limit(8)
            ->get();
    }

    public function delete(int $id): void
    {
        Transaction::query()->findOrFail($id)->delete();

        Notification::make()->title('Transaksi dihapus.')->success()->send();

        unset($this->transactions);
        $this->dispatch('transaction-saved');
    }
}
