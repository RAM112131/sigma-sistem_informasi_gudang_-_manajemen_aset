@php
    $opnameOffset =
        $report['opname_items'] instanceof \Illuminate\Pagination\LengthAwarePaginator
            ? $report['opname_items']->firstItem() ?? 1
            : 1;
@endphp

<div class="gu-laporan-section-head">
    <h3>Laporan Stok Opname</h3>
    <span>Perbandingan stok sistem (terkunci) vs hitung fisik, hasil selisih (Kurang / Lebih / Sesuai), dan status
        persetujuan</span>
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
                    <th scope="col" class="is-num">Qty Sistem</th>
                    <th scope="col" class="is-num">Qty Fisik</th>
                    <th scope="col" class="is-num">Selisih</th>
                    <th scope="col" class="is-num">Nilai Selisih</th>
                    <th scope="col">Catatan</th>
                    <th scope="col">Status</th>
                </tr>
            </thead>
            <tbody>
                @forelse($report['opname_items'] as $item)
                    @php
                        $hasil =
                            $item['hasil'] ??
                            ((float) $item['selisih_qty'] < 0
                                ? 'Kurang'
                                : ((float) $item['selisih_qty'] > 0
                                    ? 'Lebih'
                                    : 'Sesuai'));
                    @endphp
                    <tr>
                        <td class="is-index">{{ $opnameOffset + $loop->index }}</td>
                        <td class="is-code"><span class="gu-laporan-item-code">{{ $item['kode'] }}</span></td>
                        <td class="is-item-name">{{ $item['nama'] }}</td>
                        <td class="is-category">{{ $item['kategori'] ?? 'Umum' }}</td>
                        <td class="is-unit">{{ $item['satuan'] ?: '—' }}</td>
                        <td class="{{ $numClass($item['saldo_sistem']) }}">{{ $formatQty($item['saldo_sistem']) }}</td>
                        <td
                            class="{{ $item['stok_fisik'] === null ? 'is-num is-zero' : $numClass($item['stok_fisik']) }}">
                            {{ $item['stok_fisik'] === null ? '—' : $formatQty($item['stok_fisik']) }}
                        </td>
                        <td class="{{ $signedClass($item['selisih_qty']) }}">
                            {{ (float) $item['selisih_qty'] > 0 ? '+' : '' }}{{ $formatQty($item['selisih_qty']) }}
                        </td>
                        <td class="{{ $numClass($item['selisih_nilai']) }} is-strong">
                            {{ $formatMoney($item['selisih_nilai']) }}
                        </td>
                        <td class="is-note">{{ $item['catatan'] ?: '—' }}</td>
                        <td class="is-nowrap">
                            <span
                                class="gu-laporan-tag {{ $hasil === 'Sesuai' ? 'gu-laporan-tag--store' : ($hasil === 'Kurang' ? 'gu-laporan-tag--warn' : 'gu-laporan-tag--supplier') }}">
                                {{ $hasil }}
                            </span>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="11" class="gu-laporan-empty">Belum ada hasil stok opname yang disetujui untuk
                            periode ini.</td>
                    </tr>
                @endforelse
            </tbody>
            @if (count($report['opname_items']) > 0)
                <tfoot>
                    <tr>
                        <td colspan="7">TOTAL SELISIH OPNAME</td>
                        <td class="is-num">
                            {{ (float) $report['totals']['difference_qty'] > 0 ? '+' : '' }}{{ $formatQty($report['totals']['difference_qty']) }}
                        </td>
                        <td class="is-num">{{ $formatMoney($report['totals']['difference_value']) }}</td>
                        <td colspan="2"></td>
                    </tr>
                </tfoot>
            @endif
        </table>
    </div>
</div>

<div class="laporan-mobile-list">
    @forelse($report['opname_items'] as $item)
        @php
            $hasil =
                $item['hasil'] ??
                ((float) $item['selisih_qty'] < 0 ? 'Kurang' : ((float) $item['selisih_qty'] > 0 ? 'Lebih' : 'Sesuai'));
            $hasilTone = match ($hasil) {
                'Sesuai' => 'safe',
                'Kurang' => 'warn',
                default => 'neutral',
            };
            $selisihLabel = ((float) $item['selisih_qty'] > 0 ? '+' : '') . $formatQty($item['selisih_qty']);
            $selisihSubtitle = implode(
                ' · ',
                array_filter(
                    [
                        $item['kode'],
                        $item['document_number'] ?? null,
                        $item['satuan'] ?: '—',
                        $item['kategori'] ?? 'Umum',
                    ],
                    static fn(mixed $value): bool => $value !== null && $value !== '',
                ),
            );
            $selisihPayload = [
                'title' => (string) $item['nama'],
                'subtitle' => $selisihSubtitle,
                'badge' => (string) $hasil,
                'badgeTone' => $hasilTone,
                'fields' => [
                    ['label' => 'Kode', 'value' => (string) $item['kode']],
                    ['label' => 'Nama Barang', 'value' => (string) $item['nama']],
                    ['label' => 'Kategori', 'value' => (string) ($item['kategori'] ?? 'Umum')],
                    ['label' => 'Satuan', 'value' => (string) ($item['satuan'] ?: '—')],
                    ['label' => 'No. Dokumen', 'value' => (string) ($item['document_number'] ?? '—')],
                    ['label' => 'Qty Sistem', 'value' => $formatQty($item['saldo_sistem'])],
                    [
                        'label' => 'Qty Fisik',
                        'value' => $item['stok_fisik'] === null ? '—' : $formatQty($item['stok_fisik']),
                    ],
                    ['label' => 'Selisih', 'value' => $selisihLabel],
                    ['label' => 'Nilai Selisih', 'value' => $formatMoney($item['selisih_nilai'])],
                    ['label' => 'Status Persetujuan', 'value' => (string) ($item['status_label'] ?? 'Disetujui')],
                    ['label' => 'Catatan', 'value' => !empty($item['catatan']) ? (string) $item['catatan'] : '—'],
                ],
                'items' => [],
                'itemsTitle' => null,
            ];
        @endphp
        <button type="button" class="laporan-mobile-card gu-laporan-mcard"
            data-gu-laporan-detail="{{ json_encode($selisihPayload) }}" aria-label="Lihat detail {{ $item['nama'] }}">
            <div class="laporan-mobile-card-head">
                <div class="laporan-mobile-card-copy">
                    <h3 class="laporan-mobile-card-title">{{ $item['nama'] }}</h3>
                    <span class="laporan-mobile-card-sub">{{ $selisihSubtitle }}</span>
                </div>
                <span
                    class="laporan-status-badge {{ $hasilTone === 'warn' ? 'is-restock' : ($hasilTone === 'neutral' ? 'is-neutral' : 'is-safe') }}">
                    {{ $hasil }}
                </span>
            </div>
            <dl class="laporan-mobile-metrics">
                <div class="laporan-mobile-metric">
                    <dt>Qty Sistem</dt>
                    <dd>{{ $formatQty($item['saldo_sistem']) }}</dd>
                </div>
                <div class="laporan-mobile-metric">
                    <dt>Qty Fisik</dt>
                    <dd>{{ $item['stok_fisik'] === null ? '—' : $formatQty($item['stok_fisik']) }}</dd>
                </div>
                <div class="laporan-mobile-metric">
                    <dt>Selisih</dt>
                    <dd>{{ $selisihLabel }}</dd>
                </div>
            </dl>
            <span class="laporan-mobile-card-foot">
                <span>Ketuk untuk detail lengkap</span>
                <span aria-hidden="true">&rsaquo;</span>
            </span>
        </button>
    @empty
        <div class="laporan-mobile-empty">
            <strong>Tidak ada selisih opname</strong>
            <p>Tidak ada selisih opname yang disetujui untuk periode ini.</p>
        </div>
    @endforelse
</div>

@if ($report['opname_items'] instanceof \Illuminate\Pagination\LengthAwarePaginator)
    <div class="gu-laporan-pagination">{{ $report['opname_items']->links() }}</div>
@endif
