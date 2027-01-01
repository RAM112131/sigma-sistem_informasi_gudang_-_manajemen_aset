@php
    $totals = $report['totals'] ?? [];
@endphp

<section class="rp-kpi-grid" aria-label="Ringkasan pembelian {{ $periodLabel }}">
    <article class="rp-kpi-card">
        <p class="rp-kpi-label">Dari Store</p>
        <p class="rp-kpi-value">{{ $formatMoney($totals['store_value'] ?? 0) }}</p>
        <p class="rp-kpi-foot">Kiriman Tamanhati Store</p>
    </article>
    <article class="rp-kpi-card">
        <p class="rp-kpi-label">Dari Supplier</p>
        <p class="rp-kpi-value">{{ $formatMoney($totals['supplier_value'] ?? 0) }}</p>
        <p class="rp-kpi-foot">Pembelian langsung</p>
    </article>
    <article class="rp-kpi-card rp-kpi-card--accent">
        <p class="rp-kpi-label">Total Pembelian / Masuk</p>
        <p class="rp-kpi-value">{{ $formatMoney($totals['total_value'] ?? 0) }}</p>
        <p class="rp-kpi-foot">{{ number_format((int) ($totals['total_docs'] ?? 0)) }} dokumen · Qty {{ $formatQty($totals['total_qty'] ?? 0) }}</p>
    </article>
</section>

<section class="rp-panel">
    <div class="rp-panel-head">
        <div>
            <h2 class="rp-panel-title">Pembelian / Barang Masuk ({{ $periodLabel }})</h2>
            <p class="rp-panel-desc">Daftar penerimaan selesai dari Store dan supplier sesuai PRD 8.10.</p>
        </div>
    </div>

    <div class="rp-table-wrap rp-desktop-table">
        <table class="rp-table">
            <thead>
                <tr>
                    <th>Tanggal</th>
                    <th>No. Dokumen</th>
                    <th>Barang</th>
                    <th>Sumber / Supplier</th>
                    <th>No. PO / Ref</th>
                    <th class="is-num">Qty Real</th>
                    <th class="is-num">Harga Unit</th>
                    <th class="is-num">Total Nilai</th>
                </tr>
            </thead>
            <tbody>
                @forelse($report['items'] as $item)
                    <tr>
                        <td class="is-nowrap">{{ $item['tanggal'] }}</td>
                        <td>
                            <a href="{{ $item['url'] }}" class="rp-doc-link">{{ $item['nomor_penerimaan'] }}</a>
                        </td>
                        <td>
                            <div class="rp-item-name">{{ $item['kode'] }} · {{ $item['nama'] }}</div>
                            <div class="rp-item-meta">{{ $item['satuan'] }}</div>
                        </td>
                        <td>
                            <div>{{ $item['source_name'] }}</div>
                            <span class="rp-tag {{ $item['is_store'] ? 'rp-tag--store' : 'rp-tag--supplier' }}">
                                {{ $item['is_store'] ? 'Store' : 'Supplier' }}
                            </span>
                        </td>
                        <td class="is-nowrap">{{ $item['nomor_po'] }}</td>
                        <td class="{{ $numClass($item['qty_real']) }}">
                            {{ $formatQty($item['qty_real']) }}
                            @if ((float) $item['qty_return'] > 0)
                                <div><span class="rp-tag rp-tag--warn">Retur {{ $formatQty($item['qty_return']) }}</span></div>
                            @endif
                        </td>
                        <td class="{{ $numClass($item['harga_unit']) }}">{{ $formatMoney($item['harga_unit']) }}</td>
                        <td class="{{ $numClass($item['total_nilai']) }} is-strong">{{ $formatMoney($item['total_nilai']) }}</td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="8" class="rp-empty">Belum ada pembelian / penerimaan selesai untuk filter ini.</td>
                    </tr>
                @endforelse
            </tbody>
            @if (count($report['items']) > 0)
                <tfoot>
                    <tr>
                        <td colspan="5">GRAND TOTAL</td>
                        <td class="is-num">{{ $formatQty($totals['total_qty'] ?? 0) }}</td>
                        <td class="is-num is-zero">—</td>
                        <td class="is-num">{{ $formatMoney($totals['total_value'] ?? 0) }}</td>
                    </tr>
                </tfoot>
            @endif
        </table>
    </div>

    <div class="rp-mobile-list">
        @forelse($report['items'] as $item)
            <article class="rp-mcard">
                <div class="rp-mcard-head">
                    <div>
                        <div class="rp-mcard-title">{{ $item['kode'] }} · {{ $item['nama'] }}</div>
                        <div class="rp-mcard-sub">
                            {{ $item['tanggal'] }} · <a href="{{ $item['url'] }}" class="rp-doc-link">{{ $item['nomor_penerimaan'] }}</a>
                        </div>
                    </div>
                    <span class="rp-tag {{ $item['is_store'] ? 'rp-tag--store' : 'rp-tag--supplier' }}">
                        {{ $item['is_store'] ? 'Store' : 'Supplier' }}
                    </span>
                </div>
                <p class="rp-mcard-note">{{ $item['source_name'] }}@if ($item['nomor_po'] !== '—') · PO: {{ $item['nomor_po'] }}@endif</p>
                <div class="rp-mcard-grid rp-mcard-grid--2">
                    <div class="rp-mcard-stat">
                        <span>Qty Real ({{ $item['satuan'] }})</span>
                        <strong>{{ $formatQty($item['qty_real']) }}</strong>
                    </div>
                    <div class="rp-mcard-stat is-accent">
                        <span>Total Nilai</span>
                        <strong>{{ $formatMoney($item['total_nilai']) }}</strong>
                    </div>
                </div>
            </article>
        @empty
            <div class="rp-empty">Belum ada pembelian / penerimaan selesai untuk filter ini.</div>
        @endforelse
    </div>

    @if ($report['items'] instanceof \Illuminate\Pagination\LengthAwarePaginator)
        <div class="rp-pagination">{{ $report['items']->links() }}</div>
    @endif
</section>
