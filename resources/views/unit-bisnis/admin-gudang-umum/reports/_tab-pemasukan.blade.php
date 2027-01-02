@php
    $inboundView = (string) ($filters['view'] ?? ($report['view'] ?? 'supplier'));
    $daysInMonth =
        (int) ($report['days_in_month'] ?? \Illuminate\Support\Carbon::parse($filters['period'] . '-01')->daysInMonth);
    $inboundBaseQuery = array_filter(
        [
            'period' => $filters['period'],
            'tab' => 'pemasukan',
            'category_id' => $filters['category_id'],
            'search' => $filters['search'],
            'source_type' => $filters['source_type'],
            'matrix_mode' => $filters['matrix_mode'],
        ],
        static fn(mixed $v): bool => $v !== null && $v !== '',
    );
    $itemOffset =
        ($report['items'] ?? null) instanceof \Illuminate\Pagination\LengthAwarePaginator
            ? $report['items']->firstItem() ?? 1
            : 1;
    $docOffset =
        ($report['documents'] ?? null) instanceof \Illuminate\Pagination\LengthAwarePaginator
            ? $report['documents']->firstItem() ?? 1
            : 1;
@endphp

<div class="gu-laporan-subbar">
    <nav class="gu-laporan-subtabs" aria-label="Mode rekap penerimaan">
        <a class="gu-laporan-subtab{{ $inboundView === 'supplier' ? ' is-active' : '' }}"
            href="{{ route('unit-bisnis.admin-gu.laporan.index', [...$inboundBaseQuery, 'view' => 'supplier']) }}">
            Ringkasan Barang
        </a>
        <a class="gu-laporan-subtab{{ $inboundView === 'matrix' ? ' is-active' : '' }}"
            href="{{ route('unit-bisnis.admin-gu.laporan.index', [...$inboundBaseQuery, 'view' => 'matrix']) }}">
            Rekap Harian (01–{{ $daysInMonth }})
        </a>
    </nav>
    <div class="gu-laporan-kpi-inline">
        <span>Store: <strong>{{ $formatMoney($report['kpi']['store_value'] ?? 0) }}</strong></span>
        <span>Supplier: <strong>{{ $formatMoney($report['kpi']['purchase_value'] ?? 0) }}</strong></span>
        <span class="is-accent">Total: <strong>{{ $formatMoney($report['kpi']['total_value'] ?? 0) }}</strong></span>
    </div>
</div>

@if ($inboundView === 'supplier')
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
                        <th scope="col">Supplier</th>
                        <th scope="col">No. Surat Jalan</th>
                        <th scope="col" class="is-num">Qty Surat Jalan</th>
                        <th scope="col" class="is-num">Qty Fisik</th>
                        <th scope="col" class="is-num">Kurang</th>
                        <th scope="col" class="is-num">Lebih</th>
                        <th scope="col" class="is-num">Rusak</th>
                        <th scope="col" class="is-num">Masuk Stok</th>
                        <th scope="col" class="is-num">Ditahan</th>
                        <th scope="col" class="is-num">Harga Unit</th>
                        <th scope="col" class="is-num">Total Nilai</th>
                        <th scope="col">Catatan</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($report['items'] ?? [] as $row)
                        <tr>
                            <td class="is-index">{{ $itemOffset + $loop->index }}</td>
                            <td class="is-code"><span class="gu-laporan-item-code">{{ $row['kode'] }}</span></td>
                            <td class="is-item-name">{{ $row['nama'] }}</td>
                            <td class="is-category">{{ $row['kategori'] ?? 'Umum' }}</td>
                            <td class="is-unit">{{ $row['satuan'] ?: '—' }}</td>
                            <td>
                                <div>{{ $row['supplier_name'] }}</div>
                            </td>
                            <td class="is-nowrap">
                                {{ ($row['nomor_pengeluaran'] ?? []) !== [] ? implode(', ', $row['nomor_pengeluaran']) : '—' }}
                            </td>
                            <td class="{{ $numClass($row['qty_receipt'] ?? 0) }}">
                                {{ $formatQty($row['qty_receipt'] ?? 0) }}</td>
                            <td class="{{ $numClass($row['qty_fisik'] ?? ($row['qty_real'] ?? 0)) }}">
                                {{ $formatQty($row['qty_fisik'] ?? ($row['qty_real'] ?? 0)) }}</td>
                            <td
                                class="{{ (float) ($row['qty_kurang'] ?? 0) > 0 ? 'is-num is-neg' : 'is-num is-zero' }}">
                                {{ $formatQty($row['qty_kurang'] ?? 0) }}</td>
                            <td
                                class="{{ (float) ($row['qty_lebih'] ?? 0) > 0 ? 'is-num is-pos' : 'is-num is-zero' }}">
                                {{ $formatQty($row['qty_lebih'] ?? 0) }}</td>
                            <td
                                class="{{ (float) ($row['qty_rusak'] ?? 0) > 0 ? 'is-num is-neg' : 'is-num is-zero' }}">
                                {{ $formatQty($row['qty_rusak'] ?? 0) }}</td>
                            <td class="{{ $numClass($row['qty_real'] ?? 0) }} is-strong">
                                {{ $formatQty($row['qty_real'] ?? 0) }}</td>
                            <td
                                class="{{ (float) ($row['qty_ditahan'] ?? 0) > 0 ? 'is-num is-neg' : 'is-num is-zero' }}">
                                {{ $formatQty($row['qty_ditahan'] ?? 0) }}</td>
                            <td class="{{ $numClass($row['harga_unit'] ?? 0) }}">
                                {{ $formatMoney($row['harga_unit'] ?? 0) }}</td>
                            <td class="{{ $numClass($row['total_value'] ?? 0) }} is-strong">
                                {{ $formatMoney($row['total_value'] ?? 0) }}</td>
                            <td class="is-note">{{ !empty($row['catatan']) ? $row['catatan'] : '—' }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="17" class="gu-laporan-empty">Belum ada pembelian selesai untuk periode ini.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
                @if (count($report['items'] ?? []) > 0)
                    @php
                        $purchaseRows = collect($report['items']);
                    @endphp
                    <tfoot>
                        <tr>
                            <td colspan="7">GRAND TOTAL</td>
                            <td class="is-num">{{ $formatQty($purchaseRows->sum('qty_receipt')) }}</td>
                            <td class="is-num">
                                {{ $formatQty($purchaseRows->sum(fn($r) => (float) ($r['qty_fisik'] ?? ($r['qty_real'] ?? 0)))) }}
                            </td>
                            <td class="is-num">{{ $formatQty($purchaseRows->sum('qty_kurang')) }}</td>
                            <td class="is-num">{{ $formatQty($purchaseRows->sum('qty_lebih')) }}</td>
                            <td class="is-num">{{ $formatQty($purchaseRows->sum('qty_rusak')) }}</td>
                            <td class="is-num">{{ $formatQty($purchaseRows->sum('qty_real')) }}</td>
                            <td class="is-num">{{ $formatQty($purchaseRows->sum('qty_ditahan')) }}</td>
                            <td class="is-num is-zero">—</td>
                            <td class="is-num">{{ $formatMoney($purchaseRows->sum('total_value')) }}</td>
                            <td></td>
                        </tr>
                    </tfoot>
                @endif
            </table>
        </div>
    </div>

    <div class="laporan-mobile-list">
        @forelse ($report['items'] ?? [] as $row)
            @php
                $nomorPengeluaran =
                    ($row['nomor_pengeluaran'] ?? []) !== [] ? implode(', ', $row['nomor_pengeluaran']) : '—';
                $rowSubtitle = implode(
                    ' · ',
                    array_filter(
                        [$row['kode'], $row['kategori'] ?? 'Umum', $row['satuan'] ?: '—'],
                        static fn(mixed $value): bool => $value !== null && $value !== '',
                    ),
                );
                $rowPayload = [
                    'title' => (string) $row['nama'],
                    'subtitle' => $rowSubtitle,
                    'badge' => null,
                    'badgeTone' => 'safe',
                    'fields' => [
                        ['label' => 'Kode', 'value' => (string) $row['kode']],
                        ['label' => 'Nama Barang', 'value' => (string) $row['nama']],
                        ['label' => 'Kategori', 'value' => (string) ($row['kategori'] ?? 'Umum')],
                        ['label' => 'Satuan', 'value' => (string) ($row['satuan'] ?: '—')],
                        ['label' => 'Supplier', 'value' => (string) $row['supplier_name']],
                        ['label' => 'No. Surat Jalan', 'value' => $nomorPengeluaran],
                        ['label' => 'Qty Surat Jalan', 'value' => $formatQty($row['qty_receipt'] ?? 0)],
                        ['label' => 'Qty Fisik', 'value' => $formatQty($row['qty_fisik'] ?? ($row['qty_real'] ?? 0))],
                        ['label' => 'Kurang', 'value' => $formatQty($row['qty_kurang'] ?? 0)],
                        ['label' => 'Lebih', 'value' => $formatQty($row['qty_lebih'] ?? 0)],
                        ['label' => 'Rusak', 'value' => $formatQty($row['qty_rusak'] ?? 0)],
                        ['label' => 'Masuk Stok', 'value' => $formatQty($row['qty_real'] ?? 0)],
                        ['label' => 'Ditahan', 'value' => $formatQty($row['qty_ditahan'] ?? 0)],
                        ['label' => 'Harga Unit', 'value' => $formatMoney($row['harga_unit'] ?? 0)],
                        ['label' => 'Total Nilai', 'value' => $formatMoney($row['total_value'] ?? 0)],
                        ['label' => 'Catatan', 'value' => !empty($row['catatan']) ? (string) $row['catatan'] : '—'],
                    ],
                    'items' => [],
                    'itemsTitle' => null,
                ];
            @endphp
            <button type="button" class="laporan-mobile-card gu-laporan-mcard"
                data-gu-laporan-detail="{{ json_encode($rowPayload) }}" aria-label="Lihat detail {{ $row['nama'] }}">
                <div class="laporan-mobile-card-head">
                    <div class="laporan-mobile-card-copy">
                        <h3 class="laporan-mobile-card-title">{{ $row['nama'] }}</h3>
                        <span class="laporan-mobile-card-sub">{{ $rowSubtitle }}</span>
                    </div>
                </div>
                <dl class="laporan-mobile-metrics">
                    <div class="laporan-mobile-metric">
                        <dt>Qty Fisik</dt>
                        <dd>{{ $formatQty($row['qty_fisik'] ?? ($row['qty_real'] ?? 0)) }}</dd>
                    </div>
                    <div class="laporan-mobile-metric">
                        <dt>Masuk Stok</dt>
                        <dd>{{ $formatQty($row['qty_real'] ?? 0) }}</dd>
                    </div>
                    <div class="laporan-mobile-metric">
                        <dt>Total Nilai</dt>
                        <dd>{{ $formatMoney($row['total_value'] ?? 0) }}</dd>
                    </div>
                </dl>
                <span class="laporan-mobile-card-foot">
                    <span>Ketuk untuk detail lengkap</span>
                    <span aria-hidden="true">&rsaquo;</span>
                </span>
            </button>
        @empty
            <div class="laporan-mobile-empty">
                <strong>Belum ada pembelian selesai</strong>
                <p>Belum ada pembelian selesai untuk periode ini.</p>
            </div>
        @endforelse
    </div>
@elseif ($inboundView === 'matrix')
    <div>
        <div class="gu-laporan-section-head">
            <h3>Penerimaan Harian per Barang (01–{{ $daysInMonth }})</h3>
            <span>Menampilkan qty masuk stok per tanggal</span>
        </div>
        <div class="laporan-desktop-table">
            <div class="laporan-table-scroll">
                <table class="laporan-data-table gu-laporan-matrix-table">
                    <thead>
                        <tr>
                            <th scope="col" class="is-index is-sticky-index">No</th>
                            <th scope="col" class="is-code">Kode</th>
                            <th scope="col" class="is-sticky">Nama Barang</th>
                            <th scope="col">Kategori</th>
                            <th scope="col">Satuan</th>
                            @for ($day = 1; $day <= $daysInMonth; $day++)
                                <th scope="col" class="is-num">{{ str_pad((string) $day, 2, '0', STR_PAD_LEFT) }}
                                </th>
                            @endfor
                            <th scope="col" class="is-num">Total Qty</th>
                            <th scope="col" class="is-num">Total Nilai</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($report['items'] ?? [] as $item)
                            <tr>
                                <td class="is-index is-sticky-index">{{ $itemOffset + $loop->index }}</td>
                                <td class="is-code"><span class="gu-laporan-item-code">{{ $item['kode'] }}</span>
                                </td>
                                <td class="is-sticky is-item-name">{{ $item['nama'] }}</td>
                                <td class="is-category">{{ $item['kategori'] ?? 'Umum' }}</td>
                                <td class="is-unit">{{ $item['satuan'] ?: '—' }}</td>
                                @for ($day = 1; $day <= $daysInMonth; $day++)
                                    @php
                                        $cell = $item['days'][$day] ?? ['qty' => 0, 'value' => 0];
                                    @endphp
                                    <td class="is-num">
                                        @if ((float) $cell['qty'] > 0)
                                            {{ $formatQty($cell['qty']) }}
                                        @else
                                            <span class="is-zero">—</span>
                                        @endif
                                    </td>
                                @endfor
                                <td class="is-num is-strong">{{ $formatQty($item['total_qty']) }}</td>
                                <td class="is-num is-strong">{{ $formatMoney($item['total_value']) }}</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="{{ $daysInMonth + 7 }}" class="gu-laporan-empty">Belum ada pembelian
                                    selesai untuk periode ini.</td>
                            </tr>
                        @endforelse
                    </tbody>
                    @if (count($report['items'] ?? []) > 0)
                        <tfoot>
                            <tr>
                                <td class="is-sticky-index"></td>
                                <td colspan="2" class="is-sticky">GRAND TOTAL</td>
                                <td colspan="2"></td>
                                @for ($day = 1; $day <= $daysInMonth; $day++)
                                    @php
                                        $col = $report['column_totals'][$day] ?? ['qty' => 0, 'value' => 0];
                                    @endphp
                                    <td class="is-num">
                                        {{ $formatQty($col['qty']) }}
                                    </td>
                                @endfor
                                <td class="is-num">{{ $formatQty($report['totals']['qty']) }}</td>
                                <td class="is-num">{{ $formatMoney($report['totals']['value']) }}</td>
                            </tr>
                        </tfoot>
                    @endif
                </table>
            </div>
        </div>

        <div class="laporan-mobile-list">
            @forelse ($report['items'] ?? [] as $item)
                @php
                    $matrixSubtitle = implode(
                        ' · ',
                        array_filter(
                            [$item['kode'], $item['kategori'] ?? 'Umum', $item['satuan'] ?: '—'],
                            static fn(mixed $value): bool => $value !== null && $value !== '',
                        ),
                    );
                    $dayItems = [];
                    for ($day = 1; $day <= $daysInMonth; $day++) {
                        $cell = $item['days'][$day] ?? ['qty' => 0, 'value' => 0];
                        if ((float) ($cell['qty'] ?? 0) === 0.0 && (float) ($cell['value'] ?? 0) === 0.0) {
                            continue;
                        }
                        $dayItems[] = [
                            'title' => 'Tanggal ' . str_pad((string) $day, 2, '0', STR_PAD_LEFT),
                            'subtitle' => null,
                            'fields' => [
                                ['label' => 'Qty Masuk Stok', 'value' => $formatQty($cell['qty'] ?? 0)],
                                ['label' => 'Nilai', 'value' => $formatMoney($cell['value'] ?? 0)],
                            ],
                        ];
                    }
                    $matrixPayload = [
                        'title' => (string) $item['nama'],
                        'subtitle' => $matrixSubtitle,
                        'badge' => null,
                        'badgeTone' => 'safe',
                        'fields' => [
                            ['label' => 'Kode', 'value' => (string) $item['kode']],
                            ['label' => 'Nama Barang', 'value' => (string) $item['nama']],
                            ['label' => 'Kategori', 'value' => (string) ($item['kategori'] ?? 'Umum')],
                            ['label' => 'Satuan', 'value' => (string) ($item['satuan'] ?: '—')],
                            ['label' => 'Total Qty', 'value' => $formatQty($item['total_qty'])],
                            ['label' => 'Total Nilai', 'value' => $formatMoney($item['total_value'])],
                        ],
                        'items' => $dayItems,
                        'itemsTitle' => 'Rincian Harian',
                    ];
                @endphp
                <button type="button" class="laporan-mobile-card gu-laporan-mcard"
                    data-gu-laporan-detail="{{ json_encode($matrixPayload) }}"
                    aria-label="Lihat detail {{ $item['nama'] }}">
                    <div class="laporan-mobile-card-head">
                        <div class="laporan-mobile-card-copy">
                            <h3 class="laporan-mobile-card-title">{{ $item['nama'] }}</h3>
                            <span class="laporan-mobile-card-sub">{{ $matrixSubtitle }}</span>
                        </div>
                    </div>
                    <dl class="laporan-mobile-metrics laporan-mobile-metrics--2">
                        <div class="laporan-mobile-metric">
                            <dt>Total Qty</dt>
                            <dd>{{ $formatQty($item['total_qty']) }}</dd>
                        </div>
                        <div class="laporan-mobile-metric">
                            <dt>Total Nilai</dt>
                            <dd>{{ $formatMoney($item['total_value']) }}</dd>
                        </div>
                    </dl>
                    <span class="laporan-mobile-card-foot">
                        <span>Ketuk untuk detail lengkap</span>
                        <span aria-hidden="true">&rsaquo;</span>
                    </span>
                </button>
            @empty
                <div class="laporan-mobile-empty">
                    <strong>Belum ada pembelian selesai</strong>
                    <p>Belum ada pembelian selesai untuk periode ini.</p>
                </div>
            @endforelse
        </div>

        @if (($report['items'] ?? null) instanceof \Illuminate\Pagination\LengthAwarePaginator)
            <div class="gu-laporan-pagination">{{ $report['items']->links() }}</div>
        @endif
    </div>
@else
    <div class="laporan-desktop-table">
        <div class="laporan-table-scroll">
            <table class="laporan-data-table">
                <thead>
                    <tr>
                        <th scope="col" class="is-index">No</th>
                        <th scope="col">No. Dokumen</th>
                        <th scope="col">Tanggal</th>
                        <th scope="col">Sumber / Supplier</th>
                        <th scope="col">No. Nota / Ref</th>
                        <th scope="col" class="is-num">SKU</th>
                        <th scope="col">Kondisi</th>
                        <th scope="col" class="is-num">Total Nilai</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($report['documents'] ?? [] as $document)
                        <tr>
                            <td class="is-index">{{ $docOffset + $loop->index }}</td>
                            <td class="is-strong is-nowrap">{{ $document['document_number'] }}</td>
                            <td class="is-nowrap">
                                {{ \Illuminate\Support\Carbon::parse($document['verified_at'])->format('d/m/Y') }}</td>
                            <td>
                                <div class="gu-laporan-item-name">{{ $document['source_name'] }}</div>
                                <div class="gu-laporan-item-meta">
                                    {{ $document['source_type'] === 'store' ? 'Store' : 'Supplier' }}</div>
                            </td>
                            <td class="is-zero">{{ $document['reference_number'] }}</td>
                            <td class="is-num">{{ number_format($document['sku_count']) }}</td>
                            <td>
                                <span
                                    class="gu-laporan-tag {{ $document['physical_condition'] === 'Sesuai' ? 'gu-laporan-tag--store' : 'gu-laporan-tag--warn' }}">
                                    {{ $document['physical_condition'] }}
                                </span>
                            </td>
                            <td class="is-num is-strong">{{ $formatMoney($document['total_value']) }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="8" class="gu-laporan-empty">Belum ada dokumen selesai untuk periode ini.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <div class="laporan-mobile-list">
        @forelse ($report['documents'] ?? [] as $document)
            @php
                $documentDate = \Illuminate\Support\Carbon::parse($document['verified_at'])->format('d/m/Y');
                $documentSubtitle = $documentDate . ' · ' . $document['source_name'];
                $documentTone = $document['physical_condition'] === 'Sesuai' ? 'safe' : 'warn';
                $documentPayload = [
                    'title' => (string) $document['document_number'],
                    'subtitle' => $documentSubtitle,
                    'badge' => (string) $document['physical_condition'],
                    'badgeTone' => $documentTone,
                    'fields' => [
                        ['label' => 'No. Dokumen', 'value' => (string) $document['document_number']],
                        ['label' => 'Tanggal', 'value' => $documentDate],
                        ['label' => 'Sumber / Supplier', 'value' => (string) $document['source_name']],
                        [
                            'label' => 'Tipe Sumber',
                            'value' => $document['source_type'] === 'store' ? 'Store' : 'Supplier',
                        ],
                        ['label' => 'No. Nota / Ref', 'value' => (string) $document['reference_number']],
                        ['label' => 'Jumlah SKU', 'value' => number_format($document['sku_count'])],
                        ['label' => 'Kondisi', 'value' => (string) $document['physical_condition']],
                        ['label' => 'Total Nilai', 'value' => $formatMoney($document['total_value'])],
                    ],
                    'items' => [],
                    'itemsTitle' => null,
                ];
            @endphp
            <button type="button" class="laporan-mobile-card gu-laporan-mcard"
                data-gu-laporan-detail="{{ json_encode($documentPayload) }}"
                aria-label="Lihat detail {{ $document['document_number'] }}">
                <div class="laporan-mobile-card-head">
                    <div class="laporan-mobile-card-copy">
                        <h3 class="laporan-mobile-card-title">{{ $document['document_number'] }}</h3>
                        <span class="laporan-mobile-card-sub">{{ $documentSubtitle }}</span>
                    </div>
                    <span class="laporan-status-badge {{ $documentTone === 'warn' ? 'is-restock' : 'is-safe' }}">
                        {{ $document['physical_condition'] }}
                    </span>
                </div>
                <dl class="laporan-mobile-metrics laporan-mobile-metrics--2">
                    <div class="laporan-mobile-metric">
                        <dt>Jumlah SKU</dt>
                        <dd>{{ number_format($document['sku_count']) }}</dd>
                    </div>
                    <div class="laporan-mobile-metric">
                        <dt>Total Nilai</dt>
                        <dd>{{ $formatMoney($document['total_value']) }}</dd>
                    </div>
                </dl>
                <span class="laporan-mobile-card-foot">
                    <span>Ketuk untuk detail lengkap</span>
                    <span aria-hidden="true">&rsaquo;</span>
                </span>
            </button>
        @empty
            <div class="laporan-mobile-empty">
                <strong>Belum ada dokumen selesai</strong>
                <p>Belum ada dokumen selesai untuk periode ini.</p>
            </div>
        @endforelse
    </div>

    @if (($report['documents'] ?? null) instanceof \Illuminate\Pagination\LengthAwarePaginator)
        <div class="gu-laporan-pagination">{{ $report['documents']->links() }}</div>
    @endif
@endif
