<x-filament-widgets::widget>
    <x-filament::section>
        <x-slot name="heading">{{ $heading }}</x-slot>
        <x-slot name="description">{{ $description }}</x-slot>

        <div class="bb-table-scroll">
            <table class="bb-table">
                <thead>
                    <tr>
                        <th>Bulan</th>
                        <th class="text-right">Pendapatan</th>
                        <th class="text-right">Pengeluaran</th>
                        <th class="text-right">Laba Bersih</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($rows as $row)
                        <tr>
                            <td class="font-semibold">{{ $row['label'] }}</td>
                            <td class="bb-num text-right bb-amount-income">Rp
                                {{ number_format($row['income'], 0, ',', '.') }}</td>
                            <td class="bb-num text-right bb-amount-expense">Rp
                                {{ number_format($row['expense'], 0, ',', '.') }}</td>
                            <td
                                class="bb-num text-right {{ $row['net'] >= 0 ? 'bb-amount-income' : 'bb-amount-expense' }}">
                                {{ $row['net'] < 0 ? '−' : '' }}Rp {{ number_format(abs($row['net']), 0, ',', '.') }}
                            </td>
                        </tr>
                    @endforeach
                </tbody>
                <tfoot>
                    <tr>
                        <td class="pt-3 text-xs font-bold uppercase tracking-wider"
                            style="color: var(--bb-admin-muted)">Total</td>
                        <td class="bb-num pt-3 text-right bb-amount-income">Rp
                            {{ number_format($totalIncome, 0, ',', '.') }}</td>
                        <td class="bb-num pt-3 text-right bb-amount-expense">Rp
                            {{ number_format($totalExpense, 0, ',', '.') }}</td>
                        <td class="bb-num pt-3 text-right {{ $totalNet >= 0 ? 'bb-amount-income' : 'bb-amount-expense' }}">
                            {{ $totalNet < 0 ? '−' : '' }}Rp {{ number_format(abs($totalNet), 0, ',', '.') }}
                        </td>
                    </tr>
                </tfoot>
            </table>
        </div>
    </x-filament::section>
</x-filament-widgets::widget>
