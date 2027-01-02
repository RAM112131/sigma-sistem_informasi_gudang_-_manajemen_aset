@php
    $monthCarbon = \Illuminate\Support\Carbon::parse($filters['period'] . '-01');
    $visibleDays = (int) ($daysInMonth ?? $monthCarbon->daysInMonth);
    $activeDay = $visibleDays > 0 ? min(max(1, (int) ($filters['day'] ?? $visibleDays)), $visibleDays) : null;
    $visibleDaysLabel = $visibleDays > 0 ? '01–' . str_pad((string) $visibleDays, 2, '0', STR_PAD_LEFT) : '—';
    $outboundBaseQuery = array_filter(
        [
            'period' => $filters['period'],
            'category_id' => $filters['category_id'],
            'search' => $filters['search'],
            'matrix_mode' => $filters['matrix_mode'],
        ],
        static fn(mixed $v): bool => $v !== null && $v !== '',
    );
    $rowOffset =
        $report['items'] instanceof \Illuminate\Pagination\LengthAwarePaginator
            ? $report['items']->firstItem() ?? 1
            : 1;
@endphp

<div>
    <div class="gu-laporan-subbar">
        <nav class="gu-laporan-subtabs" aria-label="Mode rekap pemakaian">
            <a class="gu-laporan-subtab is-active"
                href="{{ route('unit-bisnis.admin-gu.laporan.index', array_filter([...$outboundBaseQuery, 'tab' => 'matriks', 'day' => $activeDay])) }}">
                Per Divisi ({{ $visibleDaysLabel }})
            </a>
            <a class="gu-laporan-subtab"
                href="{{ route('unit-bisnis.admin-gu.laporan.index', [...$outboundBaseQuery, 'tab' => 'pengeluaran_matrix']) }}">
                Ringkasan Total
            </a>
        </nav>
    </div>

    @if ($visibleDays > 0)
        <div class="laporan-date-bar" aria-label="Pilih tanggal">
            <div class="laporan-sheet-tabs" role="tablist" aria-label="Sheet tanggal 01 sampai {{ $visibleDays }}">
                @for ($day = 1; $day <= $visibleDays; $day++)
                    <a class="laporan-sheet-tab{{ $activeDay === $day ? ' is-active' : '' }}" role="tab"
                        aria-selected="{{ $activeDay === $day ? 'true' : 'false' }}"
                        href="{{ route('unit-bisnis.admin-gu.laporan.index', [...$outboundBaseQuery, 'tab' => 'matriks', 'day' => $day]) }}">
                        {{ str_pad((string) $day, 2, '0', STR_PAD_LEFT) }}
                    </a>
                @endfor
            </div>
        </div>
    @endif

    <div class="gu-laporan-section-head">
        <h3>
            @if ($activeDay !== null)
                Pemakaian per Divisi — Tanggal {{ str_pad((string) $activeDay, 2, '0', STR_PAD_LEFT) }}
                {{ $monthCarbon->locale('id')->translatedFormat('F Y') }}
            @else
                Pemakaian per Divisi — {{ $monthCarbon->locale('id')->translatedFormat('F Y') }}
            @endif
        </h3>
        <span>Pengeluaran dikurangi pengembalian layak pada tanggal terpilih</span>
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
                        @foreach ($report['divisions'] as $division)
                            <th scope="col" class="is-num">{{ $division['nama'] }}</th>
                        @endforeach
                        <th scope="col" class="is-num">Total Qty Bersih</th>
                        <th scope="col" class="is-num">Total Biaya</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($report['items'] as $item)
                        <tr>
                            <td class="is-index is-sticky-index">{{ $rowOffset + $loop->index }}</td>
                            <td class="is-code"><span class="gu-laporan-item-code">{{ $item['kode'] }}</span></td>
                            <td class="is-sticky is-item-name">{{ $item['nama'] }}</td>
                            <td class="is-category">{{ $item['kategori'] ?? 'Umum' }}</td>
                            <td class="is-unit">{{ $item['satuan'] ?: '—' }}</td>
                            @foreach ($report['divisions'] as $division)
                                @php
                                    $cell = $item['divisions'][$division['id']] ?? ['qty' => 0, 'value' => 0];
                                @endphp
                                <td class="{{ $numClass($cell['qty']) }}">
                                    {{ $formatQty($cell['qty']) }}
                                </td>
                            @endforeach
                            <td class="{{ $numClass($item['total_qty']) }} is-strong">
                                {{ $formatQty($item['total_qty']) }}
                            </td>
                            <td class="{{ $numClass($item['total_value']) }} is-strong">
                                {{ $formatMoney($item['total_value']) }}
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="{{ count($report['divisions']) + 7 }}" class="gu-laporan-empty">
                                Belum ada pemakaian divisi pada periode ini.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
                @if (count($report['items']) > 0)
                    <tfoot>
                        <tr>
                            <td class="is-sticky-index"></td>
                            <td colspan="2" class="is-sticky">GRAND TOTAL</td>
                            <td colspan="2"></td>
                            @foreach ($report['divisions'] as $division)
                                @php
                                    $columnTotal = $report['totals']['divisions'][$division['id']] ?? [
                                        'qty' => 0,
                                        'value' => 0,
                                    ];
                                @endphp
                                <td class="is-num">
                                    {{ $formatQty($columnTotal['qty']) }}
                                </td>
                            @endforeach
                            <td class="is-num">
                                {{ $formatQty($report['totals']['qty']) }}
                            </td>
                            <td class="is-num">{{ $formatMoney($report['totals']['value']) }}</td>
                        </tr>
                    </tfoot>
                @endif
            </table>
        </div>
    </div>

    <div class="laporan-mobile-list">
        @forelse($report['items'] as $item)
            @php
                $matrixSubtitle = implode(
                    ' · ',
                    array_filter(
                        [$item['kode'], $item['kategori'] ?? 'Umum', $item['satuan'] ?: '—'],
                        static fn(mixed $value): bool => $value !== null && $value !== '',
                    ),
                );
                $divisionItems = [];
                foreach ($report['divisions'] as $division) {
                    $cell = $item['divisions'][$division['id']] ?? ['qty' => 0, 'value' => 0];
                    if ((float) ($cell['qty'] ?? 0) === 0.0 && (float) ($cell['value'] ?? 0) === 0.0) {
                        continue;
                    }
                    $divisionItems[] = [
                        'title' => (string) $division['nama'],
                        'subtitle' => null,
                        'fields' => [
                            ['label' => 'Qty Bersih', 'value' => $formatQty($cell['qty'])],
                            ['label' => 'Total Biaya', 'value' => $formatMoney($cell['value'])],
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
                        ['label' => 'Qty Bersih', 'value' => $formatQty($item['total_qty'])],
                        ['label' => 'Total Biaya', 'value' => $formatMoney($item['total_value'])],
                    ],
                    'items' => $divisionItems,
                    'itemsTitle' => 'Rincian per Divisi',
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
                        <dt>Qty Bersih</dt>
                        <dd>{{ $formatQty($item['total_qty']) }}</dd>
                    </div>
                    <div class="laporan-mobile-metric">
                        <dt>Total Biaya</dt>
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
                <strong>Belum ada pemakaian divisi</strong>
                <p>Belum ada pemakaian divisi pada periode ini.</p>
            </div>
        @endforelse
    </div>

    @if ($report['items'] instanceof \Illuminate\Pagination\LengthAwarePaginator)
        <div class="gu-laporan-pagination">{{ $report['items']->links() }}</div>
    @endif
</div>
