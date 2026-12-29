@php
    $daysInMonth = (int) ($report['days_in_month'] ?? 31);
    $periodPrefix = (string) ($report['period'] ?? $filters['period']);
    $drilldownUrl = route('unit-bisnis.admin-gu.laporan.pengeluaran-drilldown');
@endphp

<section class="report-matrix-section space-y-4" x-data="{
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
    <div
        class="report-surface report-matrix-heading flex flex-col gap-3 rounded-2xl border border-slate-200 bg-white p-4 shadow-sm sm:flex-row sm:items-center sm:justify-between sm:p-5">
        <div>
            <h2 class="text-base font-bold text-slate-900">Rekap Pengeluaran Matrix (01–{{ $daysInMonth }})</h2>
            <p class="mt-1 text-xs text-slate-500">Baris = barang, kolom = tanggal transaksi posted. Klik angka sel
                untuk melihat dokumen pengeluaran sumber (drill-down).</p>
        </div>
        <div class="report-matrix-mode inline-flex min-h-11 w-fit items-center gap-1 rounded-lg bg-slate-100 p-1"
            role="group" aria-label="Mode angka matrix pengeluaran">
            <button type="button" @click="mode = 'qty'" :aria-pressed="mode === 'qty'"
                class="min-h-9 rounded-md px-4 text-sm font-semibold transition">Qty</button>
            <button type="button" @click="mode = 'rupiah'" :aria-pressed="mode === 'rupiah'"
                class="min-h-9 rounded-md px-4 text-sm font-semibold transition">Rp</button>
        </div>
    </div>

    <div
        class="report-surface report-matrix-panel overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
        <div class="report-matrix-scroll overflow-auto">
            <table class="report-table report-matrix-table min-w-max text-left text-xs">
                <thead>
                    <tr>
                        <th class="sticky left-0 z-20 min-w-64 border-r border-slate-200 px-3 py-3">Kode &amp; Nama
                            Barang</th>
                        <th class="px-3 py-3">Satuan</th>
                        @for ($day = 1; $day <= $daysInMonth; $day++)
                            <th class="min-w-16 px-2 py-3 text-right">{{ str_pad((string) $day, 2, '0', STR_PAD_LEFT) }}
                            </th>
                        @endfor
                        <th class="min-w-24 border-l border-slate-200 px-3 py-3 text-right">Total Qty</th>
                        <th class="min-w-28 border-l border-slate-200 px-3 py-3 text-right">Total Nilai (Rp)</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($report['items'] as $item)
                        <tr>
                            <td class="sticky left-0 z-10 border-r border-slate-100 px-3 py-2.5">
                                <span class="font-semibold text-slate-800">{{ $item['kode'] }}</span>
                                <span class="ml-1 text-slate-600">{{ $item['nama'] }}</span>
                            </td>
                            <td class="px-3 py-2.5 text-slate-500">{{ $item['satuan'] }}</td>
                            @for ($day = 1; $day <= $daysInMonth; $day++)
                                @php($cell = $item['days'][$day] ?? ['qty' => 0, 'value' => 0])
                                <td class="px-2 py-2.5 text-right tabular-nums">
                                    @if ((float) $cell['qty'] > 0)
                                        <button type="button" class="report-drill-btn"
                                            @click="openCell({{ (int) $item['barang_id'] }}, {{ $day }})"
                                            title="Lihat transaksi sumber tanggal {{ str_pad((string) $day, 2, '0', STR_PAD_LEFT) }}">
                                            <span x-show="mode === 'qty'">{{ $formatQty($cell['qty']) }}</span>
                                            <span x-show="mode === 'rupiah'"
                                                x-cloak>{{ $formatMoney($cell['value']) }}</span>
                                        </button>
                                    @else
                                        <span class="text-slate-300">—</span>
                                    @endif
                                </td>
                            @endfor
                            <td class="border-l border-slate-100 px-3 py-2.5 text-right font-bold tabular-nums">
                                {{ $formatQty($item['total_qty']) }}
                            </td>
                            <td class="border-l border-slate-100 px-3 py-2.5 text-right font-bold tabular-nums">
                                {{ $formatMoney($item['total_value']) }}
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="{{ $daysInMonth + 4 }}" class="report-matrix-empty">
                                Belum ada pengeluaran posted pada periode dan filter ini.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
                @if (count($report['items']) > 0)
                    <tfoot>
                        <tr>
                            <td class="sticky left-0 z-20 border-r border-slate-200 px-3 py-3">GRAND TOTAL</td>
                            <td></td>
                            @for ($day = 1; $day <= $daysInMonth; $day++)
                                @php($col = $report['column_totals'][$day] ?? ['qty' => 0, 'value' => 0])
                                <td class="px-2 py-3 text-right tabular-nums">
                                    <span x-show="mode === 'qty'">{{ $formatQty($col['qty']) }}</span>
                                    <span x-show="mode === 'rupiah'" x-cloak>{{ $formatMoney($col['value']) }}</span>
                                </td>
                            @endfor
                            <td class="border-l border-slate-200 px-3 py-3 text-right tabular-nums">
                                {{ $formatQty($report['totals']['qty']) }}
                            </td>
                            <td class="border-l border-slate-200 px-3 py-3 text-right tabular-nums">
                                {{ $formatMoney($report['totals']['value']) }}
                            </td>
                        </tr>
                    </tfoot>
                @endif
            </table>
        </div>
    </div>

    @if ($report['items'] instanceof \Illuminate\Pagination\LengthAwarePaginator)
        <div class="report-surface report-matrix-pagination px-4 py-3">
            {{ $report['items']->links() }}
        </div>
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
                <p x-show="drillLoading" class="text-sm text-slate-500">Memuat rincian transaksi...</p>
                <p x-show="!drillLoading && drillError" class="text-sm text-red-700" x-text="drillError"></p>
                <template x-if="!drillLoading && !drillError && drillData">
                    <div class="overflow-x-auto">
                        <table class="sigma-table">
                            <thead>
                                <tr>
                                    <th>No. Dokumen</th>
                                    <th>Area / Pemakai</th>
                                    <th>Bukti Asal</th>
                                    <th class="sigma-text-right">Qty</th>
                                    <th class="sigma-text-right">HPP</th>
                                    <th class="sigma-text-right">Nilai</th>
                                    <th>Keterangan</th>
                                </tr>
                            </thead>
                            <tbody>
                                <template x-for="row in drillData.rows" :key="row.detail_id">
                                    <tr>
                                        <td>
                                            <a :href="row.url" class="font-bold text-[#145C54] underline"
                                                x-text="row.nomor_pengeluaran"></a>
                                        </td>
                                        <td x-text="row.area"></td>
                                        <td x-text="row.nomor_bukti_asal"></td>
                                        <td class="sigma-text-right tabular-nums"
                                            x-text="formatNumber(row.qty, 4) + ' ' + row.satuan"></td>
                                        <td class="sigma-text-right tabular-nums"
                                            x-text="'Rp ' + formatNumber(row.hpp, 2)"></td>
                                        <td class="sigma-text-right tabular-nums font-bold"
                                            x-text="'Rp ' + formatNumber(row.nilai, 0)"></td>
                                        <td x-text="row.keterangan"></td>
                                    </tr>
                                </template>
                                <tr x-show="drillData.rows.length === 0">
                                    <td colspan="7" class="text-center text-slate-500">Tidak ada dokumen sumber.</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </template>
            </div>
        </div>
    </div>
</section>
