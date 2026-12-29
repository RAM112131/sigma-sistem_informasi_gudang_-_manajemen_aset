@if ($histories->isEmpty())
    <div class="hpp-audit-empty-state">
        <strong>Tidak ada data HPP untuk tanggal ini</strong>
        <span>Data muncul otomatis setelah saldo awal atau transaksi berstatus posted tercatat hingga tanggal ini.</span>
        @if ($searchQuery !== '' || ($filters['kategori_id'] ?? null) !== null || ($filters['tampilan'] ?? 'semua') !== 'semua')
            <a class="btn btn-outline btn-sm hpp-audit-reset-link"
                href="{{ route('unit-bisnis.stok.hpp-harian', ['tanggal' => $tanggal]) }}">
                Reset filter
            </a>
        @endif
    </div>
@else
    {{-- Mobile cards (< 1024px) --}}
    <div class="hpp-audit-cards" aria-label="Daftar audit HPP">
        @foreach ($histories as $history)
            @php
                $payload = $history->getAttribute('detail_payload');
                $satuan = $history->barang?->satuan?->nama ?? '';
                $kode = $history->barang?->kode ?? 'Diarsipkan';
                $nama = $history->barang?->nama ?? 'Barang tidak tersedia';
                $kategori = $history->barang?->kategori?->nama ?? 'Umum';
            @endphp
            <article class="hpp-audit-card">
                <button type="button" class="hpp-audit-card-head" @click="openDetail(@js($payload))"
                    aria-label="Lihat detail {{ $nama }}">
                    <span class="hpp-audit-card-copy">
                        <span class="hpp-audit-card-top">
                            <strong>@include('components.search-highlight', [
                                'value' => $nama,
                                'query' => $searchQuery,
                            ])</strong>
                            @if ($history->has_stok_drift)
                                <span class="hpp-audit-status is-danger">
                                    <span aria-hidden="true"></span>
                                    Selisih
                                </span>
                            @elseif ($history->has_multi_cost_warning)
                                <span class="hpp-audit-status is-warning">
                                    <span aria-hidden="true"></span>
                                    Multi-harga
                                </span>
                            @endif
                        </span>
                        <small class="hpp-audit-card-sub">
                            @include('components.search-highlight', [
                                'value' => $kode,
                                'query' => $searchQuery,
                            ]) · @include('components.search-highlight', [
                                'value' => $kategori,
                                'query' => $searchQuery,
                            ])
                        </small>
                    </span>
                    <span class="hpp-audit-card-chevron" aria-hidden="true">&rsaquo;</span>
                </button>

                <dl class="hpp-audit-card-grid">
                    <div>
                        <dt>Stok Akhir</dt>
                        <dd>{{ $formatQuantity($history->qty_akhir) }} {{ $satuan }}</dd>
                    </div>
                    <div class="is-highlight">
                        <dt>HPP / Unit</dt>
                        <dd>Rp {{ $formatMoney($history->hpp_harian, 2) }}</dd>
                    </div>
                    <div>
                        <dt>Nilai Akhir</dt>
                        <dd>Rp {{ $formatMoney($history->nilai_akhir) }}</dd>
                    </div>
                    <div>
                        <dt>Masuk / Keluar</dt>
                        <dd>+{{ $formatQuantity($history->qty_beli) }} / -{{ $formatQuantity($history->qty_keluar) }}</dd>
                    </div>
                </dl>

                <div class="hpp-audit-card-actions">
                    <button type="button" class="btn btn-primary btn-sm" @click="openDetail(@js($payload))">
                        Lihat Detail
                    </button>
                </div>
            </article>
        @endforeach
    </div>

    {{-- Desktop table (>= 1024px) --}}
    <div class="table-responsive hpp-audit-table-wrap">
        <table class="data-table hpp-audit-table">
            <caption class="sr-only">HPP Barang tanggal {{ $tanggal }}</caption>
            <thead>
                <tr>
                    <th class="is-index" scope="col">No</th>
                    <th class="hpp-audit-sticky-col" scope="col">Barang</th>
                    <th class="is-num" scope="col">Stok Awal</th>
                    <th class="is-num" scope="col">Masuk</th>
                    <th class="is-num" scope="col">Keluar</th>
                    <th class="is-num" scope="col">Stok Akhir</th>
                    <th class="is-num" scope="col">HPP / Unit</th>
                    <th class="is-num" scope="col">Nilai Akhir</th>
                    <th class="is-actions" scope="col">Aksi</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($histories as $history)
                    @php
                        $payload = $history->getAttribute('detail_payload');
                        $kode = $history->barang?->kode ?? 'Diarsipkan';
                        $nama = $history->barang?->nama ?? 'Barang tidak tersedia';
                        $kategori = $history->barang?->kategori?->nama ?? 'Umum';
                    @endphp
                    <tr>
                        <td class="is-index">{{ ($histories->firstItem() ?? 1) + $loop->index }}</td>
                        <td class="hpp-audit-sticky-col">
                            <span class="hpp-audit-identity-copy">
                                <strong>@include('components.search-highlight', [
                                    'value' => $nama,
                                    'query' => $searchQuery,
                                ])</strong>
                                <small>@include('components.search-highlight', [
                                    'value' => $kode,
                                    'query' => $searchQuery,
                                ]) · @include('components.search-highlight', [
                                    'value' => $kategori,
                                    'query' => $searchQuery,
                                ])</small>
                                @if ($history->has_multi_cost_warning || $history->has_stok_drift || $history->qty_fisik_opname !== null)
                                    <span class="hpp-audit-badges">
                                        @if ($history->has_multi_cost_warning)
                                            <span class="hpp-audit-pill is-warning"
                                                title="Ada lebih dari satu harga beli berbeda pada tanggal ini; dihitung dengan rata-rata tertimbang.">
                                                Multi-harga
                                            </span>
                                        @endif
                                        @if ($history->has_stok_drift)
                                            <span class="hpp-audit-pill is-danger"
                                                title="Qty akhir HPP berbeda dari saldo stok unit terkini.">
                                                Selisih Stok
                                            </span>
                                        @endif
                                        @if ($history->qty_fisik_opname !== null)
                                            <span class="hpp-audit-pill is-primary">
                                                Opname {{ $formatQuantity($history->qty_fisik_opname) }}
                                            </span>
                                        @endif
                                    </span>
                                @endif
                            </span>
                        </td>
                        <td class="is-num">{{ $formatQuantity($history->qty_awal) }}</td>
                        <td class="is-num {{ (float) $history->qty_beli === 0.0 ? 'hpp-audit-cell-muted' : '' }}">
                            {{ $formatQuantity($history->qty_beli) }}
                        </td>
                        <td class="is-num {{ (float) $history->qty_keluar === 0.0 ? 'hpp-audit-cell-muted' : '' }}">
                            {{ $formatQuantity($history->qty_keluar) }}
                        </td>
                        <td class="is-num"><strong>{{ $formatQuantity($history->qty_akhir) }}</strong></td>
                        <td class="is-num hpp-audit-cell-strong">Rp {{ $formatMoney($history->hpp_harian, 2) }}</td>
                        <td class="is-num"><strong>Rp {{ $formatMoney($history->nilai_akhir) }}</strong></td>
                        <td class="is-actions">
                            <div class="hpp-audit-row-actions">
                                <button type="button" class="btn btn-outline btn-sm"
                                    @click="openDetail(@js($payload))">
                                    Detail
                                </button>
                            </div>
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>

    @if ($histories->hasPages())
        <div class="hpp-audit-pagination">{{ $histories->links() }}</div>
    @endif
@endif
