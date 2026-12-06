{{-- Grafik batang CSS gradient: teal→emerald (pendapatan), sky→royal blue (pengeluaran) --}}
<x-filament-widgets::widget>
    <x-filament::section>
        <x-slot name="heading">{{ $heading }}</x-slot>
        <x-slot name="description">{{ $description }}</x-slot>

        <div class="bb-bars">
            <div class="bb-bars-legend">
                <span class="bb-bars-legend-item">
                    <span class="bb-bars-swatch bb-bars-swatch--income"></span>
                    Pendapatan
                </span>
                <span class="bb-bars-legend-item">
                    <span class="bb-bars-swatch bb-bars-swatch--expense"></span>
                    Pengeluaran
                </span>
            </div>

            <div class="bb-bars-plot" role="img" aria-label="Grafik pendapatan dan pengeluaran enam bulan terakhir">
                @foreach ($months as $month)
                    <div class="bb-bars-group">
                        <div class="bb-bars-pair">
                            <div class="bb-bar bb-bar--income" style="height: {{ max($month['incomeHeight'], 0.8) }}%"
                                title="{{ $month['fullLabel'] }} — Pendapatan: {{ $month['incomeText'] }}"></div>
                            <div class="bb-bar bb-bar--expense" style="height: {{ max($month['expenseHeight'], 0.8) }}%"
                                title="{{ $month['fullLabel'] }} — Pengeluaran: {{ $month['expenseText'] }}"></div>
                        </div>
                        <span class="bb-bars-label">{{ $month['label'] }}</span>
                    </div>
                @endforeach
            </div>
        </div>
    </x-filament::section>
</x-filament-widgets::widget>
