@php
    $daysInMonth = (int) ($report['days_in_month'] ?? 31);
    $periodPrefix = (string) ($report['period'] ?? $filters['period']);
    $drilldownUrl = route('unit-bisnis.admin-gu.laporan.pengeluaran-drilldown');
@endphp

<section x-data="{
    mode: @js($filters['matrix_mode']),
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
    <div class="rp-panel">
        <div class="rp-panel-head">
            <div>
                <h2 class="rp-panel-title">Rekap Pengeluaran Matrix (01–{{ $daysInMonth }})</h2>
                <p class="rp-panel-desc">Format harian barang × tanggal transaksi selesai. Klik angka tanggal untuk
                    melihat dokumen sumber.</p>
            </div>
            <div class="rp-mode" role="group" aria-label="Mode angka matrix pengeluaran">
                <button type="button" @click="mode = 'qty'" :aria-pressed="mode === 'qty'">Qty</button>
                <button type="button" @click="mode = 'rupiah'" :aria-pressed="mode === 'rupiah'">Rp</button>
            </div>
        </div>

        <div class="rp-table-wrap">
            <table class="rp-table rp-table--wide">
                <thead>
                    <tr>
                        <th class="is-sticky">Barang</th>
                        <th>Satuan</th>
                        @for ($day = 1; $day <= $daysInMonth; $day++)
                            <th class="is-num">{{ str_pad((string) $day, 2, '0', STR_PAD_LEFT) }}</th>
                        @endfor
                        <th class="is-num is-border-l">Total Qty</th>
                        <th class="is-num is-border-l">Total Nilai (Rp)</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($report['items'] as $item)
                        <tr>
                            <td class="is-sticky">
                                <div class="rp-item-name">{{ $item['kode'] }} · {{ $item['nama'] }}</div>
                            </td>
                            <td class="is-zero">{{ $item['satuan'] }}</td>
                            @for ($day = 1; $day <= $daysInMonth; $day++)
                                @php($cell = $item['days'][$day] ?? ['qty' => 0, 'value' => 0])
                                <td class="is-num">
                                    @if ((float) $cell['qty'] > 0)
                                        <button type="button" class="report-drill-btn"
                                            @click="openCell({{ (int) $item['barang_id'] }}, {{ $day }})"
                                            title="Lihat transaksi sumber tanggal {{ str_pad((string) $day, 2, '0', STR_PAD_LEFT) }}">
                                            <span x-show="mode === 'qty'">{{ $formatQty($cell['qty']) }}</span>
                                            <span x-show="mode === 'rupiah'"
                                                x-cloak>{{ $formatMoney($cell['value']) }}</span>
                                        </button>
                                    @else
                                        <span class="is-zero">—</span>
                                    @endif
                                </td>
                            @endfor
                            <td class="is-num is-border-l is-strong">{{ $formatQty($item['total_qty']) }}</td>
                            <td class="is-num is-border-l is-strong">{{ $formatMoney($item['total_value']) }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="{{ $daysInMonth + 4 }}" class="rp-empty">
                                Belum ada pengeluaran selesai pada periode dan filter ini.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
                @if (count($report['items']) > 0)
                    <tfoot>
                        <tr>
                            <td class="is-sticky">GRAND TOTAL</td>
                            <td></td>
                            @for ($day = 1; $day <= $daysInMonth; $day++)
                                @php($col = $report['column_totals'][$day] ?? ['qty' => 0, 'value' => 0])
                                <td class="is-num">
                                    <span x-show="mode === 'qty'">{{ $formatQty($col['qty']) }}</span>
                                    <span x-show="mode === 'rupiah'" x-cloak>{{ $formatMoney($col['value']) }}</span>
                                </td>
                            @endfor
                            <td class="is-num is-border-l">{{ $formatQty($report['totals']['qty']) }}</td>
                            <td class="is-num is-border-l">{{ $formatMoney($report['totals']['value']) }}</td>
                        </tr>
                    </tfoot>
                @endif
            </table>
        </div>

        @if ($report['items'] instanceof \Illuminate\Pagination\LengthAwarePaginator)
            <div class="rp-pagination">{{ $report['items']->links() }}</div>
        @endif
    </div>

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
                <p x-show="drillLoading" class="rp-panel-desc">Memuat rincian transaksi...</p>
                <p x-show="!drillLoading && drillError" style="color: #b91c1c; font-size: 13px;" x-text="drillError"></p>
                <template x-if="!drillLoading && !drillError && drillData">
                    <div class="rp-table-wrap">
                        <table class="rp-table">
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
                                            <a :href="row.url" style="color: var(--brand-primary); font-weight: 700; text-decoration: underline;"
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
                                    <td colspan="6" class="rp-empty">Tidak ada dokumen sumber.</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </template>
            </div>
        </div>
    </div>
</section>
