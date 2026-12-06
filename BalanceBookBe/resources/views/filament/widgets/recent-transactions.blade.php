<x-filament-widgets::widget>
    <x-filament::section>
        <x-slot name="heading">Data Transaksi Terbaru</x-slot>
        <x-slot name="description">
            {{ $this->transactions->count() }} transaksi terakhir{{ $search !== '' ? ' · filter "'.$search.'"' : '' }}
        </x-slot>

        @if ($this->transactions->isEmpty())
            <p class="py-8 text-center text-sm" style="color: var(--bb-admin-muted)">
                Belum ada transaksi yang cocok.
            </p>
        @else
            <div class="bb-table-scroll">
                <table class="bb-table">
                    <thead>
                        <tr>
                            <th>Keterangan</th>
                            <th>Pengguna</th>
                            <th class="hidden sm:table-cell">Dompet</th>
                            <th>Tanggal</th>
                            <th class="text-right">Nominal</th>
                            <th>Status</th>
                            <th class="text-right">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($this->transactions as $transaction)
                            @php
                                $isIncome = $transaction->type === 'income';
                                $isDone = $transaction->transaction_date?->isPast() || $transaction->transaction_date?->isToday();
                                $color = \App\Filament\Pages\KelolaKeuangan::categoryColorMap()[$transaction->category] ?? '#64748b';
                            @endphp
                            <tr wire:key="recent-{{ $transaction->id }}">
                                <td>
                                    <div class="flex items-center gap-2.5">
                                        <span class="bb-tx-icon !h-8 !w-8 !rounded-lg"
                                            style="background-color: {{ $color }}">
                                            <x-filament::icon icon="heroicon-o-squares-plus" class="h-3.5 w-3.5" />
                                        </span>
                                        <span class="min-w-0">
                                            <span class="block truncate font-semibold">
                                                {{ $transaction->note ?: $transaction->category }}
                                            </span>
                                            <span class="block text-xs" style="color: var(--bb-admin-muted)">
                                                {{ $transaction->category }}
                                            </span>
                                        </span>
                                    </div>
                                </td>
                                <td class="whitespace-nowrap">{{ $transaction->user?->name ?? '—' }}</td>
                                <td class="hidden whitespace-nowrap sm:table-cell">
                                    {{ $transaction->wallet?->name ?? 'Tanpa Dompet' }}</td>
                                <td class="whitespace-nowrap">
                                    {{ $transaction->transaction_date?->translatedFormat('d M Y') }}</td>
                                <td class="bb-num text-right {{ $isIncome ? 'bb-amount-income' : 'bb-amount-expense' }}">
                                    {{ $isIncome ? '+' : '−' }}Rp
                                    {{ number_format((float) $transaction->amount, 0, ',', '.') }}
                                </td>
                                <td>
                                    <span class="bb-badge {{ $isDone ? 'bb-badge--done' : 'bb-badge--pending' }}">
                                        {{ $isDone ? 'Selesai' : 'Terjadwal' }}
                                    </span>
                                </td>
                                <td>
                                    <div class="flex items-center justify-end gap-1">
                                        <a href="{{ \App\Filament\Resources\Transactions\TransactionResource::getUrl('edit', ['record' => $transaction]) }}"
                                            class="bb-icon-btn" style="color: #14b8a6" title="Ubah transaksi"
                                            aria-label="Ubah transaksi">
                                            <x-filament::icon icon="heroicon-o-pencil-square" class="h-4 w-4" />
                                        </a>
                                        <button type="button" wire:click="delete({{ $transaction->id }})"
                                            wire:confirm="Hapus transaksi ini?" class="bb-icon-btn bb-icon-btn--danger"
                                            title="Hapus transaksi" aria-label="Hapus transaksi">
                                            <x-filament::icon icon="heroicon-o-trash" class="h-4 w-4" />
                                        </button>
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </x-filament::section>
</x-filament-widgets::widget>
