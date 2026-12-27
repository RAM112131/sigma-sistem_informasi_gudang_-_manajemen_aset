@extends('layouts.app')

@section('title', 'HPP Harian — ' . config('app.name', 'SIGMA'))
@section('mobile_title', 'HPP Harian')

@push('styles')
    @vite('resources/css/pages/unit-bisnis/stok/realtime.css')
    @vite('resources/css/pages/unit-bisnis/stok/hpp-harian.css')
@endpush

@section('content')
    @php
        $formatQuantity = static fn(mixed $value): string => rtrim(
            rtrim(number_format((float) $value, 4, ',', '.'), '0'),
            ',',
        );
        $formatMoney = static fn(mixed $value, int $decimals = 2): string => number_format(
            (float) $value,
            $decimals,
            ',',
            '.',
        );
    @endphp

    <main class="hpp-daily-page">
        <header class="physical-stock-header hpp-daily-header">
            <div>
                <div class="physical-stock-breadcrumb">
                    <span>UNIT BISNIS</span>
                    <span aria-hidden="true">·</span>
                    <strong>{{ $activeUnit->nama }}</strong>
                    <span aria-hidden="true">·</span>
                    <span>PERSEDIAAN</span>
                </div>
                <h1>HPP Harian</h1>
                <p>Perhitungan saldo dan harga pokok per barang pada tanggal atau rekap bulanan (01–31).</p>
            </div>
        </header>

        <nav class="hpp-daily-mode-tabs" aria-label="Mode tampilan HPP">
            <a class="hpp-daily-mode-tab {{ ($mode ?? 'harian') === 'harian' ? 'is-active' : '' }}"
                href="{{ route('unit-bisnis.stok.hpp-harian', ['mode' => 'harian', 'tanggal' => $tanggal, 'q' => $filters['q'] ?: null, 'kategori_id' => $filters['kategori_id']]) }}">
                Harian
            </a>
            <a class="hpp-daily-mode-tab {{ ($mode ?? 'harian') === 'bulanan' ? 'is-active' : '' }}"
                href="{{ route('unit-bisnis.stok.hpp-harian', ['mode' => 'bulanan', 'bulan' => $bulan ?? substr($tanggal, 0, 7), 'q' => $filters['q'] ?: null, 'kategori_id' => $filters['kategori_id']]) }}">
                Rekap Bulanan (01–31)
            </a>
        </nav>

        <form class="hpp-daily-filter" action="{{ route('unit-bisnis.stok.hpp-harian') }}" method="GET">
            <input type="hidden" name="mode" value="{{ $mode ?? 'harian' }}">
            @if (($mode ?? 'harian') === 'bulanan')
                <div class="hpp-daily-filter-field">
                    <label for="hpp-daily-month">Bulan</label>
                    <input id="hpp-daily-month" type="month" name="bulan" value="{{ $bulan ?? substr($tanggal, 0, 7) }}" required>
                </div>
            @else
                <div class="hpp-daily-filter-field">
                    <label for="hpp-daily-date">Tanggal</label>
                    <input id="hpp-daily-date" type="date" name="tanggal" value="{{ $tanggal }}" required>
                </div>
            @endif
            <div class="hpp-daily-filter-field hpp-daily-filter-field--wide">
                <label for="hpp-daily-search">Cari Barang</label>
                <input id="hpp-daily-search" type="search" name="q" value="{{ $filters['q'] ?? '' }}"
                    placeholder="Kode atau nama barang...">
            </div>
            <div class="hpp-daily-filter-field">
                <label for="hpp-daily-category">Kategori</label>
                <select id="hpp-daily-category" name="kategori_id">
                    <option value="">Semua kategori</option>
                    @foreach ($categories as $category)
                        <option value="{{ $category->getKey() }}" @selected(($filters['kategori_id'] ?? null) === (int) $category->getKey())>
                            {{ $category->nama }}
                        </option>
                    @endforeach
                </select>
            </div>
            @if (($mode ?? 'harian') === 'harian')
                <div class="hpp-daily-filter-field">
                    <label for="hpp-daily-mode">Tampilan</label>
                    <select id="hpp-daily-mode" name="tampilan">
                        <option value="semua" @selected(($filters['tampilan'] ?? 'semua') === 'semua')>Semua saldo aktif</option>
                        <option value="bermutasi" @selected(($filters['tampilan'] ?? 'semua') === 'bermutasi')>Hanya bermutasi hari ini</option>
                        <option value="peringatan" @selected(($filters['tampilan'] ?? 'semua') === 'peringatan')>Peringatan multi-harga</option>
                    </select>
                </div>
            @endif
            <button class="btn btn-primary" type="submit">Tampilkan HPP</button>
            @if (($filters['q'] ?? '') !== '' || ($filters['kategori_id'] ?? null) !== null || (($mode ?? 'harian') === 'harian' && ($filters['tampilan'] ?? 'semua') !== 'semua'))
                <a class="hpp-daily-reset-link"
                    href="{{ route('unit-bisnis.stok.hpp-harian', ($mode ?? 'harian') === 'bulanan' ? ['mode' => 'bulanan', 'bulan' => $bulan ?? substr($tanggal, 0, 7)] : ['tanggal' => $tanggal]) }}">
                    Reset filter
                </a>
            @endif
            @if (($mode ?? 'harian') === 'harian' && $latestCalculatedDate && $latestCalculatedDate !== $tanggal)
                <a class="hpp-daily-latest-link"
                    href="{{ route('unit-bisnis.stok.hpp-harian', ['tanggal' => $latestCalculatedDate]) }}">
                    Lihat hasil terakhir ·
                    {{ \Illuminate\Support\Carbon::parse($latestCalculatedDate)->translatedFormat('d F Y') }}
                </a>
            @endif
        </form>

        @if (($mode ?? 'harian') === 'bulanan')
            @php
                $monthLabel = \Illuminate\Support\Carbon::createFromFormat('Y-m-d', ($bulan ?? substr($tanggal, 0, 7)) . '-01')
                    ->locale('id')
                    ->translatedFormat('F Y');
                $monthDays = $monthlyReport['days'] ?? [];
                $monthTotals = $monthlyReport['totals'] ?? [
                    'sku_mutasi_total' => 0,
                    'qty_beli' => 0,
                    'nilai_beli' => 0,
                    'qty_koreksi' => 0,
                    'nilai_koreksi' => 0,
                    'qty_keluar' => 0,
                    'nilai_keluar' => 0,
                    'warning_count' => 0,
                ];
            @endphp
            <section class="hpp-daily-results" aria-labelledby="hpp-monthly-results-title">
                <div class="hpp-daily-results-heading">
                    <div>
                        <h2 id="hpp-monthly-results-title">Rekap HPP Harian · {{ $monthLabel }}</h2>
                        <p>Ringkasan pergerakan harian (tanggal 01–31) dari transaksi posted yang telah dihitung. Klik
                            tanggal untuk melihat rincian per barang.</p>
                    </div>
                    <span class="hpp-daily-count">{{ count($monthDays) }} tanggal aktif</span>
                </div>

                @if ($monthDays === [])
                    <div class="hpp-daily-empty" role="status">
                        <strong>Belum ada kalkulasi HPP pada bulan {{ $monthLabel }}.</strong>
                        <span>Data muncul otomatis setelah saldo awal atau transaksi diposting pada rentang bulan ini.</span>
                    </div>
                @else
                    <div class="hpp-daily-totals">
                        <article class="hpp-daily-total-card">
                            <h3>Total Masuk</h3>
                            <dl>
                                <div>
                                    <dt>Qty</dt>
                                    <dd>{{ $formatQuantity($monthTotals['qty_beli']) }}</dd>
                                </div>
                                <div>
                                    <dt>Nilai</dt>
                                    <dd>Rp {{ $formatMoney($monthTotals['nilai_beli']) }}</dd>
                                </div>
                            </dl>
                        </article>
                        <article class="hpp-daily-total-card">
                            <h3>Total Koreksi</h3>
                            <dl>
                                <div>
                                    <dt>Qty</dt>
                                    <dd>{{ $formatQuantity($monthTotals['qty_koreksi']) }}</dd>
                                </div>
                                <div>
                                    <dt>Nilai</dt>
                                    <dd>Rp {{ $formatMoney($monthTotals['nilai_koreksi']) }}</dd>
                                </div>
                            </dl>
                        </article>
                        <article class="hpp-daily-total-card">
                            <h3>Total Keluar (HPP)</h3>
                            <dl>
                                <div>
                                    <dt>Qty</dt>
                                    <dd>{{ $formatQuantity($monthTotals['qty_keluar']) }}</dd>
                                </div>
                                <div>
                                    <dt>Nilai</dt>
                                    <dd>Rp {{ $formatMoney($monthTotals['nilai_keluar']) }}</dd>
                                </div>
                            </dl>
                        </article>
                    </div>

                    <div class="hpp-daily-table-wrap hpp-daily-table-wrap--always">
                        <table class="hpp-daily-table hpp-daily-table--monthly">
                            <thead>
                                <tr>
                                    <th scope="col">Tanggal</th>
                                    <th scope="col">SKU Bermutasi</th>
                                    <th scope="col">Qty Masuk</th>
                                    <th scope="col">Nilai Masuk</th>
                                    <th scope="col">Qty Koreksi</th>
                                    <th scope="col">Nilai Koreksi</th>
                                    <th scope="col">Qty Keluar</th>
                                    <th scope="col">Nilai Keluar (HPP)</th>
                                    <th scope="col">Multi-Harga</th>
                                    <th scope="col">Rincian</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($monthDays as $dayRow)
                                    <tr>
                                        <th scope="row">
                                            {{ \Illuminate\Support\Carbon::parse($dayRow['tanggal'])->locale('id')->translatedFormat('d M Y') }}
                                        </th>
                                        <td>{{ number_format($dayRow['sku_count']) }}</td>
                                        <td>{{ $formatQuantity($dayRow['qty_beli']) }}</td>
                                        <td>Rp {{ $formatMoney($dayRow['nilai_beli']) }}</td>
                                        <td>{{ $formatQuantity($dayRow['qty_koreksi']) }}</td>
                                        <td>Rp {{ $formatMoney($dayRow['nilai_koreksi']) }}</td>
                                        <td>{{ $formatQuantity($dayRow['qty_keluar']) }}</td>
                                        <td class="hpp-daily-highlight">Rp {{ $formatMoney($dayRow['nilai_keluar']) }}</td>
                                        <td>
                                            @if ($dayRow['warning_count'] > 0)
                                                <span class="hpp-daily-warning">{{ $dayRow['warning_count'] }} SKU</span>
                                            @else
                                                —
                                            @endif
                                        </td>
                                        <td>
                                            <a class="hpp-daily-latest-link"
                                                href="{{ route('unit-bisnis.stok.hpp-harian', ['mode' => 'harian', 'tanggal' => $dayRow['tanggal'], 'q' => $filters['q'] ?: null, 'kategori_id' => $filters['kategori_id']]) }}">
                                                Detail →
                                            </a>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </section>
        @else
        <section class="hpp-daily-results" aria-labelledby="hpp-daily-results-title">
            <div class="hpp-daily-results-heading">
                <div>
                    <h2 id="hpp-daily-results-title">Perhitungan
                        {{ \Illuminate\Support\Carbon::parse($tanggal)->translatedFormat('d F Y') }}</h2>
                    <p>Transaksi posted mengikuti rumus workbook GU. Saldo aktif dari kalkulasi sebelumnya tetap dibawa ke
                        tanggal ini.</p>
                </div>
                <span class="hpp-daily-count">{{ number_format($histories->total(), 0, ',', '.') }} barang</span>
            </div>

            @if ($histories->isEmpty())
                <div class="hpp-daily-empty" role="status">
                    <strong>Tidak ada hasil HPP atau saldo aktif untuk tanggal ini.</strong>
                    @if ($latestCalculatedDate)
                        <span>Kalkulasi terakhir tersimpan pada
                            {{ \Illuminate\Support\Carbon::parse($latestCalculatedDate)->translatedFormat('d F Y') }}.
                            Tanggal tanpa mutasi tidak membuat angka HPP baru.</span>
                        <a class="hpp-daily-empty-link"
                            href="{{ route('unit-bisnis.stok.hpp-harian', ['tanggal' => $latestCalculatedDate]) }}">
                            Lihat kalkulasi terakhir
                        </a>
                    @else
                        <span>Belum ada kalkulasi HPP untuk unit ini. Hasil pertama tercatat setelah saldo awal atau
                            transaksi persediaan diposting.</span>
                    @endif
                </div>
            @else
                <div class="hpp-daily-totals" aria-label="Total persediaan pada tanggal terpilih">
                    @foreach ([['label' => 'Saldo awal', 'qty' => $summary['qty_awal'], 'nilai' => $summary['nilai_awal']], ['label' => 'Masuk', 'qty' => $summary['qty_beli'], 'nilai' => $summary['nilai_beli']], ['label' => 'Koreksi', 'qty' => $summary['qty_koreksi'], 'nilai' => $summary['nilai_koreksi']], ['label' => 'Tersedia', 'qty' => $summary['qty_tersedia'], 'nilai' => $summary['nilai_tersedia']], ['label' => 'Keluar', 'qty' => $summary['qty_keluar'], 'nilai' => $summary['nilai_keluar']], ['label' => 'Saldo akhir', 'qty' => $summary['qty_akhir'], 'nilai' => $summary['nilai_akhir']]] as $total)
                        <article class="hpp-daily-total-card">
                            <h3>{{ $total['label'] }}</h3>
                            <dl>
                                <div>
                                    <dt>Qty</dt>
                                    <dd>{{ $formatQuantity($total['qty']) }}</dd>
                                </div>
                                <div>
                                    <dt>Nilai</dt>
                                    <dd>Rp {{ $formatMoney($total['nilai']) }}</dd>
                                </div>
                            </dl>
                        </article>
                    @endforeach
                </div>

                <div class="hpp-daily-mobile-list">
                    @foreach ($histories as $history)
                        <article class="hpp-daily-card">
                            <header>
                                <div>
                                    <span
                                        class="hpp-daily-code">{{ $history->barang?->kode ?? 'Barang diarsipkan' }}</span>
                                    <h3>{{ $history->barang?->nama ?? 'Barang tidak tersedia' }}</h3>
                                    <span
                                        class="hpp-daily-category">{{ $history->barang?->kategori?->nama ?? 'Umum' }}</span>
                                    @if ($history->is_carry_forward)
                                        <span class="hpp-daily-carry-badge">Saldo dibawa dari
                                            {{ $history->tanggal_efektif->translatedFormat('d M Y') }}</span>
                                    @endif
                                </div>
                                @if ($history->has_multi_cost_warning)
                                    <span class="hpp-daily-warning"
                                        title="Harga penerimaan berbeda dalam satu hari; HPP mengikuti Cost baris pertama sesuai rumus Excel.">Multi-harga</span>
                                @endif
                                @if ($history->has_stok_drift)
                                    <span class="hpp-daily-drift-badge"
                                        title="Qty akhir HPP ({{ $formatQuantity($history->qty_akhir) }}) berbeda dari saldo stok unit ({{ $formatQuantity($history->unit_stok_qty_aktual) }}). Perlu hitung ulang atau cek mutasi.">Selisih
                                        Stok</span>
                                @endif
                            </header>
                            <dl>
                                <div>
                                    <dt>Qty awal</dt>
                                    <dd>{{ $formatQuantity($history->qty_awal) }}</dd>
                                </div>
                                <div>
                                    <dt>HPP awal</dt>
                                    <dd>Rp {{ $formatMoney($history->hpp_awal, 4) }}</dd>
                                </div>
                                <div>
                                    <dt>Nilai awal</dt>
                                    <dd>Rp {{ $formatMoney($history->nilai_awal) }}</dd>
                                </div>
                                <div>
                                    <dt>Qty masuk</dt>
                                    <dd>{{ $formatQuantity($history->qty_beli) }}</dd>
                                </div>
                                <div>
                                    <dt>Cost VLOOKUP (T)</dt>
                                    <dd>{{ $history->cost_vlookup !== null ? 'Rp ' . $formatMoney($history->cost_vlookup, 4) : '—' }}
                                    </dd>
                                </div>
                                <div>
                                    <dt>Nilai masuk</dt>
                                    <dd>Rp {{ $formatMoney($history->nilai_beli) }}</dd>
                                </div>
                                <div>
                                    <dt>Qty koreksi</dt>
                                    <dd>{{ $formatQuantity($history->qty_koreksi) }}</dd>
                                </div>
                                <div>
                                    <dt>Nilai koreksi</dt>
                                    <dd>Rp {{ $formatMoney($history->nilai_koreksi) }}</dd>
                                </div>
                                <div>
                                    <dt>Qty tersedia</dt>
                                    <dd>{{ $formatQuantity($history->qty_tersedia) }}</dd>
                                </div>
                                <div>
                                    <dt>Nilai tersedia</dt>
                                    <dd>Rp {{ $formatMoney($history->nilai_tersedia) }}</dd>
                                </div>
                                <div class="is-highlight">
                                    <dt>{{ $history->is_carry_forward ? 'HPP dibawa' : 'HPP harian' }}</dt>
                                    <dd>Rp {{ $formatMoney($history->hpp_harian, 4) }}</dd>
                                </div>
                                <div>
                                    <dt>Qty keluar</dt>
                                    <dd>{{ $formatQuantity($history->qty_keluar) }}</dd>
                                </div>
                                <div>
                                    <dt>Nilai keluar</dt>
                                    <dd>Rp {{ $formatMoney($history->nilai_keluar) }}</dd>
                                </div>
                                <div>
                                    <dt>Qty akhir</dt>
                                    <dd>{{ $formatQuantity($history->qty_akhir) }}</dd>
                                </div>
                                <div>
                                    <dt>HPP akhir</dt>
                                    <dd>Rp {{ $formatMoney($history->hpp_harian, 4) }}</dd>
                                </div>
                                <div>
                                    <dt>Nilai akhir</dt>
                                    <dd>Rp {{ $formatMoney($history->nilai_akhir) }}</dd>
                                </div>
                                <div>
                                    <dt>Qty fisik</dt>
                                    <dd>
                                        {{ $history->qty_fisik_opname !== null ? $formatQuantity($history->qty_fisik_opname) : '—' }}
                                    </dd>
                                    @if ($history->nomor_opname)
                                        <small class="hpp-daily-opname-reference">{{ $history->nomor_opname }}</small>
                                    @endif
                                </div>
                                <div>
                                    <dt>Selisih opname</dt>
                                    <dd>
                                        {{ $history->selisih_qty_opname !== null ? $formatQuantity($history->selisih_qty_opname) : '—' }}
                                    </dd>
                                </div>
                                <div>
                                    <dt>Nilai selisih</dt>
                                    <dd>
                                        {{ $history->nilai_selisih_opname !== null ? 'Rp ' . $formatMoney($history->nilai_selisih_opname) : '—' }}
                                    </dd>
                                </div>
                            </dl>
                            @include('unit-bisnis.stok._hpp-history-detail', [
                                'history' => $history,
                                'formatMoney' => $formatMoney,
                            ])
                        </article>
                    @endforeach
                </div>

                <div class="hpp-daily-table-wrap">
                    <table class="hpp-daily-table">
                        <caption class="sr-only">Rincian HPP harian per barang untuk tanggal {{ $tanggal }}</caption>
                        <thead>
                            <tr>
                                <th rowspan="2" scope="col">Barang</th>
                                <th colspan="3" scope="colgroup">Saldo Awal</th>
                                <th colspan="3" scope="colgroup">Masuk (Excel: Pembelian)</th>
                                <th colspan="2" scope="colgroup">Koreksi</th>
                                <th colspan="2" scope="colgroup">Tersedia</th>
                                <th rowspan="2" scope="col">HPP Harian</th>
                                <th colspan="2" scope="colgroup">Keluar</th>
                                <th colspan="3" scope="colgroup">Saldo Akhir</th>
                                <th colspan="3" scope="colgroup">Opname</th>
                            </tr>
                            <tr>
                                <th scope="col">Qty</th>
                                <th scope="col">HPP</th>
                                <th scope="col">Nilai</th>
                                <th scope="col">Qty (S)</th>
                                <th scope="col">Cost VLOOKUP (T)</th>
                                <th scope="col">Nilai (U)</th>
                                <th scope="col">Qty</th>
                                <th scope="col">Nilai</th>
                                <th scope="col">Qty</th>
                                <th scope="col">Nilai</th>
                                <th scope="col">Qty</th>
                                <th scope="col">Nilai</th>
                                <th scope="col">Qty</th>
                                <th scope="col">HPP</th>
                                <th scope="col">Nilai</th>
                                <th scope="col">Qty fisik</th>
                                <th scope="col">Selisih qty</th>
                                <th scope="col">Nilai selisih</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($histories as $history)
                                <tr>
                                    <th scope="row">
                                        <span class="hpp-daily-code">{{ $history->barang?->kode ?? 'Diarsipkan' }}</span>
                                        <span
                                            class="hpp-daily-item-name">{{ $history->barang?->nama ?? 'Barang tidak tersedia' }}</span>
                                        @if ($history->is_carry_forward)
                                            <span class="hpp-daily-carry-badge">Saldo dibawa dari
                                                {{ $history->tanggal_efektif->translatedFormat('d M Y') }}</span>
                                        @endif
                                        @if ($history->has_multi_cost_warning)
                                            <span class="hpp-daily-warning"
                                                title="Harga penerimaan berbeda dalam satu hari; HPP mengikuti Cost baris pertama sesuai rumus Excel.">Multi-harga</span>
                                        @endif
                                        @if ($history->has_stok_drift)
                                            <span class="hpp-daily-drift-badge"
                                                title="Qty akhir HPP ({{ $formatQuantity($history->qty_akhir) }}) berbeda dari saldo stok unit ({{ $formatQuantity($history->unit_stok_qty_aktual) }}). Perlu hitung ulang atau cek mutasi.">Selisih
                                                Stok</span>
                                        @endif
                                        @include('unit-bisnis.stok._hpp-history-detail', [
                                            'history' => $history,
                                            'formatMoney' => $formatMoney,
                                        ])
                                    </th>
                                    <td>{{ $formatQuantity($history->qty_awal) }}</td>
                                    <td>Rp {{ $formatMoney($history->hpp_awal, 4) }}</td>
                                    <td>Rp {{ $formatMoney($history->nilai_awal) }}</td>
                                    <td>{{ $formatQuantity($history->qty_beli) }}</td>
                                    <td>{{ $history->cost_vlookup !== null ? 'Rp ' . $formatMoney($history->cost_vlookup, 4) : '—' }}
                                    </td>
                                    <td>Rp {{ $formatMoney($history->nilai_beli) }}</td>
                                    <td>{{ $formatQuantity($history->qty_koreksi) }}</td>
                                    <td>Rp {{ $formatMoney($history->nilai_koreksi) }}</td>
                                    <td>{{ $formatQuantity($history->qty_tersedia) }}</td>
                                    <td>Rp {{ $formatMoney($history->nilai_tersedia) }}</td>
                                    <td class="hpp-daily-highlight">
                                        {{ $history->is_carry_forward ? 'HPP dibawa: ' : '' }}Rp
                                        {{ $formatMoney($history->hpp_harian, 4) }}
                                    </td>
                                    <td>{{ $formatQuantity($history->qty_keluar) }}</td>
                                    <td>Rp {{ $formatMoney($history->nilai_keluar) }}</td>
                                    <td>{{ $formatQuantity($history->qty_akhir) }}</td>
                                    <td>Rp {{ $formatMoney($history->hpp_harian, 4) }}</td>
                                    <td>Rp {{ $formatMoney($history->nilai_akhir) }}</td>
                                    <td>
                                        {{ $history->qty_fisik_opname !== null ? $formatQuantity($history->qty_fisik_opname) : '—' }}
                                        @if ($history->nomor_opname)
                                            <span class="hpp-daily-opname-reference">{{ $history->nomor_opname }}</span>
                                        @endif
                                    </td>
                                    <td>
                                        {{ $history->selisih_qty_opname !== null ? $formatQuantity($history->selisih_qty_opname) : '—' }}
                                    </td>
                                    <td>
                                        {{ $history->nilai_selisih_opname !== null ? 'Rp ' . $formatMoney($history->nilai_selisih_opname) : '—' }}
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                @if ($histories->hasPages())
                    <footer class="hpp-daily-pagination">
                        {{ $histories->links() }}
                    </footer>
                @endif
            @endif
        </section>
        @endif
    </main>
@endsection
