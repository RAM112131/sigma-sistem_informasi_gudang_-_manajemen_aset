@if ($monthDays === [])
    <div class="hpp-audit-empty-state">
        <strong>Belum ada kalkulasi HPP pada {{ $monthLabel }}</strong>
        <span>Data muncul otomatis setelah saldo awal atau transaksi diposting pada rentang bulan ini.</span>
    </div>
@else
    <div class="hpp-audit-cards" aria-label="Ringkasan harian {{ $monthLabel }}">
        @foreach ($monthDays as $dayRow)
            <article class="hpp-audit-card">
                <div class="hpp-audit-card-head is-static">
                    <span class="hpp-audit-card-copy">
                        <span class="hpp-audit-card-top">
                            <strong>{{ \Illuminate\Support\Carbon::parse($dayRow['tanggal'])->locale('id')->translatedFormat('d M Y') }}</strong>
                            @if ($dayRow['warning_count'] > 0)
                                <span class="hpp-audit-status is-warning">
                                    <span aria-hidden="true"></span>
                                    {{ $dayRow['warning_count'] }} multi-harga
                                </span>
                            @endif
                        </span>
                        <small class="hpp-audit-card-sub">{{ number_format($dayRow['sku_count'], 0, ',', '.') }} barang bermutasi</small>
                    </span>
                </div>

                <dl class="hpp-audit-card-grid">
                    <div>
                        <dt>Nilai Masuk</dt>
                        <dd>Rp {{ $formatMoney($dayRow['nilai_beli']) }}</dd>
                    </div>
                    <div class="is-highlight">
                        <dt>Nilai Keluar (HPP)</dt>
                        <dd>Rp {{ $formatMoney($dayRow['nilai_keluar']) }}</dd>
                    </div>
                    <div>
                        <dt>Nilai Koreksi</dt>
                        <dd>Rp {{ $formatMoney($dayRow['nilai_koreksi']) }}</dd>
                    </div>
                    <div>
                        <dt>Masuk / Keluar</dt>
                        <dd>{{ number_format($dayRow['masuk_count'] ?? 0, 0, ',', '.') }} / {{ number_format($dayRow['keluar_count'] ?? 0, 0, ',', '.') }} barang</dd>
                    </div>
                </dl>

                <div class="hpp-audit-card-actions">
                    <a class="btn btn-outline btn-sm"
                        href="{{ route('unit-bisnis.stok.hpp-harian', array_filter(['mode' => 'harian', 'tanggal' => $dayRow['tanggal'], 'q' => $searchQuery !== '' ? $searchQuery : null, 'kategori_id' => $filters['kategori_id'] ?? null])) }}">
                        Lihat Rincian Tanggal
                    </a>
                </div>
            </article>
        @endforeach
    </div>

    <div class="table-responsive hpp-audit-table-wrap">
        <table class="data-table hpp-audit-table">
            <thead>
                <tr>
                    <th class="is-index" scope="col">No</th>
                    <th class="hpp-audit-sticky-col" scope="col">Tanggal</th>
                    <th class="is-num" scope="col">Barang Bermutasi</th>
                    <th class="is-num" scope="col">Barang Masuk</th>
                    <th class="is-num" scope="col">Nilai Masuk</th>
                    <th class="is-num" scope="col">Nilai Koreksi</th>
                    <th class="is-num" scope="col">Barang Keluar</th>
                    <th class="is-num" scope="col">Nilai Keluar (HPP)</th>
                    <th class="is-actions" scope="col">Aksi</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($monthDays as $dayRow)
                    <tr>
                        <td class="is-index">{{ $loop->iteration }}</td>
                        <td class="hpp-audit-sticky-col">
                            <span class="hpp-audit-identity-copy">
                                <strong>{{ \Illuminate\Support\Carbon::parse($dayRow['tanggal'])->locale('id')->translatedFormat('d M Y') }}</strong>
                                @if ($dayRow['warning_count'] > 0)
                                    <span class="hpp-audit-badges">
                                        <span class="hpp-audit-pill is-warning">{{ $dayRow['warning_count'] }} barang multi-harga</span>
                                    </span>
                                @endif
                            </span>
                        </td>
                        <td class="is-num">{{ number_format($dayRow['sku_count'], 0, ',', '.') }}</td>
                        <td class="is-num">{{ number_format($dayRow['masuk_count'] ?? 0, 0, ',', '.') }}</td>
                        <td class="is-num">Rp {{ $formatMoney($dayRow['nilai_beli']) }}</td>
                        <td class="is-num">Rp {{ $formatMoney($dayRow['nilai_koreksi']) }}</td>
                        <td class="is-num">{{ number_format($dayRow['keluar_count'] ?? 0, 0, ',', '.') }}</td>
                        <td class="is-num hpp-audit-cell-strong">Rp {{ $formatMoney($dayRow['nilai_keluar']) }}</td>
                        <td class="is-actions">
                            <div class="hpp-audit-row-actions">
                                <a class="btn btn-outline btn-sm"
                                    href="{{ route('unit-bisnis.stok.hpp-harian', array_filter(['mode' => 'harian', 'tanggal' => $dayRow['tanggal'], 'q' => $searchQuery !== '' ? $searchQuery : null, 'kategori_id' => $filters['kategori_id'] ?? null])) }}">
                                    Rincian
                                </a>
                            </div>
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
@endif
