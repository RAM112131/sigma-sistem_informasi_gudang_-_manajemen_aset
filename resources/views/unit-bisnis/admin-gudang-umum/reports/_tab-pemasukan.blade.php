<section class="space-y-4">
    <div class="grid grid-cols-1 gap-3 md:grid-cols-3">
        <article class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm sm:p-5">
            <p class="text-xs font-semibold text-slate-500">Penerimaan dari Pengeluaran Store</p>
            <p class="mt-2 text-xl font-bold text-[#145C54] tabular-nums">
                {{ $formatMoney($report['kpi']['store_value']) }}</p>
            <p class="mt-1 text-xs text-slate-500">{{ number_format($report['kpi']['store_documents']) }} dokumen</p>
        </article>
        <article class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm sm:p-5">
            <p class="text-xs font-semibold text-slate-500">Pembelian Umum / Supplier</p>
            <p class="mt-2 text-xl font-bold text-slate-800 tabular-nums">
                {{ $formatMoney($report['kpi']['purchase_value']) }}</p>
            <p class="mt-1 text-xs text-slate-500">{{ number_format($report['kpi']['purchase_documents']) }} dokumen</p>
        </article>
        <article class="rounded-2xl border border-[#145C54]/20 bg-[#145C54]/5 p-4 shadow-sm sm:p-5">
            <p class="text-xs font-semibold text-slate-600">Total Pemasukan Bulan Ini</p>
            <p class="mt-2 text-xl font-bold text-[#0F4740] tabular-nums">
                {{ $formatMoney($report['kpi']['total_value']) }}</p>
            <p class="mt-1 text-xs text-slate-500">Nilai dokumen yang sesuai dengan filter SKU.</p>
        </article>
    </div>

    @php
        $inboundView = (string) ($filters['view'] ?? ($report['view'] ?? 'dokumen'));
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
    @endphp

    <div class="report-subview-bar">
        <nav class="report-subview-tabs" aria-label="Tampilan rekap pembelian">
            <a class="report-subview-tab {{ $inboundView === 'dokumen' ? 'is-active' : '' }}"
                href="{{ route('unit-bisnis.admin-gu.laporan.index', [...$inboundBaseQuery, 'view' => 'dokumen']) }}">
                Daftar Dokumen
            </a>
            <a class="report-subview-tab {{ $inboundView === 'supplier' ? 'is-active' : '' }}"
                href="{{ route('unit-bisnis.admin-gu.laporan.index', [...$inboundBaseQuery, 'view' => 'supplier']) }}">
                Rekap per Supplier
            </a>
            <a class="report-subview-tab {{ $inboundView === 'matrix' ? 'is-active' : '' }}"
                href="{{ route('unit-bisnis.admin-gu.laporan.index', [...$inboundBaseQuery, 'view' => 'matrix']) }}">
                Matrix Barang × Tanggal
                (01–{{ \Illuminate\Support\Carbon::parse($filters['period'] . '-01')->daysInMonth }})
            </a>
        </nav>

        <form method="GET" action="{{ route('unit-bisnis.admin-gu.laporan.index') }}" class="report-subview-filter">
            @foreach (['period', 'tab', 'view', 'category_id', 'search', 'matrix_mode'] as $key)
                @if (!empty($filters[$key]))
                    <input type="hidden" name="{{ $key }}" value="{{ $filters[$key] }}">
                @endif
            @endforeach
            <label class="sr-only" for="inbound-source-type">Sumber pemasukan</label>
            <select id="inbound-source-type" name="source_type" onchange="this.form.requestSubmit()"
                class="report-control px-3">
                <option value="">Semua sumber</option>
                <option value="store" @selected($filters['source_type'] === 'store')>Pengeluaran Store</option>
                <option value="direct_purchase" @selected($filters['source_type'] === 'direct_purchase')>Pembelian Umum (Supplier)</option>
            </select>
        </form>
    </div>

    @if ($inboundView === 'supplier')
        <div class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
            <div class="border-b border-slate-200 px-4 py-4 sm:px-5">
                <h2 class="text-base font-bold text-slate-900">Rekap Pembelian per Supplier / Sumber</h2>
                <p class="mt-1 text-xs text-slate-500">Akumulasi nilai beli, jumlah transaksi, dan daftar nomor PO
                    eksternal untuk setiap supplier pada periode terpilih.</p>
            </div>
            <div class="overflow-x-auto">
                <table class="report-table min-w-[820px] w-full text-left text-xs">
                    <thead class="bg-slate-50 text-[11px] uppercase tracking-wide text-slate-600">
                        <tr>
                            <th class="px-3 py-3">Supplier / Sumber</th>
                            <th class="px-3 py-3">Tipe</th>
                            <th class="px-3 py-3 text-right">Dokumen</th>
                            <th class="px-3 py-3 text-right">SKU</th>
                            <th class="px-3 py-3">Referensi PO Eksternal</th>
                            <th class="px-3 py-3 text-right">Total Qty</th>
                            <th class="px-3 py-3 text-right">Total Nilai (Rp)</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse ($report['items'] ?? [] as $row)
                            <tr>
                                <td class="px-3 py-3 font-semibold text-slate-800">{{ $row['supplier_name'] }}</td>
                                <td class="px-3 py-3 text-slate-600">
                                    {{ $row['source_type'] === 'store' ? 'Pengeluaran Store' : 'Supplier Eksternal' }}
                                </td>
                                <td class="px-3 py-3 text-right tabular-nums">
                                    {{ number_format($row['document_count']) }}</td>
                                <td class="px-3 py-3 text-right tabular-nums">{{ number_format($row['sku_count']) }}
                                </td>
                                <td class="px-3 py-3 text-slate-600">
                                    {{ ($row['po_numbers'] ?? []) !== [] ? implode(', ', $row['po_numbers']) : '—' }}
                                </td>
                                <td class="px-3 py-3 text-right tabular-nums">{{ $formatQty($row['total_qty']) }}</td>
                                <td class="px-3 py-3 text-right font-bold tabular-nums">
                                    {{ $formatMoney($row['total_value']) }}</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="7" class="px-4 py-12 text-center text-sm text-slate-500">Belum ada
                                    pembelian posted untuk periode dan filter ini.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    @elseif ($inboundView === 'matrix')
        @php($daysInMonth = (int) ($report['days_in_month'] ?? 31))
        <section class="report-matrix-section space-y-4" x-data="{ mode: @js($filters['matrix_mode']) }">
            <div
                class="report-surface report-matrix-heading flex flex-col gap-3 p-4 sm:flex-row sm:items-center sm:justify-between">
                <div>
                    <h2 class="text-base font-bold text-slate-900">Matrix Pembelian Barang × Tanggal
                        (01–{{ $daysInMonth }})</h2>
                    <p class="mt-1 text-xs text-slate-500">Rekap harian qty &amp; nilai penerimaan posted per barang.
                    </p>
                </div>
                <div class="report-matrix-mode inline-flex min-h-11 w-fit items-center gap-1 rounded-lg bg-slate-100 p-1"
                    role="group" aria-label="Mode angka matrix pembelian">
                    <button type="button" @click="mode = 'qty'" :aria-pressed="mode === 'qty'"
                        class="min-h-9 rounded-md px-4 text-sm font-semibold transition">Qty</button>
                    <button type="button" @click="mode = 'rupiah'" :aria-pressed="mode === 'rupiah'"
                        class="min-h-9 rounded-md px-4 text-sm font-semibold transition">Rp</button>
                </div>
            </div>
            <div class="report-surface report-matrix-panel overflow-hidden">
                <div class="report-matrix-scroll overflow-auto">
                    <table class="report-table report-matrix-table min-w-max text-left text-xs">
                        <thead>
                            <tr>
                                <th class="sticky left-0 z-20 min-w-64 border-r border-slate-200 px-3 py-3">Kode &amp;
                                    Nama Barang</th>
                                <th class="px-3 py-3">Satuan</th>
                                @for ($day = 1; $day <= $daysInMonth; $day++)
                                    <th class="min-w-16 px-2 py-3 text-right">
                                        {{ str_pad((string) $day, 2, '0', STR_PAD_LEFT) }}</th>
                                @endfor
                                <th class="min-w-24 border-l border-slate-200 px-3 py-3 text-right">Total Qty</th>
                                <th class="min-w-28 border-l border-slate-200 px-3 py-3 text-right">Total Nilai (Rp)
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($report['items'] ?? [] as $item)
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
                                                <span x-show="mode === 'qty'">{{ $formatQty($cell['qty']) }}</span>
                                                <span x-show="mode === 'rupiah'"
                                                    x-cloak>{{ $formatMoney($cell['value']) }}</span>
                                            @else
                                                <span class="text-slate-300">—</span>
                                            @endif
                                        </td>
                                    @endfor
                                    <td class="border-l border-slate-100 px-3 py-2.5 text-right font-bold tabular-nums">
                                        {{ $formatQty($item['total_qty']) }}</td>
                                    <td class="border-l border-slate-100 px-3 py-2.5 text-right font-bold tabular-nums">
                                        {{ $formatMoney($item['total_value']) }}</td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="{{ $daysInMonth + 4 }}" class="report-matrix-empty">Belum ada
                                        penerimaan posted pada periode dan filter ini.</td>
                                </tr>
                            @endforelse
                        </tbody>
                        @if (count($report['items'] ?? []) > 0)
                            <tfoot>
                                <tr>
                                    <td class="sticky left-0 z-20 border-r border-slate-200 px-3 py-3">GRAND TOTAL</td>
                                    <td></td>
                                    @for ($day = 1; $day <= $daysInMonth; $day++)
                                        @php($col = $report['column_totals'][$day] ?? ['qty' => 0, 'value' => 0])
                                        <td class="px-2 py-3 text-right tabular-nums">
                                            <span x-show="mode === 'qty'">{{ $formatQty($col['qty']) }}</span>
                                            <span x-show="mode === 'rupiah'"
                                                x-cloak>{{ $formatMoney($col['value']) }}</span>
                                        </td>
                                    @endfor
                                    <td class="border-l border-slate-200 px-3 py-3 text-right tabular-nums">
                                        {{ $formatQty($report['totals']['qty']) }}</td>
                                    <td class="border-l border-slate-200 px-3 py-3 text-right tabular-nums">
                                        {{ $formatMoney($report['totals']['value']) }}</td>
                                </tr>
                            </tfoot>
                        @endif
                    </table>
                </div>
            </div>
            @if (($report['items'] ?? null) instanceof \Illuminate\Pagination\LengthAwarePaginator)
                <div class="report-surface report-matrix-pagination px-4 py-3">{{ $report['items']->links() }}</div>
            @endif
        </section>
    @else
        <div class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
            <div class="border-b border-slate-200 px-4 py-4 sm:px-5">
                <h2 class="text-base font-bold text-slate-900">Dokumen Penerimaan Terverifikasi</h2>
            </div>
            <div class="overflow-x-auto">
                <table class="report-table min-w-[1050px] w-full text-left text-xs">
                    <thead class="bg-slate-50 text-[11px] uppercase tracking-wide text-slate-600">
                        <tr>
                            <th class="px-3 py-3">No. Dokumen</th>
                            <th class="px-3 py-3">Tanggal Verifikasi</th>
                            <th class="px-3 py-3">Sumber / Supplier</th>
                            <th class="px-3 py-3">No. Nota / Surat Jalan</th>
                            <th class="px-3 py-3 text-right">Jumlah SKU</th>
                            <th class="px-3 py-3">Kondisi Fisik</th>
                            <th class="px-3 py-3 text-right">Nilai Masuk (Rp)</th>
                            <th class="px-3 py-3">Catatan Tindak Lanjut / Klaim</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse($report['documents'] as $document)
                            <tr class="hover:bg-slate-50/80">
                                <td class="px-3 py-3 font-semibold text-slate-800">{{ $document['document_number'] }}
                                </td>
                                <td class="px-3 py-3 text-slate-600">
                                    {{ \Illuminate\Support\Carbon::parse($document['verified_at'])->format('d/m/Y H:i') }}
                                </td>
                                <td class="px-3 py-3">{{ $document['source_name'] }}<span
                                        class="mt-0.5 block text-[10px] text-slate-400">{{ $document['source_type'] === 'store' ? 'Pengeluaran Store' : 'Pembelian Umum' }}</span>
                                </td>
                                <td class="px-3 py-3 text-slate-600">{{ $document['reference_number'] }}</td>
                                <td class="px-3 py-3 {{ $numberClass($document['sku_count']) }}">
                                    {{ number_format($document['sku_count']) }}</td>
                                <td class="px-3 py-3">
                                    <span
                                        class="rounded-full px-2.5 py-1 text-[10px] font-semibold {{ $document['physical_condition'] === 'Sesuai' ? 'bg-emerald-50 text-emerald-800' : 'bg-amber-50 text-amber-800' }}">{{ $document['physical_condition'] }}</span>
                                </td>
                                <td class="px-3 py-3 {{ $numberClass($document['total_value']) }}">
                                    {{ $formatMoney($document['total_value']) }}</td>
                                <td class="max-w-72 whitespace-normal px-3 py-3 text-slate-600">
                                    {{ $document['follow_up'] ?: '—' }}</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="8" class="px-4 py-12 text-center text-sm text-slate-500">Belum ada
                                    dokumen
                                    terverifikasi untuk periode dan filter ini.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
        @if ($report['documents'] instanceof \Illuminate\Pagination\LengthAwarePaginator)
            <div class="rounded-xl border border-slate-200 bg-white px-4 py-3">{{ $report['documents']->links() }}
            </div>
        @endif
    @endif
</section>
