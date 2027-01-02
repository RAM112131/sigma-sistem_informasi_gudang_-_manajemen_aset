@php
    $totals = $report['totals'] ?? [];
    $totalMasuk = (float) ($totals['masuk_store'] ?? 0) + (float) ($totals['masuk_beli_umum'] ?? 0);
    $totalKeluar = (float) ($totals['keluar_bersih'] ?? 0);
    $totalRetur = (float) ($totals['retur_layak'] ?? 0);
    $totalOpname = (float) ($totals['selisih_opname'] ?? 0);
    $rowOffset = $report['items'] instanceof \Illuminate\Pagination\LengthAwarePaginator
        ? ($report['items']->firstItem() ?? 1)
        : 1;
@endphp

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
                    <th scope="col" class="is-num">Qty Awal</th>
                    <th scope="col" class="is-num">Qty Masuk</th>
                    <th scope="col" class="is-num">Qty Keluar</th>
                    <th scope="col" class="is-num">Qty Kembali</th>
                    <th scope="col" class="is-num">Qty Akhir</th>
                    <th scope="col" class="is-num">HPP</th>
                    <th scope="col" class="is-num">Nilai Akhir</th>
                </tr>
            </thead>
            <tbody>
                @forelse($report['items'] as $item)
                    @php
                        $rowNumber = $rowOffset + $loop->index;
                        $masuk = (float) $item['masuk_store'] + (float) $item['masuk_beli_umum'];
                        $retur = (float) $item['retur_layak'];
                        $opname = (float) $item['selisih_opname'];
                    @endphp
                    <tr>
                        <td class="is-index">{{ $rowNumber }}</td>
                        <td class="is-code"><span class="gu-laporan-item-code">{{ $item['kode'] }}</span></td>
                        <td class="is-item-name">{{ $item['nama'] }}</td>
                        <td class="is-category">{{ $item['kategori'] ?? 'Umum' }}</td>
                        <td class="is-unit">{{ $item['satuan'] ?: '—' }}</td>
                        <td class="{{ $numClass($item['saldo_awal']) }}">{{ $formatQty($item['saldo_awal']) }}</td>
                        <td class="{{ $numClass($masuk) }}">{{ $formatQty($masuk) }}</td>
                        <td class="{{ $numClass($item['keluar_bersih']) }}">{{ $formatQty($item['keluar_bersih']) }}</td>
                        <td class="{{ $signedClass($retur) }}">{{ $retur > 0 ? '+' : '' }}{{ $formatQty($retur) }}</td>
                        <td class="{{ $numClass($item['saldo_akhir']) }} is-strong">{{ $formatQty($item['saldo_akhir']) }}</td>
                        <td class="{{ $numClass($item['hpp']) }}">{{ $formatMoney($item['hpp']) }}</td>
                        <td class="{{ $numClass($item['nilai_stok']) }} is-strong">{{ $formatMoney($item['nilai_stok']) }}</td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="12" class="gu-laporan-empty">Tidak ada data persediaan untuk periode ini.</td>
                    </tr>
                @endforelse
            </tbody>
            @if (count($report['items']) > 0)
                <tfoot>
                    <tr>
                        <td colspan="5">GRAND TOTAL</td>
                        <td class="is-num">{{ $formatQty($totals['saldo_awal'] ?? 0) }}</td>
                        <td class="is-num">{{ $formatQty($totalMasuk) }}</td>
                        <td class="is-num">{{ $formatQty($totalKeluar) }}</td>
                        <td class="is-num">{{ $totalRetur > 0 ? '+' : '' }}{{ $formatQty($totalRetur) }}</td>
                        <td class="is-num">{{ $formatQty($totals['saldo_akhir'] ?? 0) }}</td>
                        <td class="is-num is-zero">—</td>
                        <td class="is-num">{{ $formatMoney($totals['nilai_stok'] ?? 0) }}</td>
                    </tr>
                </tfoot>
            @endif
        </table>
    </div>
</div>

<div class="laporan-mobile-list">
    @forelse($report['items'] as $item)
        @php
            $rowNumber = $rowOffset + $loop->index;
            $masuk = (float) $item['masuk_store'] + (float) $item['masuk_beli_umum'];
            $retur = (float) $item['retur_layak'];
            $opname = (float) $item['selisih_opname'];
        @endphp
        <article class="gu-laporan-mcard">
            <div class="gu-laporan-mcard-head">
                <div class="gu-laporan-mcard-identity">
                    <span class="gu-laporan-mcard-num">{{ $rowNumber }}</span>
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
                    <span>Qty Awal</span>
                    <strong>{{ $formatQty($item['saldo_awal']) }}</strong>
                </div>
                <div class="gu-laporan-mcard-stat">
                    <span>Qty Masuk</span>
                    <strong>{{ $formatQty($masuk) }}</strong>
                </div>
                <div class="gu-laporan-mcard-stat">
                    <span>Qty Keluar</span>
                    <strong>{{ $formatQty($item['keluar_bersih']) }}</strong>
                </div>
                <div class="gu-laporan-mcard-stat">
                    <span>Qty Kembali</span>
                    <strong>{{ $retur > 0 ? '+' : '' }}{{ $formatQty($retur) }}</strong>
                </div>
                <div class="gu-laporan-mcard-stat is-accent">
                    <span>Qty Akhir</span>
                    <strong>{{ $formatQty($item['saldo_akhir']) }}</strong>
                </div>
            </div>
            <div class="gu-laporan-mcard-grid gu-laporan-mcard-grid--2">
                <div class="gu-laporan-mcard-stat">
                    <span>HPP</span>
                    <strong>{{ $formatMoney($item['hpp']) }}</strong>
                </div>
                <div class="gu-laporan-mcard-stat is-accent">
                    <span>Nilai Akhir</span>
                    <strong>{{ $formatMoney($item['nilai_stok']) }}</strong>
                </div>
            </div>
        </article>
    @empty
        <div class="gu-laporan-empty">Tidak ada data persediaan untuk periode ini.</div>
    @endforelse
</div>

@if ($report['items'] instanceof \Illuminate\Pagination\LengthAwarePaginator)
    <div class="gu-laporan-pagination">{{ $report['items']->links() }}</div>
@endif
