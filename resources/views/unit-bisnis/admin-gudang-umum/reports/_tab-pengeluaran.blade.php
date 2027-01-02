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
                            <a href="{{ $item['url'] }}"
                                class="gu-laporan-doc-link">{{ $item['nomor_pengeluaran'] }}</a>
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
                        <td class="{{ $numClass($item['total_nilai']) }} is-strong">
                            {{ $formatMoney($item['total_nilai']) }}</td>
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
        @php
            $pengeluaranSubtitle = implode(
                ' · ',
                array_filter(
                    [$item['kode'], $item['tanggal'], $item['nomor_pengeluaran']],
                    static fn(mixed $value): bool => $value !== null && $value !== '',
                ),
            );
            $pengeluaranPayload = [
                'title' => (string) $item['nama'],
                'subtitle' => $pengeluaranSubtitle,
                'badge' => null,
                'badgeTone' => 'safe',
                'fields' => [
                    ['label' => 'Tanggal', 'value' => (string) $item['tanggal']],
                    ['label' => 'No. Pengeluaran', 'value' => (string) $item['nomor_pengeluaran']],
                    ['label' => 'Kode', 'value' => (string) $item['kode']],
                    ['label' => 'Nama Barang', 'value' => (string) $item['nama']],
                    ['label' => 'Kategori', 'value' => (string) $item['kategori']],
                    ['label' => 'Satuan', 'value' => (string) ($item['satuan'] ?: '—')],
                    ['label' => 'Divisi Penerima', 'value' => (string) $item['divisi']],
                    [
                        'label' => 'Keterangan',
                        'value' => $item['keterangan'] !== '' ? (string) $item['keterangan'] : '—',
                    ],
                    ['label' => 'Qty Keluar', 'value' => $formatQty($item['qty'])],
                    ['label' => 'HPP', 'value' => $formatMoney($item['hpp'])],
                    ['label' => 'Total Nilai', 'value' => $formatMoney($item['total_nilai'])],
                ],
                'items' => [],
                'itemsTitle' => null,
                'url' => (string) $item['url'],
                'urlLabel' => 'Buka dokumen pengeluaran',
            ];
        @endphp
        <button type="button" class="laporan-mobile-card gu-laporan-mcard"
            data-gu-laporan-detail="{{ json_encode($pengeluaranPayload) }}"
            aria-label="Lihat detail {{ $item['nama'] }}">
            <div class="laporan-mobile-card-head">
                <div class="laporan-mobile-card-copy">
                    <h3 class="laporan-mobile-card-title">{{ $item['nama'] }}</h3>
                    <span class="laporan-mobile-card-sub">{{ $pengeluaranSubtitle }}</span>
                </div>
            </div>
            <dl class="laporan-mobile-metrics">
                <div class="laporan-mobile-metric">
                    <dt>Qty Keluar</dt>
                    <dd>{{ $formatQty($item['qty']) }}</dd>
                </div>
                <div class="laporan-mobile-metric">
                    <dt>HPP</dt>
                    <dd>{{ $formatMoney($item['hpp']) }}</dd>
                </div>
                <div class="laporan-mobile-metric">
                    <dt>Total Nilai</dt>
                    <dd>{{ $formatMoney($item['total_nilai']) }}</dd>
                </div>
            </dl>
            <span class="laporan-mobile-card-foot">
                <span>Ketuk untuk detail lengkap</span>
                <span aria-hidden="true">&rsaquo;</span>
            </span>
        </button>
    @empty
        <div class="laporan-mobile-empty">
            <strong>Tidak ada data pengeluaran</strong>
            <p>Tidak ada data pengeluaran untuk periode ini.</p>
        </div>
    @endforelse
</div>

@if ($report['items'] instanceof \Illuminate\Pagination\LengthAwarePaginator)
    <div class="gu-laporan-pagination">{{ $report['items']->links() }}</div>
@endif
