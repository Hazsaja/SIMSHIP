@php
    $items = $draft['items'] ?? [];
    $totalItem = collect($items)->sum('subtotal');
    $subtotalSebelumFaktor = collect($items)->sum(fn ($item) => (float) ($item['volume'] ?? 0) * (float) ($item['unit_price'] ?? 0));
    $penyesuaianFaktor = round($totalItem - $subtotalSebelumFaktor, 2);
    $manualCount = collect($items)->filter(fn ($item) => ($item['price_source'] ?? 'master') === 'manual')->count();
    $adjustment = (float) ($draft['adjustment_amount'] ?? 0);
    $totalEstimasi = round($totalItem + $adjustment, 2);
    $rupiah = fn ($n) => 'Rp '.number_format((float) $n, 0, ',', '.');
@endphp
<style>
    .summary .row { gap: 10px; }
    .summary .row > span:last-child { white-space: nowrap; text-align: right; }
    .summary .total { white-space: nowrap; }
</style>
<div class="card">
    <h3 style="margin: 0 0 4px; font-size: 16px;">Estimasi Biaya</h3>
    <p style="color: #64748b; font-size: 12px; margin: 0 0 12px;">Ringkasan perhitungan sementara</p>
    <div class="summary">
        <div class="row"><span>Item pekerjaan</span><span id="item-count">{{ count($items) }} item</span></div>
        <div class="row"><span>Subtotal</span><span id="subtotal">{{ $rupiah($subtotalSebelumFaktor) }}</span></div>
        @if ($manualCount > 0)
            <div class="row"><span>Harga manual</span><span>{{ $manualCount }} item</span></div>
        @endif
        <div class="row"><span>Penyesuaian faktor</span><span id="faktor-penyesuaian">{{ $rupiah($penyesuaianFaktor) }}</span></div>
        @if ($adjustment !== 0.0)
            <div class="row"><span>Penyesuaian</span><span id="adjustment">{{ $rupiah($adjustment) }}</span></div>
        @endif
        <div style="border-top: 1px solid #e2e8f0; margin-top: 10px; padding-top: 10px;">
            <div style="color: #64748b; font-size: 11px;">Total Estimasi</div>
            <div class="total" id="total" style="border-top: 0; margin-top: 2px; padding-top: 0;">{{ $rupiah($totalEstimasi) }}</div>
            <div style="color: #64748b; font-size: 11px; margin-top: 4px;">Termasuk faktor ketebalan dan kompleksitas</div>
        </div>
    </div>
</div>
