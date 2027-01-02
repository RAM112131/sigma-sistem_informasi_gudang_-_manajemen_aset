@php
    $opnameOffset = $report['opname_items'] instanceof \Illuminate\Pagination\LengthAwarePaginator
        ? ($report['opname_items']->firstItem() ?? 1)
        : 1;
@endphp

<div class="gu-laporan-section-head">
    <h3>Laporan Stok Opname</h3>
    <span>Perbandingan stok sistem (terkunci) vs hitung fisik, hasil selisih (Kurang / Lebih / Sesuai), dan status persetujuan</span>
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
                    @php($hasil = $item['hasil'] ?? ((float) $item['selisih_qty'] < 0 ? 'Kurang' : ((float) $item['selisih_qty'] > 0 ? 'Lebih' : 'Sesuai')))
                    <tr>
                        <td class="is-index">{{ $opnameOffset + $loop->index }}</td>
                        <td class="is-code"><span class="gu-laporan-item-code">{{ $item['kode'] }}</span></td>
                        <td class="is-item-name">{{ $item['nama'] }}</td>
                        <td class="is-category">{{ $item['kategori'] ?? 'Umum' }}</td>
                        <td class="is-unit">{{ $item['satuan'] ?: '—' }}</td>
                        <td class="{{ $numClass($item['saldo_sistem']) }}">{{ $formatQty($item['saldo_sistem']) }}</td>
                        <td class="{{ $item['stok_fisik'] === null ? 'is-num is-zero' : $numClass($item['stok_fisik']) }}">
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
                            <span class="gu-laporan-tag {{ $hasil === 'Sesuai' ? 'gu-laporan-tag--store' : ($hasil === 'Kurang' ? 'gu-laporan-tag--warn' : 'gu-laporan-tag--supplier') }}">
                                {{ $hasil }}
                            </span>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="11" class="gu-laporan-empty">Belum ada hasil stok opname yang disetujui untuk periode ini.</td>
                    </tr>
                @endforelse
            </tbody>
            @if (count($report['opname_items']) > 0)
                <tfoot>
                    <tr>
                        <td colspan="7">TOTAL SELISIH OPNAME</td>
                        <td class="is-num">{{ (float) $report['totals']['difference_qty'] > 0 ? '+' : '' }}{{ $formatQty($report['totals']['difference_qty']) }}</td>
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
        @php($hasil = $item['hasil'] ?? ((float) $item['selisih_qty'] < 0 ? 'Kurang' : ((float) $item['selisih_qty'] > 0 ? 'Lebih' : 'Sesuai')))
        <article class="gu-laporan-mcard">
            <div class="gu-laporan-mcard-head">
                <div class="gu-laporan-mcard-identity">
                    <span class="gu-laporan-mcard-num">{{ $opnameOffset + $loop->index }}</span>
                    <div>
                        <div class="gu-laporan-mcard-title">
                            <span class="gu-laporan-item-code">{{ $item['kode'] }}</span>
                            <span>{{ $item['nama'] }}</span>
                        </div>
                        <div class="gu-laporan-mcard-sub">{{ $item['document_number'] ?? '—' }} · {{ $item['satuan'] ?: '—' }} · {{ $item['kategori'] ?? 'Umum' }}</div>
                    </div>
                </div>
                <span class="gu-laporan-tag {{ $hasil === 'Sesuai' ? 'gu-laporan-tag--store' : ($hasil === 'Kurang' ? 'gu-laporan-tag--warn' : 'gu-laporan-tag--supplier') }}">
                    {{ $hasil }}
                </span>
            </div>
            <div class="gu-laporan-mcard-grid">
                <div class="gu-laporan-mcard-stat">
                    <span>Qty Sistem</span>
                    <strong>{{ $formatQty($item['saldo_sistem']) }}</strong>
                </div>
                <div class="gu-laporan-mcard-stat">
                    <span>Qty Fisik</span>
                    <strong>{{ $item['stok_fisik'] === null ? '—' : $formatQty($item['stok_fisik']) }}</strong>
                </div>
                <div class="gu-laporan-mcard-stat is-accent">
                    <span>Selisih</span>
                    <strong>{{ (float) $item['selisih_qty'] > 0 ? '+' : '' }}{{ $formatQty($item['selisih_qty']) }}</strong>
                </div>
            </div>
            <div class="gu-laporan-mcard-grid gu-laporan-mcard-grid--2">
                <div class="gu-laporan-mcard-stat">
                    <span>Persetujuan</span>
                    <strong>{{ $item['status_label'] ?? 'Disetujui' }}</strong>
                </div>
                <div class="gu-laporan-mcard-stat is-accent">
                    <span>Nilai Selisih</span>
                    <strong>{{ $formatMoney($item['selisih_nilai']) }}</strong>
                </div>
            </div>
            @if (!empty($item['catatan']))
                <div class="gu-laporan-mcard-sub">{{ $item['catatan'] }}</div>
            @endif
        </article>
    @empty
        <div class="gu-laporan-empty">Tidak ada selisih opname yang disetujui untuk periode ini.</div>
    @endforelse
</div>

@if ($report['opname_items'] instanceof \Illuminate\Pagination\LengthAwarePaginator)
    <div class="gu-laporan-pagination">{{ $report['opname_items']->links() }}</div>
@endif
