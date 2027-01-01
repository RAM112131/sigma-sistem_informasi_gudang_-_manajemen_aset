@php
    $inboundView = (string) ($filters['view'] ?? ($report['view'] ?? 'dokumen'));
    $daysInMonth = (int) ($report['days_in_month'] ?? \Illuminate\Support\Carbon::parse($filters['period'] . '-01')->daysInMonth);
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

<section class="rp-main">
    <div class="rp-kpi-grid">
        <article class="rp-kpi-card">
            <p class="rp-kpi-label">Penerimaan dari Store</p>
            <p class="rp-kpi-value">{{ $formatMoney($report['kpi']['store_value']) }}</p>
            <p class="rp-kpi-foot">{{ number_format($report['kpi']['store_documents']) }} dokumen</p>
        </article>
        <article class="rp-kpi-card">
            <p class="rp-kpi-label">Pembelian Umum / Supplier</p>
            <p class="rp-kpi-value">{{ $formatMoney($report['kpi']['purchase_value']) }}</p>
            <p class="rp-kpi-foot">{{ number_format($report['kpi']['purchase_documents']) }} dokumen</p>
        </article>
        <article class="rp-kpi-card rp-kpi-card--accent">
            <p class="rp-kpi-label">Total Pemasukan</p>
            <p class="rp-kpi-value">{{ $formatMoney($report['kpi']['total_value']) }}</p>
            <p class="rp-kpi-foot">Sesuai periode dan filter barang aktif.</p>
        </article>
    </div>

    <div class="rp-subview-bar">
        <nav class="rp-subtabs" aria-label="Tampilan rekap pembelian">
            <a class="rp-subtab {{ $inboundView === 'dokumen' ? 'is-active' : '' }}"
                href="{{ route('unit-bisnis.admin-gu.laporan.index', [...$inboundBaseQuery, 'view' => 'dokumen']) }}">
                Daftar Dokumen
            </a>
            <a class="rp-subtab {{ $inboundView === 'supplier' ? 'is-active' : '' }}"
                href="{{ route('unit-bisnis.admin-gu.laporan.index', [...$inboundBaseQuery, 'view' => 'supplier']) }}">
                Per Supplier
            </a>
            <a class="rp-subtab {{ $inboundView === 'matrix' ? 'is-active' : '' }}"
                href="{{ route('unit-bisnis.admin-gu.laporan.index', [...$inboundBaseQuery, 'view' => 'matrix']) }}">
                Matrix 01–{{ $daysInMonth }}
            </a>
        </nav>

        <form method="GET" action="{{ route('unit-bisnis.admin-gu.laporan.index') }}">
            @foreach (['period', 'tab', 'view', 'category_id', 'search', 'matrix_mode'] as $key)
                @if (!empty($filters[$key]))
                    <input type="hidden" name="{{ $key }}" value="{{ $filters[$key] }}">
                @endif
            @endforeach
            <label class="sr-only" for="inbound-source-type">Sumber pemasukan</label>
            <select id="inbound-source-type" name="source_type" onchange="this.form.requestSubmit()"
                class="rp-subselect">
                <option value="">Semua sumber</option>
                <option value="store" @selected($filters['source_type'] === 'store')>Pengeluaran Store</option>
                <option value="direct_purchase" @selected($filters['source_type'] === 'direct_purchase')>Pembelian Umum (Supplier)</option>
            </select>
        </form>
    </div>

    @if ($inboundView === 'supplier')
        <div class="rp-panel">
            <div class="rp-panel-head">
                <div>
                    <h2 class="rp-panel-title">Rekap Pembelian per Supplier / Sumber</h2>
                    <p class="rp-panel-desc">Akumulasi nilai beli, jumlah dokumen, SKU, dan nomor PO/referensi.</p>
                </div>
            </div>
            <div class="rp-table-wrap">
                <table class="rp-table">
                    <thead>
                        <tr>
                            <th>Supplier / Sumber</th>
                            <th>Tipe</th>
                            <th class="is-num">Dokumen</th>
                            <th class="is-num">SKU</th>
                            <th>No. PO / Referensi</th>
                            <th class="is-num">Total Qty</th>
                            <th class="is-num">Total Nilai (Rp)</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($report['items'] ?? [] as $row)
                            <tr>
                                <td class="is-strong">{{ $row['supplier_name'] }}</td>
                                <td>{{ $row['source_type'] === 'store' ? 'Pengeluaran Store' : 'Supplier Eksternal' }}</td>
                                <td class="is-num">{{ number_format($row['document_count']) }}</td>
                                <td class="is-num">{{ number_format($row['sku_count']) }}</td>
                                <td class="is-note">{{ ($row['po_numbers'] ?? []) !== [] ? implode(', ', $row['po_numbers']) : '—' }}</td>
                                <td class="is-num">{{ $formatQty($row['total_qty']) }}</td>
                                <td class="is-num is-strong">{{ $formatMoney($row['total_value']) }}</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="7" class="rp-empty">Belum ada pembelian selesai untuk periode dan filter ini.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    @elseif ($inboundView === 'matrix')
        <section x-data="{ mode: @js($filters['matrix_mode']) }">
            <div class="rp-panel">
                <div class="rp-panel-head">
                    <div>
                        <h2 class="rp-panel-title">Matrix Pembelian &amp; Penerimaan (01–{{ $daysInMonth }})</h2>
                        <p class="rp-panel-desc">Rekap harian qty &amp; nilai penerimaan selesai per barang.</p>
                    </div>
                    <div class="rp-mode" role="group" aria-label="Mode angka matrix pembelian">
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
                            @forelse ($report['items'] ?? [] as $item)
                                <tr>
                                    <td class="is-sticky">
                                        <div class="rp-item-name">{{ $item['kode'] }} · {{ $item['nama'] }}</div>
                                    </td>
                                    <td class="is-zero">{{ $item['satuan'] }}</td>
                                    @for ($day = 1; $day <= $daysInMonth; $day++)
                                        @php($cell = $item['days'][$day] ?? ['qty' => 0, 'value' => 0])
                                        <td class="is-num">
                                            @if ((float) $cell['qty'] > 0)
                                                <span x-show="mode === 'qty'">{{ $formatQty($cell['qty']) }}</span>
                                                <span x-show="mode === 'rupiah'" x-cloak>{{ $formatMoney($cell['value']) }}</span>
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
                                        Belum ada penerimaan selesai pada periode dan filter ini.
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                        @if (count($report['items'] ?? []) > 0)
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
                @if (($report['items'] ?? null) instanceof \Illuminate\Pagination\LengthAwarePaginator)
                    <div class="rp-pagination">{{ $report['items']->links() }}</div>
                @endif
            </div>
        </section>
    @else
        <div class="rp-panel">
            <div class="rp-panel-head">
                <div>
                    <h2 class="rp-panel-title">Daftar Dokumen Penerimaan Selesai</h2>
                    <p class="rp-panel-desc">Semua dokumen barang masuk dari Store dan supplier yang sudah selesai.</p>
                </div>
            </div>
            <div class="rp-table-wrap">
                <table class="rp-table">
                    <thead>
                        <tr>
                            <th>No. Dokumen</th>
                            <th>Tanggal</th>
                            <th>Sumber / Supplier</th>
                            <th>No. Nota / Ref</th>
                            <th class="is-num">Jumlah SKU</th>
                            <th>Kondisi</th>
                            <th class="is-num">Total Nilai (Rp)</th>
                            <th>Catatan</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($report['documents'] as $document)
                            <tr>
                                <td class="is-strong">{{ $document['document_number'] }}</td>
                                <td>{{ \Illuminate\Support\Carbon::parse($document['verified_at'])->format('d/m/Y H:i') }}</td>
                                <td>
                                    <div class="rp-item-name">{{ $document['source_name'] }}</div>
                                    <div class="rp-item-meta">{{ $document['source_type'] === 'store' ? 'Pengeluaran Store' : 'Pembelian Umum' }}</div>
                                </td>
                                <td class="is-zero">{{ $document['reference_number'] }}</td>
                                <td class="{{ $numClass($document['sku_count']) }}">{{ number_format($document['sku_count']) }}</td>
                                <td>
                                    <span class="rp-status-pill {{ $document['physical_condition'] === 'Sesuai' ? 'rp-status-pill--ok' : 'rp-status-pill--warn' }}">
                                        {{ $document['physical_condition'] }}
                                    </span>
                                </td>
                                <td class="{{ $numClass($document['total_value']) }} is-strong">
                                    {{ $formatMoney($document['total_value']) }}
                                </td>
                                <td class="is-note">{{ $document['follow_up'] ?: '—' }}</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="8" class="rp-empty">Belum ada dokumen selesai untuk periode dan filter ini.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            @if ($report['documents'] instanceof \Illuminate\Pagination\LengthAwarePaginator)
                <div class="rp-pagination">{{ $report['documents']->links() }}</div>
            @endif
        </div>
    @endif
</section>
