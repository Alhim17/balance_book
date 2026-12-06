<?php

namespace App\Filament\Pages;

use App\Models\Transaction;
use App\Models\User;
use App\Models\Wallet;
use BackedEnum;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;

/**
 * @property-read Collection<int, Transaction> $transactions
 * @property-read array<string, string> $categoryIcons
 * @property-read array<string, string> $categoryColors
 */
class KelolaKeuangan extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBanknotes;

    protected static ?string $navigationLabel = 'Kelola Keuangan';

    protected static string|\UnitEnum|null $navigationGroup = 'Keuangan';

    protected static ?int $navigationSort = 1;

    protected static ?string $slug = 'kelola-keuangan';

    protected static ?string $title = 'Kelola Keuangan';

    protected string $view = 'filament.pages.kelola-keuangan';

    public const EXPENSE_CATEGORIES = [
        'Makanan',
        'Belanja',
        'Tagihan',
        'Transportasi',
        'Hiburan',
        'Kesehatan',
        'Pendidikan',
        'Lainnya',
    ];

    public const INCOME_CATEGORIES = [
        'Gaji',
        'Freelance',
        'Investasi',
        'Bonus',
        'Hadiah',
        'Lainnya',
    ];

    /** Form state ------------------------------------------------------- */
    public string $type = 'expense';

    /** Digit murni tanpa pemisah ribuan. */
    public string $amount = '';

    /** Tampilan ter-mask ("1.250.000") yang dipegang Alpine. */
    public string $amountDisplay = '';

    public string $note = '';

    public ?string $category = null;

    public ?int $wallet_id = null;

    public ?int $user_id = null;

    public string $transaction_date = '';

    public ?int $editingId = null;

    /** Filter state ----------------------------------------------------- */
    public string $search = '';

    public string $filterType = 'all';

    public string $filterWallet = 'all';

    public string $filterCategory = 'all';

    public ?string $status = null;

    public function mount(): void
    {
        $this->transaction_date = Carbon::today()->toDateString();
        $this->wallet_id = Wallet::query()->where('is_active', true)->orderBy('id')->value('id');
        $this->user_id = auth()->id() ?? User::query()->orderBy('id')->value('id');
    }

    public function updatedType(): void
    {
        $this->category = null;
    }

    public function updatedAmountDisplay(string $value): void
    {
        $this->amount = preg_replace('/\D/', '', $value) ?? '';
    }

    public function updatedSearch(): void
    {
        unset($this->transactions);
    }

    public function updatedFilterType(): void
    {
        unset($this->transactions);
    }

    public function updatedFilterWallet(): void
    {
        unset($this->transactions);
    }

    public function updatedFilterCategory(): void
    {
        unset($this->transactions);
    }

    public function save(): void
    {
        $data = $this->validate([
            'type' => ['required', 'in:income,expense'],
            'amount' => ['required', 'numeric', 'min:1'],
            'note' => ['required', 'string', 'min:2', 'max:120'],
            'category' => ['required', 'string', 'max:120'],
            'wallet_id' => ['nullable', 'exists:wallets,id'],
            'user_id' => ['required', 'exists:users,id'],
            'transaction_date' => ['required', 'date', 'before_or_equal:today'],
        ], [], [
            'type' => 'Tipe transaksi',
            'amount' => 'Nominal',
            'note' => 'Keterangan',
            'category' => 'Kategori',
            'wallet_id' => 'Dompet',
            'user_id' => 'Pengguna',
            'transaction_date' => 'Tanggal',
        ]);

        $payload = [
            'user_id' => (int) $data['user_id'],
            'wallet_id' => $data['wallet_id'] !== null ? (int) $data['wallet_id'] : null,
            'type' => $data['type'],
            'category' => $data['category'],
            'note' => $data['note'],
            'amount' => (float) $data['amount'],
            'transaction_date' => Carbon::parse($data['transaction_date'])->toDateString(),
        ];

        $isUpdate = $this->editingId !== null;

        if ($isUpdate) {
            Transaction::query()->findOrFail($this->editingId)->update($payload);
        } else {
            Transaction::query()->create($payload);
        }

        $this->status = $isUpdate
            ? 'Transaksi berhasil diperbarui.'
            : 'Transaksi berhasil disimpan.';

        Notification::make()
            ->title($this->status)
            ->success()
            ->send();

        $this->cancelEdit();
        $this->afterMutation();
    }

    public function edit(int $id): void
    {
        $transaction = Transaction::query()->findOrFail($id);

        $this->editingId = $transaction->id;
        $this->type = $transaction->type;
        $this->amount = (string) (int) round((float) $transaction->amount);
        $this->amountDisplay = number_format((float) $this->amount, 0, ',', '.');
        $this->note = (string) $transaction->note;
        $this->category = $transaction->category;
        $this->wallet_id = $transaction->wallet_id;
        $this->user_id = $transaction->user_id;
        $this->transaction_date = $transaction->transaction_date?->toDateString() ?? Carbon::today()->toDateString();

        $this->status = 'Mode ubah: periksa data lalu tekan "Perbarui Transaksi".';

        $this->dispatch('kelola-keuangan-focus-form');
    }

    public function cancelEdit(): void
    {
        $this->reset('type', 'amount', 'amountDisplay', 'note', 'category', 'editingId');
        $this->type = 'expense';
        $this->transaction_date = Carbon::today()->toDateString();
        $this->wallet_id = Wallet::query()->where('is_active', true)->orderBy('id')->value('id');
        $this->user_id = auth()->id() ?? User::query()->orderBy('id')->value('id');
        $this->resetValidation();
    }

    public function delete(int $id): void
    {
        Transaction::query()->findOrFail($id)->delete();

        if ($this->editingId === $id) {
            $this->cancelEdit();
        }

        $this->status = 'Transaksi dihapus.';

        Notification::make()->title($this->status)->success()->send();

        $this->afterMutation();
    }

    public function deleteAll(): void
    {
        abort_unless(auth()->user()?->is_admin, 403);

        $deleted = Transaction::query()->delete();

        $this->cancelEdit();
        $this->status = "{$deleted} transaksi dihapus.";

        Notification::make()->title($this->status)->success()->send();

        $this->afterMutation();
    }

    protected function afterMutation(): void
    {
        unset($this->transactions);

        $this->dispatch('transaction-saved');
    }

    /** Data ------------------------------------------------------------- */

    /** @return array<int, string> */
    public function categories(): array
    {
        return $this->type === 'income' ? self::INCOME_CATEGORIES : self::EXPENSE_CATEGORIES;
    }

    /** @return Collection<int, Wallet> */
    #[Computed]
    public function wallets(): Collection
    {
        return Wallet::query()->where('is_active', true)->orderBy('name')->get();
    }

    /** @return Collection<int, User> */
    #[Computed]
    public function users(): Collection
    {
        return User::query()->orderBy('name')->get(['id', 'name']);
    }

    /** @return Collection<int, Transaction> */
    #[Computed]
    public function transactions(): Collection
    {
        return Transaction::query()
            ->with(['user:id,name', 'wallet:id,name,type'])
            ->when($this->search !== '', function ($query): void {
                $term = '%'.Transaction::escapeLike(trim($this->search)).'%';

                $query->where(function ($query) use ($term): void {
                    $query
                        ->where('note', 'like', $term)
                        ->orWhere('category', 'like', $term)
                        ->orWhereHas('user', fn ($query) => $query->where('name', 'like', $term));
                });
            })
            ->when($this->filterType !== 'all', fn ($query) => $query->where('type', $this->filterType))
            ->when($this->filterWallet !== 'all', fn ($query) => $query->where('wallet_id', (int) $this->filterWallet))
            ->when($this->filterCategory !== 'all', fn ($query) => $query->where('category', $this->filterCategory))
            ->orderByDesc('transaction_date')
            ->orderByDesc('id')
            ->limit(150)
            ->get();
    }

    #[Computed]
    public function totalTransactions(): int
    {
        return Transaction::query()->count();
    }

    /** @return array{income: float, expense: float, net: float} */
    #[Computed]
    public function monthTotals(): array
    {
        $start = Carbon::now()->startOfMonth()->toDateString();
        $end = Carbon::now()->endOfMonth()->toDateString();

        $totals = Transaction::query()
            ->whereDate('transaction_date', '>=', $start)
            ->whereDate('transaction_date', '<=', $end)
            ->selectRaw('type, SUM(amount) as total')
            ->groupBy('type')
            ->pluck('total', 'type');

        $income = (float) ($totals['income'] ?? 0);
        $expense = (float) ($totals['expense'] ?? 0);

        return [
            'income' => $income,
            'expense' => $expense,
            'net' => $income - $expense,
        ];
    }

    /** @return array<string, string> */
    public static function categoryIconMap(): array
    {
        return [
            'Makanan' => 'heroicon-o-cake',
            'Belanja' => 'heroicon-o-shopping-bag',
            'Tagihan' => 'heroicon-o-bolt',
            'Transportasi' => 'heroicon-o-truck',
            'Hiburan' => 'heroicon-o-ticket',
            'Kesehatan' => 'heroicon-o-heart',
            'Pendidikan' => 'heroicon-o-academic-cap',
            'Gaji' => 'heroicon-o-banknotes',
            'Freelance' => 'heroicon-o-briefcase',
            'Investasi' => 'heroicon-o-chart-bar',
            'Bonus' => 'heroicon-o-gift',
            'Hadiah' => 'heroicon-o-gift',
        ];
    }

    /** @return array<string, string> */
    public static function categoryColorMap(): array
    {
        return [
            'Makanan' => '#f59e0b',
            'Belanja' => '#8b5cf6',
            'Tagihan' => '#ef4444',
            'Transportasi' => '#0ea5e9',
            'Hiburan' => '#ec4899',
            'Kesehatan' => '#14b8a6',
            'Pendidikan' => '#2563eb',
            'Gaji' => '#10b981',
            'Freelance' => '#0d9488',
            'Investasi' => '#6366f1',
            'Bonus' => '#f59e0b',
            'Hadiah' => '#f97316',
            'Lainnya' => '#64748b',
        ];
    }

    public function categoryIcon(?string $category): string
    {
        return self::categoryIconMap()[$category ?? '']
            ?? 'heroicon-o-squares-plus';
    }

    public function categoryColor(?string $category): string
    {
        return self::categoryColorMap()[$category ?? ''] ?? '#64748b';
    }

    public function rupiah(float|int|string|null $value): string
    {
        return 'Rp '.number_format((float) $value, 0, ',', '.');
    }
}
