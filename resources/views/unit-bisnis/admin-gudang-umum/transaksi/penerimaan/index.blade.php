@extends('layouts.app')

@section('title', 'Daftar Penerimaan — ' . $unit->nama)

@section('content')
    @push('styles')
        @vite('resources/css/pages/unit-bisnis/admin-gudang-umum/transaksi.css')
    @endpush

    <div class="gu-transaction-page">
        <x-ui.page-header title="Daftar Penerimaan Barang" :subtitle="'Penerimaan untuk ' . $unit->nama . '. Draft belum memengaruhi saldo stok sampai diposting.'" :badge="$unit->nama">
            <x-slot:actions>
                <div class="gu-transaction-actions">
                    <a class="sigma-btn sigma-btn-secondary"
                        href="{{ route('unit-bisnis.operasional-gu.index', ['jenis_filter' => 'penerimaan']) }}">Bukti
                        Fisik</a>
                    <a class="sigma-btn sigma-btn-secondary"
                        href="{{ route('unit-bisnis.admin-gu.transaksi.penerimaan.store-queue') }}">Antrean Store</a>
                    @can('admin_gu.lembar_kerja.create')
                        <a class="sigma-btn sigma-btn-primary"
                            href="{{ route('unit-bisnis.admin-gu.transaksi.penerimaan.create') }}">Buat Penerimaan</a>
                    @endcan
                </div>
            </x-slot:actions>
        </x-ui.page-header>

        <form method="GET" class="gu-transaction-toolbar" role="search">
            <div class="gu-transaction-field">
                <label for="receipt-search">Cari penerimaan</label>
                <input id="receipt-search" class="sigma-input" type="search" name="q"
                    value="{{ $filters['q'] ?? '' }}" placeholder="Nomor, barang, supplier">
            </div>
            <div class="gu-transaction-field">
                <label for="receipt-status">Status</label>
                <select id="receipt-status" class="sigma-select" name="status">
                    <option value="">Semua status</option>
                    @foreach (['draft' => 'Draft', 'posted' => 'Posted', 'reversed' => 'Direversal', 'dibatalkan' => 'Dibatalkan'] as $value => $label)
                        <option value="{{ $value }}" @selected(($filters['status'] ?? '') === $value)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div class="gu-transaction-field">
                <label for="receipt-source">Sumber</label>
                <select id="receipt-source" class="sigma-select" name="sumber">
                    <option value="">Semua sumber</option>
                    @foreach (['supplier' => 'Supplier', 'store' => 'Store', 'lainnya' => 'Lainnya'] as $value => $label)
                        <option value="{{ $value }}" @selected(($filters['sumber'] ?? '') === $value)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div class="gu-transaction-field">
                <label for="receipt-from">Dari tanggal</label>
                <input id="receipt-from" class="sigma-input" type="date" name="dari"
                    value="{{ $filters['dari'] ?? '' }}">
            </div>
            <div class="gu-transaction-field">
                <label for="receipt-until">Sampai tanggal</label>
                <input id="receipt-until" class="sigma-input" type="date" name="sampai"
                    value="{{ $filters['sampai'] ?? '' }}">
            </div>
            <div class="gu-transaction-actions">
                <button class="sigma-btn sigma-btn-primary" type="submit">Terapkan</button>
                <a class="sigma-btn sigma-btn-secondary"
                    href="{{ route('unit-bisnis.admin-gu.transaksi.penerimaan.index') }}">Reset</a>
            </div>
        </form>

        @if ($errors->any())
            <x-ui.alert type="danger" title="Filter tidak valid">
                <ul>
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </x-ui.alert>
        @endif

        <div class="gu-transaction-cards">
            @forelse ($penerimaans as $penerimaan)
                <article class="gu-transaction-card">
                    <div class="gu-transaction-card-heading">
                        <div>
                            <h3>{{ $penerimaan->nomor_penerimaan }}</h3>
                            <div class="gu-transaction-card-meta">
                                <span>{{ $penerimaan->tanggal_penerimaan?->format('d/m/Y') }}</span>
                                <span>{{ ucfirst($penerimaan->sumber_penerimaan ?? 'lainnya') }}</span>
                                @if ($penerimaan->supplier)
                                    <span>{{ $penerimaan->supplier->nama }}</span>
                                @endif
                                @if ($penerimaan->nomor_po_eksternal)
                                    <span>PO: {{ $penerimaan->nomor_po_eksternal }}</span>
                                @endif
                            </div>
                        </div>
                        <x-ui.status-badge :status="$penerimaan->status" />
                    </div>

                    <div class="gu-transaction-detail-list">
                        @foreach ($penerimaan->details as $detail)
                            <div class="gu-transaction-detail-row">
                                <span>
                                    {{ $detail->barang?->nama ?? $detail->deskripsi_barang }}
                                    <small class="block text-slate-500">
                                        @if ((float) ($detail->qty_receipt ?? 0) > 0 && abs((float) $detail->qty_receipt - (float) $detail->qty_real) > 0.0001)
                                            Receipt {{ number_format((float) $detail->qty_receipt, 3, ',', '.') }} ·
                                        @endif
                                        Cost Rp {{ number_format((float) ($detail->cost ?? 0), 2, ',', '.') }}
                                        @if ((float) ($detail->total_netto ?? 0) > 0)
                                            · Netto Rp {{ number_format((float) $detail->total_netto, 0, ',', '.') }}
                                        @endif
                                    </small>
                                </span>
                                <span>{{ number_format((float) $detail->qty_real, 3, ',', '.') }}
                                    {{ $detail->barang?->satuan?->nama }}</span>
                            </div>
                        @endforeach
                    </div>

                    @if ($penerimaan->status === 'reversed')
                        <p class="gu-transaction-note">Direversal {{ $penerimaan->reversed_at?->format('d/m/Y H:i') }}:
                            {{ $penerimaan->reversal_reason }}</p>
                    @endif

                    <div class="gu-transaction-actions">
                        <a class="sigma-btn sigma-btn-secondary"
                            href="{{ route('unit-bisnis.admin-gu.transaksi.penerimaan.show', $penerimaan) }}">Lihat Detail
                            &amp; Cetak</a>
                        @can('admin_gu.lembar_kerja.create')
                            @if ($penerimaan->status === 'draft')
                                <form method="POST"
                                    action="{{ route('unit-bisnis.admin-gu.transaksi.penerimaan.post', $penerimaan) }}">
                                    @csrf
                                    <button class="sigma-btn sigma-btn-primary" type="submit">Posting ke Stok</button>
                                </form>
                            @endif
                        @endcan
                    </div>
                </article>
            @empty
                <x-ui.empty-state title="Belum ada penerimaan yang cocok"
                    description="Ubah filter atau buat dokumen penerimaan baru.">
                    <a class="sigma-btn sigma-btn-secondary"
                        href="{{ route('unit-bisnis.admin-gu.transaksi.penerimaan.index') }}">Hapus filter</a>
                </x-ui.empty-state>
            @endforelse
        </div>

        @if ($penerimaans->hasPages())
            <div>{{ $penerimaans->links() }}</div>
        @endif
    </div>
@endsection
