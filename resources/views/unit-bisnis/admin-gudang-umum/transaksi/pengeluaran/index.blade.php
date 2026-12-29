@extends('layouts.app')

@section('title', 'Daftar Pengeluaran — ' . $unit->nama)

@section('content')
    @push('styles')
        @vite('resources/css/pages/unit-bisnis/admin-gudang-umum/transaksi.css')
    @endpush

    <div class="gu-transaction-page">
        <x-ui.page-header title="Daftar Pengeluaran Barang" :subtitle="'Pencatatan pengeluaran harian untuk ' . $unit->nama . '. Saldo berkurang saat dokumen diposting.'" :badge="$unit->nama">
            <x-slot:actions>
                <div class="gu-transaction-actions">
                    <a class="sigma-btn sigma-btn-secondary"
                        href="{{ route('unit-bisnis.operasional-gu.index', ['jenis_filter' => 'pengeluaran']) }}">Bukti
                        Fisik</a>
                    @can('admin_gu.lembar_kerja.create')
                        <a class="sigma-btn sigma-btn-primary"
                            href="{{ route('unit-bisnis.admin-gu.transaksi.pengeluaran.create') }}">Catat Pengeluaran</a>
                    @endcan
                </div>
            </x-slot:actions>
        </x-ui.page-header>

        <form method="GET" class="gu-transaction-toolbar" role="search">
            <div class="gu-transaction-field">
                <label for="issue-search">Cari pengeluaran</label>
                <input id="issue-search" class="sigma-input" type="search" name="q" value="{{ $filters['q'] ?? '' }}"
                    placeholder="Nomor, barang, divisi">
            </div>
            <div class="gu-transaction-field">
                <label for="issue-status">Status</label>
                <select id="issue-status" class="sigma-select" name="status">
                    <option value="">Semua status</option>
                    @foreach (['draft' => 'Draft', 'menunggu_rekonsiliasi' => 'Menunggu rekonsiliasi', 'posted' => 'Posted', 'reversed' => 'Direversal', 'dibatalkan' => 'Dibatalkan'] as $value => $label)
                        <option value="{{ $value }}" @selected(($filters['status'] ?? '') === $value)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div class="gu-transaction-field">
                <label for="issue-from">Dari tanggal</label>
                <input id="issue-from" class="sigma-input" type="date" name="dari"
                    value="{{ $filters['dari'] ?? '' }}">
            </div>
            <div class="gu-transaction-field">
                <label for="issue-until">Sampai tanggal</label>
                <input id="issue-until" class="sigma-input" type="date" name="sampai"
                    value="{{ $filters['sampai'] ?? '' }}">
            </div>
            <div class="gu-transaction-actions">
                <button class="sigma-btn sigma-btn-primary" type="submit">Terapkan</button>
                <a class="sigma-btn sigma-btn-secondary"
                    href="{{ route('unit-bisnis.admin-gu.transaksi.pengeluaran.index') }}">Reset</a>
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
            @forelse ($pengeluarans as $pengeluaran)
                <article class="gu-transaction-card">
                    <div class="gu-transaction-card-heading">
                        <div>
                            <h3>{{ $pengeluaran->nomor_pengeluaran }}</h3>
                            <div class="gu-transaction-card-meta">
                                <span>{{ $pengeluaran->tanggal_pengeluaran?->format('d/m/Y') }}</span>
                                <span>{{ $pengeluaran->nomor_bukti_asal ?: 'Tanpa nomor bukti asal' }}</span>
                                <span>{{ $pengeluaran->pencatat?->name ?: 'Pencatat tidak tersedia' }}</span>
                            </div>
                        </div>
                        <x-ui.status-badge :status="$pengeluaran->status" />
                    </div>

                    <div class="gu-transaction-detail-list">
                        @foreach ($pengeluaran->details as $detail)
                            <div class="gu-transaction-detail-row">
                                <span>
                                    {{ $detail->barang?->nama ?? 'Barang tidak tersedia' }}
                                    <small class="block text-slate-500">
                                        {{ $detail->divisiPeminta?->nama ?? 'Divisi tidak tersedia' }}
                                        @if ($detail->kategori_penggunaan)
                                            · {{ ucfirst(str_replace('_', ' ', $detail->kategori_penggunaan)) }}
                                        @endif
                                        @if (in_array($pengeluaran->status, ['posted', 'reversed'], true))
                                            · HPP Rp
                                            {{ number_format((float) ($detail->hpp_unit_saat_transaksi ?? 0), 2, ',', '.') }}
                                            · Nilai Rp
                                            {{ number_format((float) ($detail->nilai_pengeluaran ?? 0), 0, ',', '.') }}
                                        @endif
                                    </small>
                                </span>
                                <span>{{ number_format((float) $detail->qty, 3, ',', '.') }}
                                    {{ $detail->barang?->satuan?->nama }}</span>
                            </div>
                        @endforeach
                    </div>

                    @if ($pengeluaran->status === 'reversed')
                        <p class="gu-transaction-note">Direversal {{ $pengeluaran->reversed_at?->format('d/m/Y H:i') }}:
                            {{ $pengeluaran->reversal_reason }}</p>
                    @endif

                    @if ($pengeluaran->catatan)
                        <p class="gu-transaction-note">{{ $pengeluaran->catatan }}</p>
                    @endif

                    <div class="gu-transaction-actions">
                        <a class="sigma-btn sigma-btn-secondary"
                            href="{{ route('unit-bisnis.admin-gu.transaksi.pengeluaran.show', $pengeluaran) }}">Lihat
                            Detail &amp; Cetak</a>
                        @can('admin_gu.lembar_kerja.create')
                            @if (in_array($pengeluaran->status, ['draft', 'menunggu_rekonsiliasi'], true))
                                <form method="POST"
                                    action="{{ route('unit-bisnis.admin-gu.transaksi.pengeluaran.post', $pengeluaran) }}">
                                    @csrf
                                    <button class="sigma-btn sigma-btn-primary" type="submit">Posting Pengeluaran</button>
                                </form>
                                <details>
                                    <summary class="sigma-btn sigma-btn-secondary">Batalkan Draft</summary>
                                    <form method="POST"
                                        action="{{ route('unit-bisnis.admin-gu.transaksi.pengeluaran.reject', $pengeluaran) }}"
                                        class="gu-transaction-page">
                                        @csrf
                                        <div class="gu-transaction-field">
                                            <label for="reject-{{ $pengeluaran->id }}">Alasan pembatalan</label>
                                            <input id="reject-{{ $pengeluaran->id }}" class="sigma-input" name="alasan"
                                                minlength="3" maxlength="500" required>
                                        </div>
                                        <button class="sigma-btn sigma-btn-ghost-danger" type="submit">Batalkan tanpa mutasi
                                            stok</button>
                                    </form>
                                </details>
                            @endif
                        @endcan
                    </div>
                </article>
            @empty
                <x-ui.empty-state title="Belum ada pengeluaran yang cocok"
                    description="Ubah filter atau catat transaksi pengeluaran baru.">
                    <a class="sigma-btn sigma-btn-secondary"
                        href="{{ route('unit-bisnis.admin-gu.transaksi.pengeluaran.index') }}">Hapus filter</a>
                </x-ui.empty-state>
            @endforelse
        </div>

        @if ($pengeluarans->hasPages())
            <div>{{ $pengeluarans->links() }}</div>
        @endif
    </div>
@endsection
