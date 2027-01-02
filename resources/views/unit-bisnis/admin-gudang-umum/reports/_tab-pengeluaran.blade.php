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
                    <th scope="col">Divisi Penerima</th>
                    <th scope="col" class="is-num">Qty Keluar</th>
                    <th scope="col" class="is-num">HPP</th>
                    <th scope="col" class="is-num">Total Nilai</th>
                </tr>
            </thead>
            <tbody>
                @forelse($report['items'] as $item)
                    <tr>
                        <td class="is-nowrap">{{ $item['tanggal'] }}</td>
                        <td>
                            <a href="{{ $item['url'] }}" class="gu-laporan-doc-link">{{ $item['nomor_pengeluaran'] }}</a>
                        </td>
                        <td>
                            <div class="gu-laporan-item-name">{{ $item['kode'] }} · {{ $item['nama'] }}</div>
                            <div class="gu-laporan-item-meta">{{ $item['satuan'] }} · {{ $item['kategori'] }}</div>
                        </td>
                        <td>
                            <div>{{ $item['divisi'] }}</div>
                            @if ($item['keterangan'] !== '')
                                <div class="gu-laporan-item-meta">{{ $item['keterangan'] }}</div>
                            @endif
                        </td>
                        <td class="{{ $numClass($item['qty']) }}">{{ $formatQty($item['qty']) }}</td>
                        <td class="{{ $numClass($item['hpp']) }}">{{ $formatMoney($item['hpp']) }}</td>
                        <td class="{{ $numClass($item['total_nilai']) }} is-strong">{{ $formatMoney($item['total_nilai']) }}</td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="7" class="gu-laporan-empty">Tidak ada data pengeluaran untuk periode ini.</td>
                    </tr>
                @endforelse
            </tbody>
            @if (count($report['items']) > 0)
                <tfoot>
                    <tr>
                        <td colspan="4">GRAND TOTAL</td>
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
                        {{ $item['tanggal'] }} · <a href="{{ $item['url'] }}" class="gu-laporan-doc-link">{{ $item['nomor_pengeluaran'] }}</a>
                    </div>
                </div>
            </div>
            <div class="gu-laporan-mcard-sub">Divisi: <strong>{{ $item['divisi'] }}</strong>@if ($item['keterangan'] !== '') · {{ $item['keterangan'] }}@endif</div>
            <div class="gu-laporan-mcard-grid gu-laporan-mcard-grid--2">
                <div class="gu-laporan-mcard-stat">
                    <span>Qty Keluar ({{ $item['satuan'] }})</span>
                    <strong>{{ $formatQty($item['qty']) }}</strong>
                </div>
                <div class="gu-laporan-mcard-stat is-accent">
                    <span>Total Nilai</span>
                    <strong>{{ $formatMoney($item['total_nilai']) }}</strong>
                </div>
            </div>
        </article>
    @empty
        <div class="gu-laporan-empty">Tidak ada data pengeluaran untuk periode ini.</div>
    @endforelse
</div>

@if ($report['items'] instanceof \Illuminate\Pagination\LengthAwarePaginator)
    <div class="gu-laporan-pagination">{{ $report['items']->links() }}</div>
@endif
