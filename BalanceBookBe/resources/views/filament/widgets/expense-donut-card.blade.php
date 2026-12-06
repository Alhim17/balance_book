{{-- Donut SVG: total pengeluaran tampil di tengah lubang cincin --}}
<x-filament-widgets::widget>
    <x-filament::section>
        <x-slot name="heading">{{ $heading }}</x-slot>
        <x-slot name="description">{{ $description }}</x-slot>

        @if (count($segments) === 0)
            <div class="flex flex-col items-center justify-center gap-2 py-12 text-center">
                <span class="bb-tx-icon" style="background-color: var(--bb-admin-soft); color: var(--bb-admin-muted)">
                    <x-filament::icon icon="heroicon-o-chart-pie" class="h-5 w-5" />
                </span>
                <p class="text-sm font-semibold">Belum ada pengeluaran bulan ini</p>
                <p class="bb-card-subtitle text-xs">Catat transaksi pengeluaran agar alokasi kategori terlihat.</p>
            </div>
        @else
            <div class="bb-donut-wrap">
                <div class="bb-donut-chart">
                    <svg viewBox="0 0 120 120" class="bb-donut-svg" role="img"
                        aria-label="Alokasi pengeluaran per kategori">
                        <circle cx="60" cy="60" r="52" fill="none" stroke="var(--bb-admin-border)"
                            stroke-width="12" />
                        @foreach ($segments as $segment)
                            <circle cx="60" cy="60" r="52" fill="none" stroke="{{ $segment['color'] }}"
                                stroke-width="12" stroke-dasharray="{{ $segment['dash'] }} {{ $segment['circumference'] }}"
                                stroke-dashoffset="{{ $segment['offset'] }}" transform="rotate(-90 60 60)">
                                <title>{{ $segment['label'] }} — Rp
                                    {{ number_format($segment['value'], 0, ',', '.') }}
                                    ({{ number_format($segment['percent'], 1, ',', '.') }}%)</title>
                            </circle>
                        @endforeach
                    </svg>

                    <div class="bb-donut-center">
                        <span class="bb-donut-center-label">Total</span>
                        <strong class="bb-donut-center-value">Rp {{ number_format($total, 0, ',', '.') }}</strong>
                    </div>
                </div>

                <ul class="bb-donut-legend">
                    @foreach ($segments as $segment)
                        <li class="bb-donut-legend-item">
                            <span class="bb-donut-dot" style="background-color: {{ $segment['color'] }}"></span>
                            <span class="bb-donut-legend-name">{{ $segment['label'] }}</span>
                            <span class="bb-donut-legend-percent">{{ number_format($segment['percent'], 1, ',', '.') }}%</span>
                            <span class="bb-donut-legend-amount">Rp
                                {{ number_format($segment['value'], 0, ',', '.') }}</span>
                        </li>
                    @endforeach
                </ul>
            </div>
        @endif
    </x-filament::section>
</x-filament-widgets::widget>
