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
                            <a href="{{ $item['url'] }}"
                                class="gu-laporan-doc-link">{{ $item['nomor_penerimaan'] }}</a>
                        </td>
                        <td>
                            <div class="gu-laporan-item-name">{{ $item['kode'] }} · {{ $item['nama'] }}</div>
                            <div class="gu-laporan-item-meta">{{ $item['satuan'] }}</div>
                        </td>
                        <td>
                            <div>{{ $item['source_name'] }}</div>
                            <span
                                class="gu-laporan-tag {{ $item['is_store'] ? 'gu-laporan-tag--store' : 'gu-laporan-tag--supplier' }}">
                                {{ $item['is_store'] ? 'Store' : 'Supplier' }}
                            </span>
                        </td>
                        <td class="is-nowrap">{{ $item['nomor_po'] }}</td>
                        <td class="{{ $numClass($item['qty_real']) }}">
                            {{ $formatQty($item['qty_real']) }}
                            @if ((float) $item['qty_return'] > 0)
                                <div><span class="gu-laporan-tag gu-laporan-tag--warn">Selisih
                                        {{ $formatQty($item['qty_return']) }}</span></div>
                            @endif
                        </td>
                        <td class="{{ $numClass($item['harga_unit']) }}">{{ $formatMoney($item['harga_unit']) }}</td>
                        <td class="{{ $numClass($item['total_nilai']) }} is-strong">
                            {{ $formatMoney($item['total_nilai']) }}</td>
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
        @php
            $pembelianTone = $item['is_store'] ? 'safe' : 'neutral';
            $pembelianSubtitle = implode(
                ' · ',
                array_filter(
                    [$item['kode'], $item['tanggal'], $item['nomor_penerimaan']],
                    static fn(mixed $value): bool => $value !== null && $value !== '',
                ),
            );
            $pembelianPayload = [
                'title' => (string) $item['nama'],
                'subtitle' => $pembelianSubtitle,
                'badge' => $item['is_store'] ? 'Store' : 'Supplier',
                'badgeTone' => $pembelianTone,
                'fields' => [
                    ['label' => 'Tanggal', 'value' => (string) $item['tanggal']],
                    ['label' => 'No. Penerimaan', 'value' => (string) $item['nomor_penerimaan']],
                    ['label' => 'Kode', 'value' => (string) $item['kode']],
                    ['label' => 'Nama Barang', 'value' => (string) $item['nama']],
                    ['label' => 'Satuan', 'value' => (string) ($item['satuan'] ?: '—')],
                    ['label' => 'Sumber / Supplier', 'value' => (string) $item['source_name']],
                    ['label' => 'Tipe Sumber', 'value' => $item['is_store'] ? 'Store' : 'Supplier'],
                    ['label' => 'No. Surat Jalan', 'value' => (string) $item['nomor_po']],
                    ['label' => 'Qty Real', 'value' => $formatQty($item['qty_real'])],
                    [
                        'label' => 'Selisih',
                        'value' => (float) $item['qty_return'] > 0 ? $formatQty($item['qty_return']) : '—',
                    ],
                    ['label' => 'Harga Unit', 'value' => $formatMoney($item['harga_unit'])],
                    ['label' => 'Total Nilai', 'value' => $formatMoney($item['total_nilai'])],
                ],
                'items' => [],
                'itemsTitle' => null,
                'url' => (string) $item['url'],
                'urlLabel' => 'Buka dokumen penerimaan',
            ];
        @endphp
        <button type="button" class="laporan-mobile-card gu-laporan-mcard"
            data-gu-laporan-detail="{{ json_encode($pembelianPayload) }}"
            aria-label="Lihat detail {{ $item['nama'] }}">
            <div class="laporan-mobile-card-head">
                <div class="laporan-mobile-card-copy">
                    <h3 class="laporan-mobile-card-title">{{ $item['nama'] }}</h3>
                    <span class="laporan-mobile-card-sub">{{ $pembelianSubtitle }}</span>
                </div>
                <span class="laporan-status-badge {{ $pembelianTone === 'neutral' ? 'is-neutral' : 'is-safe' }}">
                    {{ $item['is_store'] ? 'Store' : 'Supplier' }}
                </span>
            </div>
            <dl class="laporan-mobile-metrics">
                <div class="laporan-mobile-metric">
                    <dt>Qty Real</dt>
                    <dd>{{ $formatQty($item['qty_real']) }}</dd>
                </div>
                <div class="laporan-mobile-metric">
                    <dt>Harga Unit</dt>
                    <dd>{{ $formatMoney($item['harga_unit']) }}</dd>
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
            <strong>Tidak ada data penerimaan</strong>
            <p>Tidak ada data penerimaan untuk periode ini.</p>
        </div>
    @endforelse
</div>

@if ($report['items'] instanceof \Illuminate\Pagination\LengthAwarePaginator)
    <div class="gu-laporan-pagination">{{ $report['items']->links() }}</div>
@endif
