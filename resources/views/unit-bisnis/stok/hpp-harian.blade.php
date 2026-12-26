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
                <p>Perhitungan saldo dan harga pokok per barang pada tanggal yang dipilih.</p>
            </div>
        </header>

        <form class="hpp-daily-filter" action="{{ route('unit-bisnis.stok.hpp-harian') }}" method="GET">
            <div class="hpp-daily-filter-field">
                <label for="hpp-daily-date">Tanggal</label>
                <input id="hpp-daily-date" type="date" name="tanggal" value="{{ $tanggal }}" required>
            </div>
            <button class="btn btn-primary" type="submit">Tampilkan HPP</button>
        </form>

        <section class="hpp-daily-results" aria-labelledby="hpp-daily-results-title">
            <div class="hpp-daily-results-heading">
                <div>
                    <h2 id="hpp-daily-results-title">Perhitungan
                        {{ \Illuminate\Support\Carbon::parse($tanggal)->translatedFormat('d F Y') }}</h2>
                    <p>Data berasal dari transaksi persediaan yang telah diposting dan dikalkulasi.</p>
                </div>
                <span class="hpp-daily-count">{{ number_format($histories->total(), 0, ',', '.') }} barang</span>
            </div>

            @if ($histories->isEmpty())
                <div class="hpp-daily-empty" role="status">
                    <strong>Belum ada perhitungan HPP untuk tanggal ini.</strong>
                    <span>HPP harian akan tercatat setelah saldo awal disimpan atau transaksi persediaan pada tanggal
                        tersebut diposting.</span>
                </div>
            @else
                <div class="hpp-daily-mobile-list">
                    @foreach ($histories as $history)
                        <article class="hpp-daily-card">
                            <header>
                                <div>
                                    <span class="hpp-daily-code">{{ $history->barang?->kode ?? 'Barang diarsipkan' }}</span>
                                    <h3>{{ $history->barang?->nama ?? 'Barang tidak tersedia' }}</h3>
                                    <span
                                        class="hpp-daily-category">{{ $history->barang?->kategori?->nama ?? 'Umum' }}</span>
                                </div>
                                @if ($history->has_multi_cost_warning)
                                    <span class="hpp-daily-warning">Multi biaya</span>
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
                                    <dt>Qty beli</dt>
                                    <dd>{{ $formatQuantity($history->qty_beli) }}</dd>
                                </div>
                                <div>
                                    <dt>Nilai beli</dt>
                                    <dd>Rp {{ $formatMoney($history->nilai_beli) }}</dd>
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
                                    <dt>HPP harian</dt>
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
                                    <dt>Nilai akhir</dt>
                                    <dd>Rp {{ $formatMoney($history->nilai_akhir) }}</dd>
                                </div>
                            </dl>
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
                                <th colspan="2" scope="colgroup">Pembelian</th>
                                <th colspan="2" scope="colgroup">Tersedia</th>
                                <th rowspan="2" scope="col">HPP Harian</th>
                                <th colspan="2" scope="colgroup">Keluar</th>
                                <th colspan="2" scope="colgroup">Saldo Akhir</th>
                            </tr>
                            <tr>
                                <th scope="col">Qty</th>
                                <th scope="col">HPP</th>
                                <th scope="col">Nilai</th>
                                <th scope="col">Qty</th>
                                <th scope="col">Nilai</th>
                                <th scope="col">Qty</th>
                                <th scope="col">Nilai</th>
                                <th scope="col">Qty</th>
                                <th scope="col">Nilai</th>
                                <th scope="col">Qty</th>
                                <th scope="col">Nilai</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($histories as $history)
                                <tr>
                                    <th scope="row">
                                        <span class="hpp-daily-code">{{ $history->barang?->kode ?? 'Diarsipkan' }}</span>
                                        <span
                                            class="hpp-daily-item-name">{{ $history->barang?->nama ?? 'Barang tidak tersedia' }}</span>
                                        @if ($history->has_multi_cost_warning)
                                            <span class="hpp-daily-warning">Multi biaya</span>
                                        @endif
                                    </th>
                                    <td>{{ $formatQuantity($history->qty_awal) }}</td>
                                    <td>Rp {{ $formatMoney($history->hpp_awal, 4) }}</td>
                                    <td>Rp {{ $formatMoney($history->nilai_awal) }}</td>
                                    <td>{{ $formatQuantity($history->qty_beli) }}</td>
                                    <td>Rp {{ $formatMoney($history->nilai_beli) }}</td>
                                    <td>{{ $formatQuantity($history->qty_tersedia) }}</td>
                                    <td>Rp {{ $formatMoney($history->nilai_tersedia) }}</td>
                                    <td class="hpp-daily-highlight">Rp {{ $formatMoney($history->hpp_harian, 4) }}</td>
                                    <td>{{ $formatQuantity($history->qty_keluar) }}</td>
                                    <td>Rp {{ $formatMoney($history->nilai_keluar) }}</td>
                                    <td>{{ $formatQuantity($history->qty_akhir) }}</td>
                                    <td>Rp {{ $formatMoney($history->nilai_akhir) }}</td>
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
    </main>
@endsection
