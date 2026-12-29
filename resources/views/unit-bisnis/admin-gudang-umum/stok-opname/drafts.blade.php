@extends('layouts.app')

@section('title', 'Draf Stok Opname — ' . config('app.name', 'SIGMA'))
@section('mobile_title', 'Draf Opname')

@push('styles')
    @vite('resources/css/pages/unit-bisnis/admin-gudang-umum/stok-opname/index.css')
@endpush

@section('content')
    <div class="stocktake-page">
        <header class="stocktake-header">
            <div>
                <h1>Draf Stok Opname</h1>
                <p>Draf belum mengubah saldo stok. Pilih periode untuk melanjutkan hitungan.</p>
            </div>
        </header>

        @include('unit-bisnis.admin-gudang-umum.stok-opname._tabs', ['activeTab' => 'drafts'])

        @if ($errors->any())
            <x-ui.alert type="danger" title="Draf tidak dapat dihapus">
                <ul>
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </x-ui.alert>
        @endif

        <section class="stocktake-panel" aria-labelledby="stocktake-drafts-title">
            <header class="stocktake-panel-head">
                <h2 id="stocktake-drafts-title">Draf Tersimpan</h2>
                <span class="stocktake-pill is-primary">{{ number_format($drafts->total()) }} draf</span>
            </header>

            @if ($drafts->isEmpty())
                <x-ui.empty-state title="Belum ada draf opname"
                    description="Draf muncul setelah hitungan fisik disimpan." />
            @else
                {{-- Mobile compact divider list (< 768px) --}}
                <div class="stocktake-mobile-cards" role="list" aria-label="Daftar draf opname">
                    @foreach ($drafts as $draft)
                        @php
                            $totalDetails = (int) $draft->details_count;
                            $countedDetails = (int) $draft->counted_details_count;
                            $progress = $totalDetails === 0 ? 0 : round(($countedDetails / $totalDetails) * 100, 1);
                            $periodLabel = $draft->periode->locale('id')->translatedFormat('F Y');
                            $unitName = $draft->unitBisnis?->nama ?? $activeUnit?->nama ?? 'Gudang Umum';
                        @endphp
                        <article class="stocktake-mobile-row" role="listitem">
                            <div class="stocktake-mobile-row-head">
                                <div class="stocktake-mobile-title">
                                    <strong>{{ $periodLabel }}</strong>
                                    <small>{{ $unitName }} · {{ $draft->nomor_opname }}</small>
                                </div>
                                <span class="stocktake-pill is-primary">{{ number_format($progress, 0, ',', '.') }}%</span>
                            </div>

                            <div class="stocktake-progress is-full">
                                <div class="stocktake-progress-label">
                                    <span>{{ number_format($countedDetails) }} / {{ number_format($totalDetails) }} barang dihitung</span>
                                </div>
                                <div class="stocktake-progress-track">
                                    <div class="stocktake-progress-value" style="width: {{ $progress }}%"></div>
                                </div>
                            </div>

                            <div class="stocktake-mobile-row-actions">
                                <a href="{{ route('unit-bisnis.admin-gu.stok-opname.index', ['periode' => $draft->periode->format('Y-m')]) }}"
                                    class="btn btn-primary">
                                    Lanjutkan
                                </a>
                                @if (auth()->user()?->can('admin_gu.stok_opname.update'))
                                    <form method="POST"
                                        action="{{ route('unit-bisnis.admin-gu.stok-opname.destroy-draft', $draft) }}"
                                        onsubmit="return confirm('Hapus draf opname periode {{ $periodLabel }} beserta seluruh hitungannya?')">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="btn btn-danger"
                                            aria-label="Hapus draf {{ $periodLabel }}">Hapus</button>
                                    </form>
                                @endif
                            </div>
                        </article>
                    @endforeach
                </div>

                {{-- Desktop table (>= 768px) --}}
                <div class="table-responsive stocktake-desktop-table">
                    <table class="data-table stocktake-table stocktake-list-table">
                        <thead>
                            <tr>
                                <th class="is-index">No</th>
                                <th>Periode</th>
                                <th>Unit</th>
                                <th>Progres</th>
                                <th class="is-actions">Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($drafts as $draft)
                                @php
                                    $totalDetails = (int) $draft->details_count;
                                    $countedDetails = (int) $draft->counted_details_count;
                                    $progress = $totalDetails === 0 ? 0 : round(($countedDetails / $totalDetails) * 100, 1);
                                    $periodLabel = $draft->periode->locale('id')->translatedFormat('F Y');
                                @endphp
                                <tr>
                                    <td class="is-index">{{ ($drafts->firstItem() ?? 1) + $loop->index }}</td>
                                    <td>
                                        <span class="stocktake-item-name">{{ $periodLabel }}</span>
                                        <span class="stocktake-item-meta">{{ $draft->nomor_opname }}</span>
                                    </td>
                                    <td>{{ $draft->unitBisnis?->nama ?? $activeUnit?->nama ?? 'Gudang Umum' }}</td>
                                    <td>
                                        <div class="stocktake-progress">
                                            <div class="stocktake-progress-label">
                                                <span>{{ number_format($countedDetails) }} /
                                                    {{ number_format($totalDetails) }} barang</span>
                                                <span>{{ number_format($progress, 1, ',', '.') }}%</span>
                                            </div>
                                            <div class="stocktake-progress-track">
                                                <div class="stocktake-progress-value"
                                                    style="width: {{ $progress }}%"></div>
                                            </div>
                                        </div>
                                    </td>
                                    <td class="is-actions">
                                        <div class="stocktake-row-actions">
                                            <a href="{{ route('unit-bisnis.admin-gu.stok-opname.index', ['periode' => $draft->periode->format('Y-m')]) }}"
                                                class="btn btn-primary btn-sm">
                                                Lanjutkan
                                            </a>
                                            @if (auth()->user()?->can('admin_gu.stok_opname.update'))
                                                <form method="POST"
                                                    action="{{ route('unit-bisnis.admin-gu.stok-opname.destroy-draft', $draft) }}"
                                                    onsubmit="return confirm('Hapus draf opname periode {{ $periodLabel }} beserta seluruh hitungannya?')">
                                                    @csrf
                                                    @method('DELETE')
                                                    <button type="submit" class="btn btn-danger btn-sm">Hapus</button>
                                                </form>
                                            @endif
                                        </div>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                @if ($drafts->hasPages())
                    <div class="stocktake-pagination">{{ $drafts->links() }}</div>
                @endif
            @endif
        </section>
    </div>
@endsection
