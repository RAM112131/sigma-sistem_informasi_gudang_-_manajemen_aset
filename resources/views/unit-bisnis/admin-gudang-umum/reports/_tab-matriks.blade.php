<section x-data="{ mode: @js($filters['matrix_mode']) }">
    <div class="rp-panel">
        <div class="rp-panel-head">
            <div>
                <h2 class="rp-panel-title">Matriks Pemakaian Bersih per Divisi</h2>
                <p class="rp-panel-desc">Netto = Pengeluaran Divisi − Pengembalian Layak (barang Rusak tidak mengurangi
                    pemakaian).</p>
            </div>
            <div class="rp-mode" role="group" aria-label="Mode angka matriks">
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
                        @foreach ($report['divisions'] as $division)
                            <th class="is-num">{{ $division['nama'] }}</th>
                        @endforeach
                        <th class="is-num is-border-l">Total Qty Bersih</th>
                        <th class="is-num is-border-l">Total Biaya (Rp)</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($report['items'] as $item)
                        <tr>
                            <td class="is-sticky">
                                <div class="rp-item-name">{{ $item['kode'] }} · {{ $item['nama'] }}</div>
                            </td>
                            <td class="is-zero">{{ $item['satuan'] }}</td>
                            @foreach ($report['divisions'] as $division)
                                @php($cell = $item['divisions'][$division['id']])
                                <td class="{{ $numClass($cell['qty']) }}">
                                    <span x-show="mode === 'qty'">{{ $formatQty($cell['qty']) }}</span>
                                    <span x-show="mode === 'rupiah'" x-cloak>{{ $formatMoney($cell['value']) }}</span>
                                </td>
                            @endforeach
                            <td class="{{ $numClass($item['total_qty']) }} is-border-l is-strong">
                                {{ $formatQty($item['total_qty']) }}
                            </td>
                            <td class="{{ $numClass($item['total_value']) }} is-border-l is-strong">
                                {{ $formatMoney($item['total_value']) }}
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="{{ count($report['divisions']) + 4 }}" class="rp-empty">
                                Belum ada barang aktif atau pemakaian untuk filter ini.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
                @if (count($report['items']) > 0)
                    <tfoot>
                        <tr>
                            <td class="is-sticky">GRAND TOTAL</td>
                            <td></td>
                            @foreach ($report['divisions'] as $division)
                                @php($columnTotal = $report['totals']['divisions'][$division['id']])
                                <td class="is-num">
                                    <span x-show="mode === 'qty'">{{ $formatQty($columnTotal['qty']) }}</span>
                                    <span x-show="mode === 'rupiah'"
                                        x-cloak>{{ $formatMoney($columnTotal['value']) }}</span>
                                </td>
                            @endforeach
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
</section>
