<x-filament-widgets::widget>
    {{-- Header: brand kiri, profil + Keluar kanan, lalu 5 kartu statistik dalam satu baris --}}
    <div class="bb-dash-shell space-y-5">
    <div class="bb-topbar">
        <div class="bb-brand">
            <span class="bb-brand-mark">
                <x-filament::icon icon="heroicon-o-banknotes" class="h-4 w-4" />
            </span>
            <div class="min-w-0">
                <p class="bb-brand-name">BalanceBook Admin</p>
                <p class="bb-brand-sub">Ringkasan keuangan · {{ $today }}</p>
            </div>
        </div>

        <div class="bb-profile">
            <span class="bb-avatar">{{ $userInitial }}</span>
            <span class="bb-profile-text">
                <span class="bb-profile-greeting">Selamat datang</span>
                <span class="bb-profile-name">{{ $userName }}</span>
            </span>

            <form method="POST" action="{{ route('filament.admin.auth.logout') }}">
                @csrf
                <button type="submit" class="bb-logout">
                    <x-filament::icon icon="heroicon-o-arrow-right-on-rectangle" class="h-4 w-4" />
                    Keluar
                </button>
            </form>
        </div>
    </div>

    <div class="bb-kpi-grid">
        {{-- Pengguna --}}
        <div class="bb-kpi bb-kpi--primary">
            <div class="flex items-start justify-between gap-2">
                <p class="bb-kpi-label">Total Pengguna</p>
                <span class="bb-kpi-icon bb-kpi-icon--soft">
                    <x-filament::icon icon="heroicon-o-users" class="h-4 w-4" />
                </span>
            </div>
            <div class="min-w-0">
                <p class="bb-kpi-value">{{ number_format($totalUsers, 0, ',', '.') }}</p>
                <p class="bb-kpi-meta">+{{ $newUsersToday }} hari ini</p>
            </div>
        </div>

        {{-- Transaksi --}}
        <div class="bb-kpi">
            <div class="flex items-start justify-between gap-2">
                <p class="bb-kpi-label">Total Transaksi</p>
                <span class="bb-kpi-icon bb-kpi-icon--soft">
                    <x-filament::icon icon="heroicon-o-clipboard-document-list" class="h-4 w-4" />
                </span>
            </div>
            <div class="min-w-0">
                <p class="bb-kpi-value">{{ number_format($totalTransactions, 0, ',', '.') }}</p>
                <p class="bb-kpi-meta">{{ $transactionsToday }} hari ini</p>
            </div>
        </div>

        {{-- Pendapatan --}}
        <div class="bb-kpi bb-kpi--income">
            <div class="flex items-start justify-between gap-2">
                <p class="bb-kpi-label">Pendapatan ({{ $monthLabel }})</p>
                <span class="bb-kpi-icon bb-kpi-icon--soft">
                    <x-filament::icon icon="heroicon-o-arrow-trending-up" class="h-4 w-4" />
                </span>
            </div>
            <div class="min-w-0">
                <p class="bb-kpi-value">Rp {{ number_format($incomeMonth, 0, ',', '.') }}</p>
                <p class="bb-kpi-meta">
                    @if ($incomeDelta === null)
                        Belum ada data bulan lalu
                    @else
                        <span class="{{ $incomeDelta >= 0 ? 'bb-amount-income' : 'bb-amount-expense' }}">
                            {{ $incomeDelta >= 0 ? '▲' : '▼' }} {{ number_format(abs($incomeDelta), 1, ',', '.') }}%
                        </span>
                        vs bulan lalu
                    @endif
                </p>
            </div>
        </div>

        {{-- Pengeluaran --}}
        <div class="bb-kpi bb-kpi--expense">
            <div class="flex items-start justify-between gap-2">
                <p class="bb-kpi-label">Pengeluaran ({{ $monthLabel }})</p>
                <span class="bb-kpi-icon bb-kpi-icon--soft">
                    <x-filament::icon icon="heroicon-o-arrow-trending-down" class="h-4 w-4" />
                </span>
            </div>
            <div class="min-w-0">
                <p class="bb-kpi-value">Rp {{ number_format($expenseMonth, 0, ',', '.') }}</p>
                <p class="bb-kpi-meta">
                    @if ($expenseDelta === null)
                        Belum ada data bulan lalu
                    @else
                        <span class="{{ $expenseDelta > 0 ? 'bb-amount-expense' : 'bb-amount-income' }}">
                            {{ $expenseDelta > 0 ? '▲' : '▼' }} {{ number_format(abs($expenseDelta), 1, ',', '.') }}%
                        </span>
                        vs bulan lalu
                    @endif
                </p>
            </div>
        </div>

        {{-- Arus kas bersih --}}
        <div class="bb-kpi bb-kpi--net bb-kpi--span-2">
            <div class="flex items-start justify-between gap-2">
                <p class="bb-kpi-label">Arus Kas Bersih</p>
                <span class="bb-kpi-icon">
                    <x-filament::icon icon="heroicon-o-wallet" class="h-4 w-4" />
                </span>
            </div>
            <div class="min-w-0">
                <p class="bb-kpi-value">Rp {{ number_format($netMonth, 0, ',', '.') }}</p>
                <p class="bb-kpi-meta">Masuk − keluar ({{ $monthLabel }})</p>
            </div>
        </div>
    </div>
</div>

</x-filament-widgets::widget>
