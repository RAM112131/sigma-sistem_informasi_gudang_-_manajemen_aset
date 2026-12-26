@extends('layouts.app')

@section('title', 'Daftar Pengembalian — ' . $unit->nama)

@section('content')
    @push('styles')
        @vite('resources/css/pages/unit-bisnis/admin-gudang-umum/transaksi.css')
    @endpush

    <div class="gu-transaction-page">
        <x-ui.page-header title="Daftar Retur / Pengembalian Barang Sisa" :subtitle="'Pengembalian barang ke ' . $unit->nama . '. Qty rusak/karantina tidak menambah stok.'" :badge="$unit->nama">
            <x-slot:actions>
                @can('admin_gu.pengembalian.create')
                    <a class="sigma-btn sigma-btn-primary"
                        href="{{ route('unit-bisnis.admin-gu.transaksi.pengembalian.create') }}">Catat Pengembalian</a>
                @endcan
            </x-slot:actions>
        </x-ui.page-header>

        <div class="gu-transaction-note">
            Alur: draft → diperiksa → posted. Posting membutuhkan permission khusus <strong>pengembalian.post</strong>
            dan hanya qty layak pakai yang dikembalikan ke saldo.
        </div>

        <form method="GET" class="gu-transaction-toolbar" role="search">
            <div class="gu-transaction-field">
                <label for="return-search">Cari pengembalian</label>
                <input id="return-search" class="sigma-input" type="search" name="q"
                    value="{{ $filters['q'] ?? '' }}" placeholder="Nomor, barang, atau pengeluaran asal">
            </div>
            <div class="gu-transaction-field">
                <label for="return-status">Status</label>
                <select id="return-status" class="sigma-select" name="status">
                    <option value="">Semua status</option>
                    @foreach (['draft' => 'Draft', 'diperiksa' => 'Diperiksa', 'posted' => 'Posted'] as $value => $label)
                        <option value="{{ $value }}" @selected(($filters['status'] ?? '') === $value)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div class="gu-transaction-actions">
                <button class="sigma-btn sigma-btn-primary" type="submit">Terapkan</button>
                <a class="sigma-btn sigma-btn-secondary"
                    href="{{ route('unit-bisnis.admin-gu.transaksi.pengembalian.index') }}">Reset</a>
            </div>
        </form>

        <div class="gu-transaction-cards">
            @forelse ($pengembalians as $pengembalian)
                <article class="gu-transaction-card">
                    <div class="gu-transaction-card-heading">
                        <div>
                            <h3>{{ $pengembalian->nomor_pengembalian }}</h3>
                            <div class="gu-transaction-card-meta">
                                <span>{{ $pengembalian->tanggal_pengembalian?->format('d/m/Y') }}</span>
                                <span>Asal:
                                    {{ $pengembalian->pengeluaranAsal?->nomor_pengeluaran ?? 'Tidak tersedia' }}</span>
                                <span>Oleh: {{ $pengembalian->dikembalikan_oleh_nama ?: 'Tidak diisi' }}</span>
                            </div>
                        </div>
                        <x-ui.status-badge :status="$pengembalian->status" />
                    </div>

                    <div class="gu-transaction-detail-list">
                        @foreach ($pengembalian->details as $detail)
                            <div class="gu-transaction-detail-row">
                                <span>{{ $detail->barang?->nama ?? 'Barang tidak tersedia' }}
                                    <small>{{ ucfirst($detail->kondisi) }} · layak
                                        {{ number_format((float) $detail->qty_layak_pakai, 3, ',', '.') }}
                                        · rusak/karantina
                                        {{ number_format((float) $detail->qty_rusak, 3, ',', '.') }}</small>
                                </span>
                                <span>{{ number_format((float) $detail->qty_dikembalikan, 3, ',', '.') }}</span>
                            </div>
                        @endforeach
                    </div>

                    @if ($pengembalian->catatan)
                        <p class="gu-transaction-note">{{ $pengembalian->catatan }}</p>
                    @endif

                    <div class="gu-transaction-card-meta">
                        <span>Pencatat: {{ $pengembalian->pencatat?->name ?? '-' }}</span>
                        <span>Pemeriksa: {{ $pengembalian->pemeriksa?->name ?? 'Belum diperiksa' }}</span>
                    </div>

                    @can('admin_gu.pengembalian.create')
                        @if ($pengembalian->status === 'draft')
                            <form method="POST"
                                action="{{ route('unit-bisnis.admin-gu.transaksi.pengembalian.inspect', $pengembalian) }}">
                                @csrf
                                @method('PATCH')
                                <button class="sigma-btn sigma-btn-secondary" type="submit">Tandai Diperiksa</button>
                            </form>
                        @endif
                    @endcan

                    @can('pengembalian.post')
                        @if ($pengembalian->status === 'diperiksa')
                            <form method="POST"
                                action="{{ route('unit-bisnis.admin-gu.transaksi.pengembalian.post', $pengembalian) }}">
                                @csrf
                                <button class="sigma-btn sigma-btn-primary" type="submit">Posting Pengembalian</button>
                            </form>
                        @endif
                    @endcan
                </article>
            @empty
                <x-ui.empty-state title="Belum ada pengembalian yang cocok"
                    description="Catat pengembalian dengan referensi pengeluaran yang sudah posted.">
                    @can('admin_gu.pengembalian.create')
                        <a class="sigma-btn sigma-btn-secondary"
                            href="{{ route('unit-bisnis.admin-gu.transaksi.pengembalian.create') }}">Catat Pengembalian</a>
                    @endcan
                </x-ui.empty-state>
            @endforelse
        </div>

        @if ($pengembalians->hasPages())
            <div>{{ $pengembalians->links() }}</div>
        @endif
    </div>
@endsection
