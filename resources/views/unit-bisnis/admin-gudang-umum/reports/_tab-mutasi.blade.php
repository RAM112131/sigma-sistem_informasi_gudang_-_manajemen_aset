@php
    $totals = $report['totals'] ?? [];
    $totalMasuk = (float) ($totals['masuk_store'] ?? 0) + (float) ($totals['masuk_beli_umum'] ?? 0);
    $totalKeluar = (float) ($totals['keluar_bersih'] ?? 0);
    $totalRetur = (float) ($totals['retur_layak'] ?? 0);
    $totalOpname = (float) ($totals['selisih_opname'] ?? 0);
@endphp

<section class="rp-kpi-grid" aria-label="Ringkasan stok {{ $periodLabel }}">
    <article class="rp-kpi-card">
        <p class="rp-kpi-label">Total Masuk</p>
        <p class="rp-kpi-value">{{ $formatQty($totalMasuk) }}</p>
        <p class="rp-kpi-foot">Store {{ $formatQty($totals['masuk_store'] ?? 0) }} · Beli {{ $formatQty($totals['masuk_beli_umum'] ?? 0) }}</p>
    </article>
    <article class="rp-kpi-card">
        <p class="rp-kpi-label">Total Keluar</p>
        <p class="rp-kpi-value">{{ $formatQty($totalKeluar) }}</p>
        <p class="rp-kpi-foot">Retur layak kembali: {{ $formatQty($totalRetur) }}</p>
    </article>
    <article class="rp-kpi-card rp-kpi-card--accent">
        <p class="rp-kpi-label">Nilai Stok Akhir</p>
        <p class="rp-kpi-value">{{ $formatMoney($totals['nilai_stok'] ?? 0) }}</p>
        <p class="rp-kpi-foot">Saldo akhir {{ $formatQty($totals['saldo_akhir'] ?? 0) }}</p>
    </article>
</section>

<section class="rp-panel">
    <div class="rp-panel-head">
        <div>
            <h2 class="rp-panel-title">Stok &amp; HPP ({{ $periodLabel }})</h2>
            <p class="rp-panel-desc">Rumus: Awal + Masuk − Keluar + Retur Layak + Selisih Opname = Stok Akhir.</p>
        </div>
    </div>

    <div class="rp-table-wrap rp-desktop-table">
        <table class="rp-table">
            <thead>
                <tr>
                    <th>Barang</th>
                    <th class="is-num">Awal</th>
                    <th class="is-num">Masuk</th>
                    <th class="is-num">Keluar</th>
                    <th class="is-num">Retur Layak</th>
                    <th class="is-num">Opname</th>
                    <th class="is-num">Akhir</th>
                    <th class="is-num">HPP Unit</th>
                    <th class="is-num">Nilai Akhir</th>
                </tr>
            </thead>
            <tbody>
                @forelse($report['items'] as $item)
                    @php
                        $masuk = (float) $item['masuk_store'] + (float) $item['masuk_beli_umum'];
                        $retur = (float) $item['retur_layak'];
                        $opname = (float) $item['selisih_opname'];
                    @endphp
                    <tr>
                        <td>
                            <div class="rp-item-name">{{ $item['kode'] }} · {{ $item['nama'] }}</div>
                            <div class="rp-item-meta">{{ $item['satuan'] }} · {{ $item['kategori'] }}</div>
                        </td>
                        <td class="{{ $numClass($item['saldo_awal']) }}">{{ $formatQty($item['saldo_awal']) }}</td>
                        <td class="{{ $numClass($masuk) }}">{{ $formatQty($masuk) }}</td>
                        <td class="{{ $numClass($item['keluar_bersih']) }}">{{ $formatQty($item['keluar_bersih']) }}</td>
                        <td class="{{ $signedClass($retur) }}">{{ $retur > 0 ? '+' : '' }}{{ $formatQty($retur) }}</td>
                        <td class="{{ $signedClass($opname) }}">{{ $opname > 0 ? '+' : '' }}{{ $formatQty($opname) }}</td>
                        <td class="{{ $numClass($item['saldo_akhir']) }} is-strong">{{ $formatQty($item['saldo_akhir']) }}</td>
                        <td class="{{ $numClass($item['hpp']) }}">{{ $formatMoney($item['hpp']) }}</td>
                        <td class="{{ $numClass($item['nilai_stok']) }} is-strong">{{ $formatMoney($item['nilai_stok']) }}</td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="9" class="rp-empty">Tidak ada barang yang sesuai filter.</td>
                    </tr>
                @endforelse
            </tbody>
            @if (count($report['items']) > 0)
                <tfoot>
                    <tr>
                        <td>GRAND TOTAL</td>
                        <td class="is-num">{{ $formatQty($totals['saldo_awal'] ?? 0) }}</td>
                        <td class="is-num">{{ $formatQty($totalMasuk) }}</td>
                        <td class="is-num">{{ $formatQty($totalKeluar) }}</td>
                        <td class="is-num">{{ $totalRetur > 0 ? '+' : '' }}{{ $formatQty($totalRetur) }}</td>
                        <td class="is-num">{{ $totalOpname > 0 ? '+' : '' }}{{ $formatQty($totalOpname) }}</td>
                        <td class="is-num">{{ $formatQty($totals['saldo_akhir'] ?? 0) }}</td>
                        <td class="is-num is-zero">—</td>
                        <td class="is-num">{{ $formatMoney($totals['nilai_stok'] ?? 0) }}</td>
                    </tr>
                </tfoot>
            @endif
        </table>
    </div>

    <div class="rp-mobile-list">
        @forelse($report['items'] as $item)
            @php
                $masuk = (float) $item['masuk_store'] + (float) $item['masuk_beli_umum'];
                $retur = (float) $item['retur_layak'];
                $opname = (float) $item['selisih_opname'];
            @endphp
            <article class="rp-mcard">
                <div class="rp-mcard-head">
                    <div>
                        <div class="rp-mcard-title">{{ $item['kode'] }} · {{ $item['nama'] }}</div>
                        <div class="rp-mcard-sub">{{ $item['satuan'] }} · {{ $item['kategori'] }}</div>
                    </div>
                </div>
                <div class="rp-mcard-grid">
                    <div class="rp-mcard-stat">
                        <span>Awal</span>
                        <strong>{{ $formatQty($item['saldo_awal']) }}</strong>
                    </div>
                    <div class="rp-mcard-stat">
                        <span>Masuk</span>
                        <strong>{{ $formatQty($masuk) }}</strong>
                    </div>
                    <div class="rp-mcard-stat">
                        <span>Keluar</span>
                        <strong>{{ $formatQty($item['keluar_bersih']) }}</strong>
                    </div>
                    <div class="rp-mcard-stat">
                        <span>Retur Layak</span>
                        <strong>{{ $retur > 0 ? '+' : '' }}{{ $formatQty($retur) }}</strong>
                    </div>
                    <div class="rp-mcard-stat">
                        <span>Opname</span>
                        <strong>{{ $opname > 0 ? '+' : '' }}{{ $formatQty($opname) }}</strong>
                    </div>
                    <div class="rp-mcard-stat is-accent">
                        <span>Akhir</span>
                        <strong>{{ $formatQty($item['saldo_akhir']) }}</strong>
                    </div>
                </div>
                <div class="rp-mcard-grid rp-mcard-grid--2">
                    <div class="rp-mcard-stat">
                        <span>HPP Unit</span>
                        <strong>{{ $formatMoney($item['hpp']) }}</strong>
                    </div>
                    <div class="rp-mcard-stat is-accent">
                        <span>Nilai Akhir</span>
                        <strong>{{ $formatMoney($item['nilai_stok']) }}</strong>
                    </div>
                </div>
            </article>
        @empty
            <div class="rp-empty">Tidak ada barang yang sesuai filter.</div>
        @endforelse
    </div>

    @if ($report['items'] instanceof \Illuminate\Pagination\LengthAwarePaginator)
        <div class="rp-pagination">{{ $report['items']->links() }}</div>
    @endif
</section>
