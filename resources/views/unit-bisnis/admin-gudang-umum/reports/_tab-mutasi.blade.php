@php
    $totals = $report['totals'] ?? [];
    $totalMasuk = (float) ($totals['masuk_store'] ?? 0) + (float) ($totals['masuk_beli_umum'] ?? 0);
    $totalKeluar = (float) ($totals['keluar_bersih'] ?? 0);
    $totalRetur = (float) ($totals['retur_layak'] ?? 0);
    $totalOpname = (float) ($totals['selisih_opname'] ?? 0);
    $rowOffset =
        $report['items'] instanceof \Illuminate\Pagination\LengthAwarePaginator
            ? $report['items']->firstItem() ?? 1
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
                        <td class="{{ $numClass($item['keluar_bersih']) }}">{{ $formatQty($item['keluar_bersih']) }}
                        </td>
                        <td class="{{ $signedClass($retur) }}">{{ $retur > 0 ? '+' : '' }}{{ $formatQty($retur) }}
                        </td>
                        <td class="{{ $numClass($item['saldo_akhir']) }} is-strong">
                            {{ $formatQty($item['saldo_akhir']) }}</td>
                        <td class="{{ $numClass($item['hpp']) }}">{{ $formatMoney($item['hpp']) }}</td>
                        <td class="{{ $numClass($item['nilai_stok']) }} is-strong">
                            {{ $formatMoney($item['nilai_stok']) }}</td>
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
            $masuk = (float) $item['masuk_store'] + (float) $item['masuk_beli_umum'];
            $retur = (float) $item['retur_layak'];
            $itemSubtitle = implode(
                ' · ',
                array_filter(
                    [$item['kode'], $item['kategori'] ?? 'Umum', $item['satuan'] ?: '—'],
                    static fn(mixed $value): bool => $value !== null && $value !== '',
                ),
            );
            $itemPayload = [
                'title' => (string) $item['nama'],
                'subtitle' => $itemSubtitle,
                'badge' => null,
                'badgeTone' => 'safe',
                'fields' => [
                    ['label' => 'Kode', 'value' => (string) $item['kode']],
                    ['label' => 'Nama Barang', 'value' => (string) $item['nama']],
                    ['label' => 'Kategori', 'value' => (string) ($item['kategori'] ?? 'Umum')],
                    ['label' => 'Satuan', 'value' => (string) ($item['satuan'] ?: '—')],
                    ['label' => 'Qty Awal', 'value' => $formatQty($item['saldo_awal'])],
                    ['label' => 'Qty Masuk', 'value' => $formatQty($masuk)],
                    ['label' => 'Qty Keluar', 'value' => $formatQty($item['keluar_bersih'])],
                    ['label' => 'Qty Kembali', 'value' => ($retur > 0 ? '+' : '') . $formatQty($retur)],
                    ['label' => 'Qty Akhir', 'value' => $formatQty($item['saldo_akhir'])],
                    ['label' => 'HPP', 'value' => $formatMoney($item['hpp'])],
                    ['label' => 'Nilai Akhir', 'value' => $formatMoney($item['nilai_stok'])],
                ],
                'items' => [],
                'itemsTitle' => null,
            ];
        @endphp
        <button type="button" class="laporan-mobile-card gu-laporan-mcard"
            data-gu-laporan-detail="{{ json_encode($itemPayload) }}" aria-label="Lihat detail {{ $item['nama'] }}">
            <div class="laporan-mobile-card-head">
                <div class="laporan-mobile-card-copy">
                    <h3 class="laporan-mobile-card-title">{{ $item['nama'] }}</h3>
                    <span class="laporan-mobile-card-sub">{{ $itemSubtitle }}</span>
                </div>
            </div>
            <dl class="laporan-mobile-metrics">
                <div class="laporan-mobile-metric">
                    <dt>Qty Awal</dt>
                    <dd>{{ $formatQty($item['saldo_awal']) }}</dd>
                </div>
                <div class="laporan-mobile-metric">
                    <dt>Qty Akhir</dt>
                    <dd>{{ $formatQty($item['saldo_akhir']) }}</dd>
                </div>
                <div class="laporan-mobile-metric">
                    <dt>Nilai Akhir</dt>
                    <dd>{{ $formatMoney($item['nilai_stok']) }}</dd>
                </div>
            </dl>
            <span class="laporan-mobile-card-foot">
                <span>Ketuk untuk detail lengkap</span>
                <span aria-hidden="true">&rsaquo;</span>
            </span>
        </button>
    @empty
        <div class="laporan-mobile-empty">
            <strong>Tidak ada data persediaan</strong>
            <p>Belum ada data persediaan untuk periode ini.</p>
        </div>
    @endforelse
</div>

@if ($report['items'] instanceof \Illuminate\Pagination\LengthAwarePaginator)
    <div class="gu-laporan-pagination">{{ $report['items']->links() }}</div>
@endif
