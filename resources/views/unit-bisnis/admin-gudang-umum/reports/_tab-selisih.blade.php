@php
    $opnameOffset = $report['opname_items'] instanceof \Illuminate\Pagination\LengthAwarePaginator
        ? ($report['opname_items']->firstItem() ?? 1)
        : 1;
    $damagedOffset = $report['damaged_items'] instanceof \Illuminate\Pagination\LengthAwarePaginator
        ? ($report['damaged_items']->firstItem() ?? 1)
        : 1;
@endphp

<div class="gu-laporan-section-head">
    <h3>A · Selisih Stok Opname</h3>
    <span>Perbandingan stok sistem vs fisik (hanya opname yang disetujui)</span>
</div>

<div class="laporan-desktop-table">
    <div class="laporan-table-scroll">
        <table class="laporan-data-table">
            <thead>
                <tr>
                    <th scope="col" class="is-index">No</th>
                    <th scope="col" class="is-code">Kode</th>
                    <th scope="col">Nama Barang</th>
                    <th scope="col">Kategori</th>
                    <th scope="col">Satuan</th>
                    <th scope="col" class="is-num">Sistem</th>
                    <th scope="col" class="is-num">Fisik</th>
                    <th scope="col" class="is-num">Selisih Qty</th>
                    <th scope="col" class="is-num">HPP</th>
                    <th scope="col" class="is-num">Selisih Nilai</th>
                    <th scope="col">Alasan / Catatan</th>
                </tr>
            </thead>
            <tbody>
                @forelse($report['opname_items'] as $item)
                    <tr>
                        <td class="is-index">{{ $opnameOffset + $loop->index }}</td>
                        <td class="is-code"><span class="gu-laporan-item-code">{{ $item['kode'] }}</span></td>
                        <td class="is-item-name">{{ $item['nama'] }}</td>
                        <td class="is-category">{{ $item['kategori'] ?? 'Umum' }}</td>
                        <td class="is-unit">{{ $item['satuan'] ?: '—' }}</td>
                        <td class="{{ $numClass($item['saldo_sistem']) }}">{{ $formatQty($item['saldo_sistem']) }}</td>
                        <td class="{{ $numClass($item['stok_fisik']) }}">{{ $formatQty($item['stok_fisik']) }}</td>
                        <td class="{{ $signedClass($item['selisih_qty']) }}">
                            {{ (float) $item['selisih_qty'] > 0 ? '+' : '' }}{{ $formatQty($item['selisih_qty']) }}
                        </td>
                        <td class="{{ $numClass($item['hpp']) }}">{{ $formatMoney($item['hpp']) }}</td>
                        <td class="{{ $numClass($item['selisih_nilai']) }} is-strong">
                            {{ $formatMoney($item['selisih_nilai']) }}
                        </td>
                        <td class="is-note">{{ $item['catatan'] ?: '—' }}</td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="11" class="gu-laporan-empty">Tidak ada selisih opname yang disetujui untuk periode ini.</td>
                    </tr>
                @endforelse
            </tbody>
            @if (count($report['opname_items']) > 0)
                <tfoot>
                    <tr>
                        <td colspan="7">TOTAL SELISIH OPNAME</td>
                        <td class="is-num">{{ (float) $report['totals']['difference_qty'] > 0 ? '+' : '' }}{{ $formatQty($report['totals']['difference_qty']) }}</td>
                        <td class="is-num is-zero">—</td>
                        <td class="is-num">{{ $formatMoney($report['totals']['difference_value']) }}</td>
                        <td></td>
                    </tr>
                </tfoot>
            @endif
        </table>
    </div>
</div>

<div class="laporan-mobile-list">
    @forelse($report['opname_items'] as $item)
        <article class="gu-laporan-mcard">
            <div class="gu-laporan-mcard-head">
                <div class="gu-laporan-mcard-identity">
                    <span class="gu-laporan-mcard-num">{{ $opnameOffset + $loop->index }}</span>
                    <div>
                        <div class="gu-laporan-mcard-title">
                            <span class="gu-laporan-item-code">{{ $item['kode'] }}</span>
                            <span>{{ $item['nama'] }}</span>
                        </div>
                        <div class="gu-laporan-mcard-sub">{{ $item['satuan'] ?: '—' }} · {{ $item['kategori'] ?? 'Umum' }}</div>
                    </div>
                </div>
            </div>
            <div class="gu-laporan-mcard-grid">
                <div class="gu-laporan-mcard-stat">
                    <span>Sistem</span>
                    <strong>{{ $formatQty($item['saldo_sistem']) }}</strong>
                </div>
                <div class="gu-laporan-mcard-stat">
                    <span>Fisik</span>
                    <strong>{{ $formatQty($item['stok_fisik']) }}</strong>
                </div>
                <div class="gu-laporan-mcard-stat is-accent">
                    <span>Selisih</span>
                    <strong>{{ (float) $item['selisih_qty'] > 0 ? '+' : '' }}{{ $formatQty($item['selisih_qty']) }}</strong>
                </div>
            </div>
            <div class="gu-laporan-mcard-grid gu-laporan-mcard-grid--2">
                <div class="gu-laporan-mcard-stat">
                    <span>HPP</span>
                    <strong>{{ $formatMoney($item['hpp']) }}</strong>
                </div>
                <div class="gu-laporan-mcard-stat is-accent">
                    <span>Selisih Nilai</span>
                    <strong>{{ $formatMoney($item['selisih_nilai']) }}</strong>
                </div>
            </div>
            @if (!empty($item['catatan']))
                <div class="gu-laporan-mcard-sub">{{ $item['catatan'] }}</div>
            @endif
        </article>
    @empty
        <div class="gu-laporan-empty">Tidak ada selisih opname yang disetujui untuk periode ini.</div>
    @endforelse
</div>

@if ($report['opname_items'] instanceof \Illuminate\Pagination\LengthAwarePaginator)
    <div class="gu-laporan-pagination">{{ $report['opname_items']->links() }}</div>
@endif

<div class="gu-laporan-section-head gu-laporan-section-head--spaced">
    <h3>B · Barang Rusak (Pengembalian Divisi)</h3>
    <span>Tidak menambah stok — dicatat sebagai nilai kerugian</span>
</div>

<div class="laporan-desktop-table">
    <div class="laporan-table-scroll">
        <table class="laporan-data-table">
            <thead>
                <tr>
                    <th scope="col" class="is-index">No</th>
                    <th scope="col">No. Retur</th>
                    <th scope="col">Divisi Pengembali</th>
                    <th scope="col" class="is-code">Kode</th>
                    <th scope="col">Nama Barang</th>
                    <th scope="col">Kategori</th>
                    <th scope="col">Satuan</th>
                    <th scope="col" class="is-num">Qty Rusak</th>
                    <th scope="col" class="is-num">HPP</th>
                    <th scope="col" class="is-num">Nilai Kerugian</th>
                    <th scope="col">Keterangan</th>
                </tr>
            </thead>
            <tbody>
                @forelse($report['damaged_items'] as $item)
                    <tr>
                        <td class="is-index">{{ $damagedOffset + $loop->index }}</td>
                        <td class="is-nowrap is-strong">{{ $item['document_number'] }}</td>
                        <td class="is-nowrap">{{ $item['source_name'] }}</td>
                        <td class="is-code"><span class="gu-laporan-item-code">{{ $item['kode'] }}</span></td>
                        <td class="is-item-name">{{ $item['nama'] }}</td>
                        <td class="is-category">{{ $item['kategori'] ?? 'Umum' }}</td>
                        <td class="is-unit">{{ $item['satuan'] ?: '—' }}</td>
                        <td class="{{ $numClass($item['damaged_qty']) }}">{{ $formatQty($item['damaged_qty']) }}</td>
                        <td class="{{ $numClass($item['hpp']) }}">{{ $formatMoney($item['hpp']) }}</td>
                        <td class="{{ $numClass($item['impact_value']) }} is-strong">{{ $formatMoney($item['impact_value']) }}</td>
                        <td class="is-note">{{ $item['note'] ?: '—' }}</td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="11" class="gu-laporan-empty">Tidak ada pengembalian barang rusak untuk periode ini.</td>
                    </tr>
                @endforelse
            </tbody>
            @if (count($report['damaged_items']) > 0)
                <tfoot>
                    <tr>
                        <td colspan="7">TOTAL BARANG RUSAK</td>
                        <td class="is-num">{{ $formatQty($report['totals']['damaged_qty']) }}</td>
                        <td class="is-num is-zero">—</td>
                        <td class="is-num">{{ $formatMoney($report['totals']['damaged_value']) }}</td>
                        <td></td>
                    </tr>
                </tfoot>
            @endif
        </table>
    </div>
</div>

<div class="laporan-mobile-list">
    @forelse($report['damaged_items'] as $item)
        <article class="gu-laporan-mcard">
            <div class="gu-laporan-mcard-head">
                <div class="gu-laporan-mcard-identity">
                    <span class="gu-laporan-mcard-num">{{ $damagedOffset + $loop->index }}</span>
                    <div>
                        <div class="gu-laporan-mcard-title">
                            <span class="gu-laporan-item-code">{{ $item['kode'] }}</span>
                            <span>{{ $item['nama'] }}</span>
                        </div>
                        <div class="gu-laporan-mcard-sub">{{ $item['satuan'] ?: '—' }} · {{ $item['kategori'] ?? 'Umum' }} · {{ $item['document_number'] }} · {{ $item['source_name'] }}</div>
                    </div>
                </div>
                <span class="gu-laporan-tag gu-laporan-tag--warn">Rusak</span>
            </div>
            <div class="gu-laporan-mcard-grid gu-laporan-mcard-grid--2">
                <div class="gu-laporan-mcard-stat">
                    <span>Qty Rusak ({{ $item['satuan'] }})</span>
                    <strong>{{ $formatQty($item['damaged_qty']) }}</strong>
                </div>
                <div class="gu-laporan-mcard-stat is-accent">
                    <span>Nilai Kerugian</span>
                    <strong>{{ $formatMoney($item['impact_value']) }}</strong>
                </div>
            </div>
            @if (!empty($item['note']))
                <div class="gu-laporan-mcard-sub">{{ $item['note'] }}</div>
            @endif
        </article>
    @empty
        <div class="gu-laporan-empty">Tidak ada pengembalian barang rusak untuk periode ini.</div>
    @endforelse
</div>

@if ($report['damaged_items'] instanceof \Illuminate\Pagination\LengthAwarePaginator)
    <div class="gu-laporan-pagination">{{ $report['damaged_items']->links() }}</div>
@endif
