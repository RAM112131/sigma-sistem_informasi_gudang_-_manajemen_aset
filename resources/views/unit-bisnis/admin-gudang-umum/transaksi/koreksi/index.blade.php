@extends('layouts.app')

@section('title', 'Pencarian Koreksi & Reversal — ' . $unit->nama)

@section('content')
    @push('styles')
        @vite('resources/css/pages/unit-bisnis/admin-gudang-umum/transaksi.css')
    @endpush

    <div class="gu-transaction-page">
        <x-ui.page-header title="Koreksi & Reversal" :subtitle="'Cari transaksi penerimaan atau pengeluaran posted pada ' . $unit->nama . '.'" :badge="$unit->nama">
            <x-slot:actions>
                <a class="sigma-btn sigma-btn-secondary"
                    href="{{ route('unit-bisnis.admin-gu.transaksi.koreksi.history') }}">Riwayat reversal</a>
                @can('admin_gu.koreksi.reverse')
                    <a class="sigma-btn sigma-btn-primary"
                        href="{{ route('unit-bisnis.admin-gu.transaksi.koreksi.create') }}">Aksi reversal</a>
                @endcan
            </x-slot:actions>
        </x-ui.page-header>

        <div class="gu-transaction-note">
            Reversal membuat mutasi pembalik baru dan mempertahankan jejak transaksi asal. Penerimaan yang berasal dari
            Store
            tidak dibalik dari sisi GU karena pasangan mutasi Store perlu diselesaikan bersama.
        </div>

        <form method="GET" class="gu-transaction-toolbar" role="search">
            <div class="gu-transaction-field">
                <label for="correction-search">Cari dokumen</label>
                <input id="correction-search" class="sigma-input" type="search" name="q"
                    value="{{ $filters['q'] ?? '' }}" placeholder="Nomor atau catatan">
            </div>
            <div class="gu-transaction-field">
                <label for="correction-type">Jenis dokumen</label>
                <select id="correction-type" class="sigma-select" name="jenis">
                    <option value="">Penerimaan & pengeluaran</option>
                    <option value="penerimaan" @selected(($filters['jenis'] ?? '') === 'penerimaan')>Penerimaan</option>
                    <option value="pengeluaran" @selected(($filters['jenis'] ?? '') === 'pengeluaran')>Pengeluaran</option>
                </select>
            </div>
            <div class="gu-transaction-field">
                <label for="correction-from">Dari tanggal</label>
                <input id="correction-from" class="sigma-input" type="date" name="dari"
                    value="{{ $filters['dari'] ?? '' }}">
            </div>
            <div class="gu-transaction-field">
                <label for="correction-until">Sampai tanggal</label>
                <input id="correction-until" class="sigma-input" type="date" name="sampai"
                    value="{{ $filters['sampai'] ?? '' }}">
            </div>
            <div class="gu-transaction-actions">
                <button class="sigma-btn sigma-btn-primary" type="submit">Cari</button>
                <a class="sigma-btn sigma-btn-secondary"
                    href="{{ route('unit-bisnis.admin-gu.transaksi.koreksi.index') }}">Reset</a>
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
            @forelse ($transactions as $transaction)
                <article class="gu-transaction-card">
                    <div class="gu-transaction-card-heading">
                        <div>
                            <h3>{{ $transaction->nomor }}</h3>
                            <div class="gu-transaction-card-meta">
                                <span>{{ ucfirst($transaction->jenis) }}</span>
                                <span>{{ \Illuminate\Support\Carbon::parse($transaction->tanggal)->format('d/m/Y') }}</span>
                                <span>Sumber: {{ $transaction->sumber ?: '-' }}</span>
                            </div>
                        </div>
                        <span class="sigma-page-badge">Posted</span>
                    </div>
                    @if ($transaction->catatan)
                        <p class="gu-transaction-note">{{ $transaction->catatan }}</p>
                    @endif
                    @can('admin_gu.koreksi.reverse')
                        <a class="sigma-btn sigma-btn-secondary"
                            href="{{ route('unit-bisnis.admin-gu.transaksi.koreksi.create', ['jenis' => $transaction->jenis, 'id' => $transaction->id]) }}">
                            Pilih untuk reversal
                        </a>
                    @endcan
                </article>
            @empty
                <x-ui.empty-state title="Tidak ada transaksi posted yang cocok"
                    description="Reversal hanya tersedia untuk penerimaan dan pengeluaran yang sudah diposting.">
                    <a class="sigma-btn sigma-btn-secondary"
                        href="{{ route('unit-bisnis.admin-gu.transaksi.koreksi.index') }}">Hapus filter</a>
                </x-ui.empty-state>
            @endforelse
        </div>

        @if ($transactions->hasPages())
            <div>{{ $transactions->links() }}</div>
        @endif
    </div>
@endsection
