@php
    $totals = $report['totals'] ?? [];
@endphp

<section class="rp-kpi-grid" aria-label="Ringkasan pengeluaran {{ $periodLabel }}">
    <article class="rp-kpi-card">
        <p class="rp-kpi-label">Total Qty Keluar</p>
        <p class="rp-kpi-value">{{ $formatQty($totals['total_qty'] ?? 0) }}</p>
        <p class="rp-kpi-foot">{{ number_format((int) ($totals['total_docs'] ?? 0)) }} dokumen selesai</p>
    </article>
    <article class="rp-kpi-card">
        <p class="rp-kpi-label">Divisi Penerima</p>
        <p class="rp-kpi-value">{{ number_format((int) ($totals['total_divisions'] ?? 0)) }}</p>
        <p class="rp-kpi-foot">Divisi aktif menerima barang</p>
    </article>
    <article class="rp-kpi-card rp-kpi-card--accent">
        <p class="rp-kpi-label">Total Nilai Keluar</p>
        <p class="rp-kpi-value">{{ $formatMoney($totals['total_value'] ?? 0) }}</p>
        <p class="rp-kpi-foot">Berdasarkan HPP saat transaksi</p>
    </article>
</section>

<section class="rp-panel">
    <div class="rp-panel-head">
        <div>
            <h2 class="rp-panel-title">Pengeluaran / Barang Keluar ({{ $periodLabel }})</h2>
            <p class="rp-panel-desc">Daftar pengeluaran selesai per divisi sesuai PRD 8.10.</p>
        </div>
    </div>

    <div class="rp-table-wrap rp-desktop-table">
        <table class="rp-table">
            <thead>
                <tr>
                    <th>Tanggal</th>
                    <th>No. Dokumen</th>
                    <th>Barang</th>
                    <th>Divisi Penerima</th>
                    <th class="is-num">Qty Keluar</th>
                    <th class="is-num">HPP</th>
                    <th class="is-num">Total Nilai</th>
                </tr>
            </thead>
            <tbody>
                @forelse($report['items'] as $item)
                    <tr>
                        <td class="is-nowrap">{{ $item['tanggal'] }}</td>
                        <td>
                            <a href="{{ $item['url'] }}" class="rp-doc-link">{{ $item['nomor_pengeluaran'] }}</a>
                        </td>
                        <td>
                            <div class="rp-item-name">{{ $item['kode'] }} · {{ $item['nama'] }}</div>
                            <div class="rp-item-meta">{{ $item['satuan'] }} · {{ $item['kategori'] }}</div>
                        </td>
                        <td>
                            <div>{{ $item['divisi'] }}</div>
                            @if ($item['keterangan'] !== '')
                                <div class="rp-item-meta">{{ $item['keterangan'] }}</div>
                            @endif
                        </td>
                        <td class="{{ $numClass($item['qty']) }}">{{ $formatQty($item['qty']) }}</td>
                        <td class="{{ $numClass($item['hpp']) }}">{{ $formatMoney($item['hpp']) }}</td>
                        <td class="{{ $numClass($item['total_nilai']) }} is-strong">{{ $formatMoney($item['total_nilai']) }}</td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="7" class="rp-empty">Belum ada pengeluaran selesai untuk filter ini.</td>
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

    <div class="rp-mobile-list">
        @forelse($report['items'] as $item)
            <article class="rp-mcard">
                <div class="rp-mcard-head">
                    <div>
                        <div class="rp-mcard-title">{{ $item['kode'] }} · {{ $item['nama'] }}</div>
                        <div class="rp-mcard-sub">
                            {{ $item['tanggal'] }} · <a href="{{ $item['url'] }}" class="rp-doc-link">{{ $item['nomor_pengeluaran'] }}</a>
                        </div>
                    </div>
                </div>
                <p class="rp-mcard-note">Divisi: <strong>{{ $item['divisi'] }}</strong>@if ($item['keterangan'] !== '') · {{ $item['keterangan'] }}@endif</p>
                <div class="rp-mcard-grid rp-mcard-grid--2">
                    <div class="rp-mcard-stat">
                        <span>Qty Keluar ({{ $item['satuan'] }})</span>
                        <strong>{{ $formatQty($item['qty']) }}</strong>
                    </div>
                    <div class="rp-mcard-stat is-accent">
                        <span>Total Nilai</span>
                        <strong>{{ $formatMoney($item['total_nilai']) }}</strong>
                    </div>
                </div>
            </article>
        @empty
            <div class="rp-empty">Belum ada pengeluaran selesai untuk filter ini.</div>
        @endforelse
    </div>

    @if ($report['items'] instanceof \Illuminate\Pagination\LengthAwarePaginator)
        <div class="rp-pagination">{{ $report['items']->links() }}</div>
    @endif
</section>
