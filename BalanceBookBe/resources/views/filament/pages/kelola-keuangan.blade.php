<x-filament-panels::page>
    <div class="space-y-6" x-data
        x-on:kelola-keuangan-focus-form.window="document.getElementById('bb-form-card')?.scrollIntoView({ behavior: 'smooth', block: 'start' })">

        {{-- ============================ HERO ============================ --}}
        <section class="bb-hero p-5 sm:p-6">
            <div class="flex flex-col gap-4 lg:flex-row lg:items-center lg:justify-between">
                <div class="min-w-0">
                    <h1 class="text-xl font-bold tracking-tight sm:text-2xl">Kelola Keuangan</h1>
                    <p class="bb-card-subtitle mt-1 max-w-xl text-sm">
                        Catat transaksi, pantau arus kas, dan rapikan riwayat BalanceBook dalam satu layar.
                    </p>
                </div>

                <div class="flex flex-wrap items-center gap-2">
                    <span class="bb-chip bb-chip--income">
                        <x-filament::icon icon="heroicon-o-arrow-trending-up" class="h-4 w-4" />
                        Pemasukan bulan ini {{ $this->rupiah($this->monthTotals['income']) }}
                    </span>
                    <span class="bb-chip bb-chip--expense">
                        <x-filament::icon icon="heroicon-o-arrow-trending-down" class="h-4 w-4" />
                        Pengeluaran bulan ini {{ $this->rupiah($this->monthTotals['expense']) }}
                    </span>
                    <span
                        class="bb-chip {{ $this->monthTotals['net'] >= 0 ? 'bb-chip--income' : 'bb-chip--expense' }}">
                        <x-filament::icon icon="heroicon-o-scale" class="h-4 w-4" />
                        Saldo {{ $this->rupiah($this->monthTotals['net']) }}
                    </span>
                </div>
            </div>
        </section>

        {{-- ======================= FORM + CHART ======================== --}}
        <div class="grid grid-cols-1 gap-6 xl:grid-cols-12">

            {{-- ---------------------- FORM ---------------------- --}}
            <section id="bb-form-card" class="bb-card xl:col-span-5">
                <div class="bb-card-header">
                    <div>
                        <h2 class="bb-card-title">
                            {{ $editingId ? 'Ubah Transaksi' : 'Catat Transaksi Baru' }}
                        </h2>
                        <p class="bb-card-subtitle">
                            {{ $editingId ? 'Perbarui data transaksi yang dipilih.' : 'Isi detail transaksi lalu simpan.' }}
                        </p>
                    </div>
                    <x-filament::icon icon="heroicon-o-banknotes" class="h-5 w-5 text-gray-400" />
                </div>

                <form wire:submit="save" class="space-y-4 p-5 sm:p-6">
                    {{-- Toggle tipe --}}
                    <div>
                        <span class="bb-field-label">Tipe Transaksi</span>
                        <div class="bb-toggle" role="group" aria-label="Tipe transaksi">
                            <button type="button" wire:click="$set('type', 'expense')"
                                class="bb-toggle-btn {{ $type === 'expense' ? 'bb-toggle-btn--expense-active' : '' }}">
                                <x-filament::icon icon="heroicon-o-arrow-trending-down" class="h-4 w-4" />
                                Pengeluaran
                            </button>
                            <button type="button" wire:click="$set('type', 'income')"
                                class="bb-toggle-btn {{ $type === 'income' ? 'bb-toggle-btn--income-active' : '' }}">
                                <x-filament::icon icon="heroicon-o-arrow-trending-up" class="h-4 w-4" />
                                Pemasukan
                            </button>
                        </div>
                    </div>

                    {{-- Nominal --}}
                    <div>
                        <label for="bb-amount" class="bb-field-label">Nominal (Rp)</label>
                        <div class="relative" x-data="{
                            display: @entangle('amountDisplay'),
                            format(value) {
                                const digits = String(value ?? '').replace(/\D/g, '');
                                return digits === '' ? '' : Number(digits).toLocaleString('id-ID');
                            },
                            sync(event) {
                                const digits = event.target.value.replace(/\D/g, '');
                                this.display = this.format(digits);
                                $wire.$set('amount', digits, false);
                            },
                        }">
                            <span class="bb-prefix">Rp</span>
                            <input id="bb-amount" type="text" inputmode="numeric" autocomplete="off"
                                x-bind:value="display" x-on:input="sync($event)"
                                class="bb-field pl-11 text-base font-semibold @error('amount') bb-field--error @enderror"
                                placeholder="0">

                            <p class="bb-card-subtitle mt-1.5 pl-1" x-text="'Terbaca: Rp ' + (display || '0')"></p>
                        </div>
                        @error('amount')
                            <p class="bb-error">{{ $message }}</p>
                        @enderror
                    </div>

                    {{-- Keterangan --}}
                    <div>
                        <label for="bb-note" class="bb-field-label">Keterangan Transaksi</label>
                        <input id="bb-note" type="text" wire:model.blur="note"
                            class="bb-field @error('note') bb-field--error @enderror"
                            placeholder="Makan Siang, Gaji Bulanan...">
                        @error('note')
                            <p class="bb-error">{{ $message }}</p>
                        @enderror
                    </div>

                    {{-- Kategori + Dompet --}}
                    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                        <div>
                            <label for="bb-category" class="bb-field-label">Kategori</label>
                            <select id="bb-category" wire:model.live="category"
                                class="bb-field @error('category') bb-field--error @enderror">
                                <option value="">Pilih kategori</option>
                                @foreach ($this->categories() as $categoryOption)
                                    <option value="{{ $categoryOption }}">{{ $categoryOption }}</option>
                                @endforeach
                            </select>
                            @error('category')
                                <p class="bb-error">{{ $message }}</p>
                            @enderror
                        </div>

                        <div>
                            <label for="bb-wallet" class="bb-field-label">Dompet / Sumber Dana</label>
                            <select id="bb-wallet" wire:model="wallet_id"
                                class="bb-field @error('wallet_id') bb-field--error @enderror">
                                <option value="">Tanpa dompet</option>
                                @foreach ($this->wallets as $wallet)
                                    <option value="{{ $wallet->id }}">{{ $wallet->name }}</option>
                                @endforeach
                            </select>
                            @error('wallet_id')
                                <p class="bb-error">{{ $message }}</p>
                            @enderror
                        </div>
                    </div>

                    {{-- Tanggal + Pengguna --}}
                    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                        <div>
                            <label for="bb-date" class="bb-field-label">Tanggal Transaksi</label>
                            <input id="bb-date" type="date" wire:model="transaction_date"
                                class="bb-field @error('transaction_date') bb-field--error @enderror">
                            @error('transaction_date')
                                <p class="bb-error">{{ $message }}</p>
                            @enderror
                        </div>

                        <div>
                            <label for="bb-user" class="bb-field-label">Pengguna</label>
                            <select id="bb-user" wire:model="user_id"
                                class="bb-field @error('user_id') bb-field--error @enderror">
                                @foreach ($this->users as $user)
                                    <option value="{{ $user->id }}">{{ $user->name }}</option>
                                @endforeach
                            </select>
                            @error('user_id')
                                <p class="bb-error">{{ $message }}</p>
                            @enderror
                        </div>
                    </div>

                    @if ($status)
                        <div class="flex items-start gap-2 rounded-xl border border-emerald-500/25 bg-emerald-500/10 px-3 py-2 text-xs font-medium text-emerald-700">
                            <x-filament::icon icon="heroicon-o-check-circle" class="mt-px h-4 w-4 flex-none" />
                            <span>{{ $status }}</span>
                        </div>
                    @endif

                    <div class="flex flex-wrap items-center gap-2 pt-1">
                        <button type="submit" class="bb-btn bb-btn--primary" wire:loading.attr="disabled"
                            wire:target="save">
                            <x-filament::icon icon="heroicon-o-check" class="h-4 w-4" />
                            {{ $editingId ? 'Perbarui Transaksi' : 'Simpan Transaksi' }}
                        </button>

                        @if ($editingId)
                            <button type="button" wire:click="cancelEdit" class="bb-btn bb-btn--ghost">
                                Batal
                            </button>
                        @endif

                        <span class="bb-card-subtitle ml-auto" wire:loading wire:target="save">Menyimpan…</span>
                    </div>
                </form>
            </section>

            {{-- ---------------------- DONUT ---------------------- --}}
            <div class="min-w-0 xl:col-span-7">
                @livewire(\App\Filament\Widgets\ExpenseBreakdownChart::class)
            </div>
        </div>

        {{-- ---------------------- BAR CASHFLOW ---------------------- --}}
        <div class="min-w-0">
            @livewire(\App\Filament\Widgets\KeuanganCashflowBars::class)
        </div>

        {{-- ---------------------- RIWAYAT TRANSAKSI ---------------------- --}}
        <section class="bb-card overflow-hidden">
            <div class="bb-card-header">
                <div>
                    <h2 class="bb-card-title">Riwayat Transaksi</h2>
                    <p class="bb-card-subtitle">
                        Menampilkan {{ $this->transactions->count() }} dari {{ $this->totalTransactions }} transaksi
                    </p>
                </div>

                <div class="flex items-center gap-2">
                    <span class="bb-card-subtitle hidden sm:inline" wire:loading wire:target="search, filterType, filterWallet, filterCategory">
                        Memuat…
                    </span>
                    <button type="button" wire:click="deleteAll" class="bb-btn bb-btn--danger-ghost !px-3 !py-1.5 text-xs"
                        wire:confirm="Hapus semua transaksi? Tindakan ini tidak bisa dibatalkan.">
                        <x-filament::icon icon="heroicon-o-trash" class="h-4 w-4" />
                        Hapus Semua
                    </button>
                </div>
            </div>

            {{-- Filter bar --}}
            <div class="grid grid-cols-1 gap-3 border-b px-5 py-4 sm:grid-cols-2 lg:grid-cols-4 lg:px-6"
                style="border-color: var(--bb-admin-border)">
                <div class="relative">
                    <x-filament::icon icon="heroicon-o-magnifying-glass"
                        class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-gray-400" />
                    <input type="search" wire:model.live.debounce.400ms="search" class="bb-field pl-9"
                        placeholder="Cari transaksi, kategori, pengguna…">
                </div>

                <select wire:model.live="filterType" class="bb-field" aria-label="Filter tipe">
                    <option value="all">Semua Tipe</option>
                    <option value="income">Pemasukan</option>
                    <option value="expense">Pengeluaran</option>
                </select>

                <select wire:model.live="filterWallet" class="bb-field" aria-label="Filter dompet">
                    <option value="all">Semua Dompet</option>
                    @foreach ($this->wallets as $wallet)
                        <option value="{{ $wallet->id }}">{{ $wallet->name }}</option>
                    @endforeach
                </select>

                <select wire:model.live="filterCategory" class="bb-field" aria-label="Filter kategori">
                    <option value="all">Semua Kategori</option>
                    @foreach (array_unique(array_merge(\App\Filament\Pages\KelolaKeuangan::EXPENSE_CATEGORIES, \App\Filament\Pages\KelolaKeuangan::INCOME_CATEGORIES)) as $categoryOption)
                        <option value="{{ $categoryOption }}">{{ $categoryOption }}</option>
                    @endforeach
                </select>
            </div>

            {{-- List --}}
            <div>
                @forelse ($this->transactions as $transaction)
                    @php
                        $isIncome = $transaction->type === 'income';
                        $color = $this->categoryColor($transaction->category);
                    @endphp
                    <div class="bb-tx-row" wire:key="bb-tx-{{ $transaction->id }}">
                        <span class="bb-tx-icon" style="background-color: {{ $color }}">
                            <x-filament::icon :icon="$this->categoryIcon($transaction->category)" class="h-4 w-4" />
                        </span>

                        <div class="min-w-0 flex-1">
                            <p class="truncate text-sm font-semibold">
                                {{ $transaction->note ?: $transaction->category }}
                            </p>
                            <p class="bb-card-subtitle flex flex-wrap items-center gap-x-1.5 gap-y-1 text-xs">
                                <span>{{ $transaction->category }}</span>
                                <span aria-hidden="true">·</span>
                                <span>{{ $transaction->wallet?->name ?? 'Tanpa Dompet' }}</span>
                                <span aria-hidden="true">·</span>
                                <span>{{ $transaction->transaction_date?->translatedFormat('d M Y') }}</span>
                                <span aria-hidden="true">·</span>
                                <span>{{ $transaction->user?->name ?? '—' }}</span>
                            </p>
                        </div>

                        <div class="flex items-center gap-2 sm:gap-3">
                            <span class="whitespace-nowrap text-sm font-bold {{ $isIncome ? 'bb-amount-income' : 'bb-amount-expense' }}">
                                {{ $isIncome ? '+' : '−' }}{{ $this->rupiah($transaction->amount) }}
                            </span>

                            <div class="flex items-center gap-1">
                                <button type="button" wire:click="edit({{ $transaction->id }})" class="bb-icon-btn"
                                    title="Ubah transaksi" aria-label="Ubah transaksi">
                                    <x-filament::icon icon="heroicon-o-pencil-square" class="h-4 w-4" />
                                </button>
                                <button type="button" wire:click="delete({{ $transaction->id }})"
                                    wire:confirm="Hapus transaksi ini?" class="bb-icon-btn bb-icon-btn--danger"
                                    title="Hapus transaksi" aria-label="Hapus transaksi">
                                    <x-filament::icon icon="heroicon-o-trash" class="h-4 w-4" />
                                </button>
                            </div>
                        </div>
                    </div>
                @empty
                    <div class="flex flex-col items-center justify-center gap-2 px-6 py-14 text-center">
                        <span class="bb-tx-icon" style="background-color: var(--bb-admin-soft); color: var(--bb-admin-muted)">
                            <x-filament::icon icon="heroicon-o-squares-plus" class="h-5 w-5" />
                        </span>
                        <p class="text-sm font-semibold">Belum ada transaksi yang cocok</p>
                        <p class="bb-card-subtitle text-xs">
                            Ubah kata kunci/filter, atau catat transaksi baru lewat form di atas.
                        </p>
                    </div>
                @endforelse
            </div>
        </section>

</x-filament-panels::page>
