<section class="rp-main">
    <div class="rp-kpi-grid">
        <article class="rp-kpi-card rp-kpi-card--warn">
            <p class="rp-kpi-label">Dampak Selisih Opname</p>
            <p class="rp-kpi-value">{{ $formatMoney($report['totals']['difference_value']) }}</p>
            <p class="rp-kpi-foot">Selisih qty: {{ $formatQty($report['totals']['difference_qty']) }}</p>
        </article>
        <article class="rp-kpi-card">
            <p class="rp-kpi-label">Pengembalian Barang Rusak</p>
            <p class="rp-kpi-value">
                Qty {{ $formatQty($report['totals']['damaged_qty']) }} · {{ $formatMoney($report['totals']['damaged_value']) }}
            </p>
            <p class="rp-kpi-foot">Riwayat saja — tidak menambah stok dan tidak mengurangi pemakaian divisi.</p>
        </article>
    </div>

    <div class="rp-panel">
        <div class="rp-panel-head">
            <div>
                <h2 class="rp-panel-title">A · Selisih Stok Opname</h2>
                <p class="rp-panel-desc">Hanya opname yang sudah diterapkan dengan stok fisik berbeda dari sistem.</p>
            </div>
        </div>
        <div class="rp-table-wrap">
            <table class="rp-table">
                <thead>
                    <tr>
                        <th>Barang</th>
                        <th>Satuan</th>
                        <th class="is-num">Stok Sistem</th>
                        <th class="is-num">Stok Fisik</th>
                        <th class="is-num">Selisih Qty</th>
                        <th class="is-num">HPP</th>
                        <th class="is-num">Selisih Nilai</th>
                        <th>Catatan</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($report['opname_items'] as $item)
                        <tr>
                            <td>
                                <div class="rp-item-name">{{ $item['kode'] }} · {{ $item['nama'] }}</div>
                            </td>
                            <td class="is-zero">{{ $item['satuan'] }}</td>
                            <td class="{{ $numClass($item['saldo_sistem']) }}">{{ $formatQty($item['saldo_sistem']) }}</td>
                            <td class="{{ $numClass($item['stok_fisik']) }}">{{ $formatQty($item['stok_fisik']) }}</td>
                            <td class="is-num {{ $item['selisih_qty'] < 0 ? 'is-neg' : 'is-pos' }}">
                                {{ $formatQty($item['selisih_qty']) }}
                            </td>
                            <td class="{{ $numClass($item['hpp']) }}">{{ $formatMoney($item['hpp']) }}</td>
                            <td class="{{ $numClass($item['selisih_nilai']) }} is-strong">
                                {{ $formatMoney($item['selisih_nilai']) }}
                            </td>
                            <td class="is-note">{{ $item['catatan'] ?: '—' }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="8" class="rp-empty">Tidak ada selisih opname yang sudah diterapkan.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if ($report['opname_items'] instanceof \Illuminate\Pagination\LengthAwarePaginator)
            <div class="rp-pagination">{{ $report['opname_items']->links() }}</div>
        @endif
    </div>

    <div class="rp-panel">
        <div class="rp-panel-head">
            <div>
                <h2 class="rp-panel-title">B · Pengembalian Barang Rusak</h2>
                <p class="rp-panel-desc">Catatan barang berstatus Rusak dari Pengembalian Barang divisi.</p>
            </div>
        </div>
        <div class="rp-table-wrap">
            <table class="rp-table">
                <thead>
                    <tr>
                        <th>No. Retur</th>
                        <th>Divisi Pengembali</th>
                        <th>Barang</th>
                        <th class="is-num">Qty Rusak</th>
                        <th class="is-num">HPP Satuan</th>
                        <th class="is-num">Nilai Dampak</th>
                        <th>Status</th>
                        <th>Keterangan</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($report['damaged_items'] as $item)
                        <tr>
                            <td class="is-strong">{{ $item['document_number'] }}</td>
                            <td>{{ $item['source_name'] }}</td>
                            <td>
                                <div class="rp-item-name">{{ $item['kode'] }} · {{ $item['nama'] }}</div>
                            </td>
                            <td class="{{ $numClass($item['damaged_qty']) }}">
                                {{ $formatQty($item['damaged_qty']) }} {{ $item['satuan'] }}
                            </td>
                            <td class="{{ $numClass($item['hpp']) }}">{{ $formatMoney($item['hpp']) }}</td>
                            <td class="{{ $numClass($item['impact_value']) }} is-strong">
                                {{ $formatMoney($item['impact_value']) }}
                            </td>
                            <td>
                                <span class="rp-status-pill rp-status-pill--warn">{{ $item['handling_status'] }}</span>
                                <span class="rp-status-sub">Riwayat saja</span>
                            </td>
                            <td class="is-note">{{ $item['note'] ?: '—' }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="8" class="rp-empty">Tidak ada pengembalian barang rusak pada periode ini.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if ($report['damaged_items'] instanceof \Illuminate\Pagination\LengthAwarePaginator)
            <div class="rp-pagination">{{ $report['damaged_items']->links() }}</div>
        @endif
    </div>
</section>
