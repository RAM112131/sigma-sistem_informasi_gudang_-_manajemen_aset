@extends('layouts.app')

@section('title', 'Monitoring Transaksi GU — ' . $unit->nama)

@section('content')
    <div class="sigma-stack">
        <x-ui.page-header title="Monitoring Penerimaan & Pengeluaran GU" :subtitle="'Riwayat transaksi resmi yang dicatat Admin GU pada ' .
            $unit->nama .
            '. Halaman ini bersifat read-only.'" badge="Read-Only">
            @if ($canReportPhysical)
                <x-slot:actions>
                    <a href="{{ route('unit-bisnis.operasional-gu.index', ['jenis' => 'penerimaan']) }}"
                        class="sigma-btn sigma-btn-secondary">
                        Laporkan Aktivitas Fisik
                    </a>
                </x-slot:actions>
            @endif
        </x-ui.page-header>

        <nav class="sigma-tabs overflow-x-auto" aria-label="Jenis transaksi Gudang Umum">
            @if ($canReadPenerimaan)
                <a href="{{ route('unit-bisnis.recording-gu.monitoring.index', ['tab' => 'penerimaan']) }}"
                    class="sigma-tab whitespace-nowrap {{ $tab === 'penerimaan' ? 'is-active' : '' }}"
                    @if ($tab === 'penerimaan') aria-current="page" @endif>
                    Penerimaan ({{ $penerimaans->total() }})
                </a>
            @endif
            @if ($canReadPengeluaran)
                <a href="{{ route('unit-bisnis.recording-gu.monitoring.index', ['tab' => 'pengeluaran']) }}"
                    class="sigma-tab whitespace-nowrap {{ $tab === 'pengeluaran' ? 'is-active' : '' }}"
                    @if ($tab === 'pengeluaran') aria-current="page" @endif>
                    Pengeluaran ({{ $pengeluarans->total() }})
                </a>
            @endif
        </nav>

        @if ($tab === 'penerimaan')
            <x-ui.card title="Penerimaan Resmi GU" subtitle="Transaksi dan jumlah yang dicatat Admin GU." :flush="true">
                <div class="sigma-mobile-list">
                    @forelse ($penerimaans as $receipt)
                        <article class="sigma-mobile-item sigma-stack-sm">
                            <div class="flex flex-wrap items-start justify-between gap-2">
                                <div>
                                    <p class="font-bold">{{ $receipt->nomor_penerimaan }}</p>
                                    <p class="sigma-meta-line mt-1">
                                        {{ $receipt->tanggal_penerimaan?->format('d/m/Y') ?? '-' }} ·
                                        {{ $receipt->supplier?->nama ?? ($receipt->sumber_penerimaan === 'store' ? 'Pengeluaran Store' : '-') }}
                                    </p>
                                </div>
                                <x-ui.status-badge :status="$receipt->status" />
                            </div>
                            <p class="sigma-meta-line">
                                Pelaksana fisik: {{ $receipt->pelaksanaFisik?->name ?? 'Belum dicatat' }}
                            </p>
                            <div class="sigma-kv-box">
                                @foreach ($receipt->details as $detail)
                                    <span class="truncate">{{ $detail->barang?->nama ?? '-' }}</span>
                                    <span class="sigma-text-right font-bold tabular-nums">
                                        {{ number_format((float) $detail->qty_real, 2, ',', '.') }}
                                        {{ $detail->satuan?->nama ?? '' }}
                                    </span>
                                @endforeach
                            </div>
                        </article>
                    @empty
                        <x-ui.empty-state title="Belum ada transaksi penerimaan GU" />
                    @endforelse
                </div>
                @if ($penerimaans->hasPages())
                    <x-slot:footer>{{ $penerimaans->links() }}</x-slot:footer>
                @endif
            </x-ui.card>
        @else
            <x-ui.card title="Pengeluaran Resmi GU" subtitle="Transaksi resmi berikut diposting oleh Admin GU."
                :flush="true">
                @if ($kategoriPenggunaan === 'produksi')
                    <div class="px-4 pt-4">
                        <x-ui.alert type="info" title="Filter Pengeluaran Produksi">
                            Data difilter dari transaksi pengeluaran GU yang sama berdasarkan klasifikasi
                            <strong>Produksi</strong>.
                            <a href="{{ route('unit-bisnis.recording-gu.monitoring.index', ['tab' => 'pengeluaran']) }}"
                                class="ml-1 font-semibold underline">Tampilkan semua pengeluaran</a>
                        </x-ui.alert>
                    </div>
                @endif
                <div class="sigma-mobile-list">
                    @forelse ($pengeluarans as $issue)
                        <article class="sigma-mobile-item sigma-stack-sm">
                            <div class="flex flex-wrap items-start justify-between gap-2">
                                <div>
                                    <p class="font-bold">{{ $issue->nomor_pengeluaran }}</p>
                                    <p class="sigma-meta-line mt-1">
                                        {{ $issue->tanggal_pengeluaran?->format('d/m/Y') ?? '-' }}
                                        · Pelaksana {{ $issue->pelaksanaFisik?->name ?? '-' }}
                                    </p>
                                </div>
                                <x-ui.status-badge :status="$issue->status" />
                            </div>
                            <div class="sigma-kv-box">
                                @foreach ($issue->details as $detail)
                                    <span class="truncate">
                                        {{ $detail->barang?->nama ?? '-' }}
                                        · {{ $detail->divisiPeminta?->nama ?? 'Divisi belum dicatat' }}
                                        @if ($detail->kategori_penggunaan)
                                            · {{ str($detail->kategori_penggunaan)->replace('_', ' ')->title() }}
                                        @endif
                                    </span>
                                    <span class="sigma-text-right font-bold tabular-nums">
                                        {{ number_format((float) $detail->qty, 2, ',', '.') }}
                                        {{ $detail->satuan?->nama ?? '' }}
                                    </span>
                                @endforeach
                            </div>
                        </article>
                    @empty
                        <x-ui.empty-state title="Belum ada transaksi pengeluaran GU" />
                    @endforelse
                </div>
                @if ($pengeluarans->hasPages())
                    <x-slot:footer>{{ $pengeluarans->links() }}</x-slot:footer>
                @endif
            </x-ui.card>
        @endif
    </div>
@endsection
