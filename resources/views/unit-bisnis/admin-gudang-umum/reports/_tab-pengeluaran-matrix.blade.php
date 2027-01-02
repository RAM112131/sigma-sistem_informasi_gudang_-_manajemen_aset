@php
    $daysInMonth = (int) ($report['days_in_month'] ?? 31);
    $periodPrefix = (string) ($report['period'] ?? $filters['period']);
    $drilldownUrl = route('unit-bisnis.admin-gu.laporan.pengeluaran-drilldown');
    $outboundBaseQuery = array_filter([
        'period' => $filters['period'],
        'category_id' => $filters['category_id'],
        'search' => $filters['search'],
        'matrix_mode' => $filters['matrix_mode'],
    ], static fn(mixed $v): bool => $v !== null && $v !== '');
    $rowOffset = $report['items'] instanceof \Illuminate\Pagination\LengthAwarePaginator
        ? ($report['items']->firstItem() ?? 1)
        : 1;
@endphp

<section x-data="{
    drillOpen: false,
    drillLoading: false,
    drillError: '',
    drillData: null,
    async openCell(barangId, day) {
        const paddedDay = String(day).padStart(2, '0');
        const tanggal = '{{ $periodPrefix }}-' + paddedDay;
        this.drillOpen = true;
        this.drillLoading = true;
        this.drillError = '';
        this.drillData = null;

        const params = new URLSearchParams({ barang_id: String(barangId), tanggal });
        @if (!empty($filters['division_id'])) params.set('division_id', '{{ (int) $filters['division_id'] }}'); @endif

        try {
            const res = await fetch('{{ $drilldownUrl }}?' + params.toString(), {
                headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                credentials: 'same-origin',
            });
            if (!res.ok) throw new Error('Gagal memuat rincian transaksi.');
            this.drillData = await res.json();
        } catch (err) {
            this.drillError = err.message || 'Terjadi kesalahan saat memuat rincian.';
        } finally {
            this.drillLoading = false;
        }
    },
    formatNumber(val, decimals = 0) {
        return new Intl.NumberFormat('id-ID', { maximumFractionDigits: decimals }).format(Number(val || 0));
    }
}">
    <div class="gu-laporan-subbar">
        <nav class="gu-laporan-subtabs" aria-label="Mode rekap pemakaian">
            <a class="gu-laporan-subtab"
                href="{{ route('unit-bisnis.admin-gu.laporan.index', [...$outboundBaseQuery, 'tab' => 'matriks']) }}">
                Per Divisi
            </a>
            <a class="gu-laporan-subtab is-active"
                href="{{ route('unit-bisnis.admin-gu.laporan.index', [...$outboundBaseQuery, 'tab' => 'pengeluaran_matrix']) }}">
                Matrix 01–{{ $daysInMonth }}
            </a>
        </nav>
    </div>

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
                        <th scope="col" class="is-num">{{ str_pad((string) $day, 2, '0', STR_PAD_LEFT) }}</th>
                    @endfor
                    <th scope="col" class="is-num">Total Qty</th>
                    <th scope="col" class="is-num">Total Nilai</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($report['items'] as $item)
                    <tr>
                        <td class="is-index is-sticky-index">{{ $rowOffset + $loop->index }}</td>
                        <td class="is-code"><span class="gu-laporan-item-code">{{ $item['kode'] }}</span></td>
                        <td class="is-sticky is-item-name">{{ $item['nama'] }}</td>
                        <td class="is-category">{{ $item['kategori'] ?? 'Umum' }}</td>
                        <td class="is-unit">{{ $item['satuan'] ?: '—' }}</td>
                        @for ($day = 1; $day <= $daysInMonth; $day++)
                            @php($cell = $item['days'][$day] ?? ['qty' => 0, 'value' => 0])
                            <td class="is-num">
                                @if ((float) $cell['qty'] > 0)
                                    <button type="button" class="report-drill-btn"
                                        @click="openCell({{ (int) $item['barang_id'] }}, {{ $day }})"
                                        title="Lihat transaksi sumber tanggal {{ str_pad((string) $day, 2, '0', STR_PAD_LEFT) }}">
                                        {{ $formatQty($cell['qty']) }}
                                    </button>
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
                        <td colspan="{{ $daysInMonth + 7 }}" class="gu-laporan-empty">
                            Belum ada pengeluaran selesai pada periode ini.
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
                        @for ($day = 1; $day <= $daysInMonth; $day++)
                            @php($col = $report['column_totals'][$day] ?? ['qty' => 0, 'value' => 0])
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

    @if ($report['items'] instanceof \Illuminate\Pagination\LengthAwarePaginator)
        <div class="gu-laporan-pagination">{{ $report['items']->links() }}</div>
    @endif

    <div class="report-drill-backdrop" x-show="drillOpen" x-cloak @click.self="drillOpen = false"
        @keydown.escape.window="drillOpen = false" role="dialog" aria-modal="true"
        aria-label="Rincian transaksi pengeluaran sumber">
        <div class="report-drill-modal">
            <div class="report-drill-modal-head">
                <div>
                    <h3>Rincian Pengeluaran Sumber</h3>
                    <p x-show="drillData">
                        <strong x-text="drillData?.barang?.kode"></strong> ·
                        <span x-text="drillData?.barang?.nama"></span> ·
                        Tanggal <span x-text="drillData?.tanggal"></span>
                    </p>
                </div>
                <button type="button" class="report-drill-close" @click="drillOpen = false"
                    aria-label="Tutup">&times;</button>
            </div>
            <div class="report-drill-modal-body">
                <p x-show="drillLoading" class="gu-laporan-item-meta">Memuat rincian transaksi...</p>
                <p x-show="!drillLoading && drillError" style="color: #b91c1c; font-size: 13px;" x-text="drillError"></p>
                <template x-if="!drillLoading && !drillError && drillData">
                    <div class="laporan-table-scroll">
                        <table class="laporan-data-table">
                            <thead>
                                <tr>
                                    <th>No. Dokumen</th>
                                    <th>Divisi Penerima</th>
                                    <th class="is-num">Qty</th>
                                    <th class="is-num">HPP</th>
                                    <th class="is-num">Nilai</th>
                                    <th>Keterangan</th>
                                </tr>
                            </thead>
                            <tbody>
                                <template x-for="row in drillData.rows" :key="row.detail_id">
                                    <tr>
                                        <td>
                                            <a :href="row.url" class="gu-laporan-doc-link"
                                                x-text="row.nomor_pengeluaran"></a>
                                        </td>
                                        <td x-text="row.area"></td>
                                        <td class="is-num" x-text="formatNumber(row.qty, 4) + ' ' + row.satuan"></td>
                                        <td class="is-num" x-text="'Rp ' + formatNumber(row.hpp, 2)"></td>
                                        <td class="is-num is-strong" x-text="'Rp ' + formatNumber(row.nilai, 0)"></td>
                                        <td class="is-note" x-text="row.keterangan"></td>
                                    </tr>
                                </template>
                                <tr x-show="drillData.rows.length === 0">
                                    <td colspan="6" class="gu-laporan-empty">Tidak ada dokumen sumber.</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </template>
            </div>
        </div>
    </div>
</section>
