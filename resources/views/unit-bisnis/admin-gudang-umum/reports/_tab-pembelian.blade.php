@php
    $totals = $report['totals'] ?? [];
@endphp

<div class="laporan-desktop-table">
    <div class="laporan-table-scroll">
        <table class="laporan-data-table">
            <thead>
                <tr>
                    <th scope="col">Tanggal</th>
                    <th scope="col">No. Dokumen</th>
                    <th scope="col">Barang</th>
                    <th scope="col">Sumber / Supplier</th>
                    <th scope="col">No. Surat Jalan</th>
                    <th scope="col" class="is-num">Qty Real</th>
                    <th scope="col" class="is-num">Harga Unit</th>
                    <th scope="col" class="is-num">Total Nilai</th>
                </tr>
            </thead>
            <tbody>
                @forelse($report['items'] as $item)
                    <tr>
                        <td class="is-nowrap">{{ $item['tanggal'] }}</td>
                        <td>
                            <a href="{{ $item['url'] }}" class="gu-laporan-doc-link">{{ $item['nomor_penerimaan'] }}</a>
                        </td>
                        <td>
                            <div class="gu-laporan-item-name">{{ $item['kode'] }} · {{ $item['nama'] }}</div>
                            <div class="gu-laporan-item-meta">{{ $item['satuan'] }}</div>
                        </td>
                        <td>
                            <div>{{ $item['source_name'] }}</div>
                            <span class="gu-laporan-tag {{ $item['is_store'] ? 'gu-laporan-tag--store' : 'gu-laporan-tag--supplier' }}">
                                {{ $item['is_store'] ? 'Store' : 'Supplier' }}
                            </span>
                        </td>
                        <td class="is-nowrap">{{ $item['nomor_po'] }}</td>
                        <td class="{{ $numClass($item['qty_real']) }}">
                            {{ $formatQty($item['qty_real']) }}
                            @if ((float) $item['qty_return'] > 0)
                                <div><span class="gu-laporan-tag gu-laporan-tag--warn">Selisih {{ $formatQty($item['qty_return']) }}</span></div>
                            @endif
                        </td>
                        <td class="{{ $numClass($item['harga_unit']) }}">{{ $formatMoney($item['harga_unit']) }}</td>
                        <td class="{{ $numClass($item['total_nilai']) }} is-strong">{{ $formatMoney($item['total_nilai']) }}</td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="8" class="gu-laporan-empty">Tidak ada data penerimaan untuk periode ini.</td>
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
</div>

<div class="laporan-mobile-list">
    @forelse($report['items'] as $item)
        <article class="gu-laporan-mcard">
            <div class="gu-laporan-mcard-head">
                <div>
                    <div class="gu-laporan-mcard-title">{{ $item['kode'] }} · {{ $item['nama'] }}</div>
                    <div class="gu-laporan-mcard-sub">
                        {{ $item['tanggal'] }} · <a href="{{ $item['url'] }}" class="gu-laporan-doc-link">{{ $item['nomor_penerimaan'] }}</a>
                    </div>
                </div>
                <span class="gu-laporan-tag {{ $item['is_store'] ? 'gu-laporan-tag--store' : 'gu-laporan-tag--supplier' }}">
                    {{ $item['is_store'] ? 'Store' : 'Supplier' }}
                </span>
            </div>
            <div class="gu-laporan-mcard-sub">{{ $item['source_name'] }}@if ($item['nomor_po'] !== '—') · PO: {{ $item['nomor_po'] }}@endif</div>
            <div class="gu-laporan-mcard-grid gu-laporan-mcard-grid--2">
                <div class="gu-laporan-mcard-stat">
                    <span>Qty Real ({{ $item['satuan'] }})</span>
                    <strong>{{ $formatQty($item['qty_real']) }}</strong>
                </div>
                <div class="gu-laporan-mcard-stat is-accent">
                    <span>Total Nilai</span>
                    <strong>{{ $formatMoney($item['total_nilai']) }}</strong>
                </div>
            </div>
        </article>
    @empty
        <div class="gu-laporan-empty">Tidak ada data penerimaan untuk periode ini.</div>
    @endforelse
</div>

@if ($report['items'] instanceof \Illuminate\Pagination\LengthAwarePaginator)
    <div class="gu-laporan-pagination">{{ $report['items']->links() }}</div>
@endif
