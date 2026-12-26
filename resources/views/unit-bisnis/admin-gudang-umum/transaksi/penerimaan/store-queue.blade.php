@extends('layouts.app')

@section('title', 'Antrean Penerimaan Store — ' . $unit->nama)

@section('content')
    @push('styles')
        @vite('resources/css/pages/unit-bisnis/admin-gudang-umum/transaksi.css')
    @endpush

    <div class="gu-transaction-page">
        <x-ui.page-header title="Antrean Penerimaan dari Store" :subtitle="'Hanya qty tersisa yang belum dicatat sebagai diterima di ' . $unit->nama . '.'" :back-href="route('unit-bisnis.admin-gu.transaksi.penerimaan.index')" />

        @if ($errors->any())
            <x-ui.alert type="danger" title="Penerimaan tidak dapat disimpan">
                <ul>
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </x-ui.alert>
        @endif

        @forelse ($pengeluarans as $pengeluaran)
            <x-ui.card :title="$pengeluaran->nomor_pengeluaran" :subtitle="'Dikirim ' . ($pengeluaran->tanggal_pengeluaran?->format('d/m/Y') ?? '-')">
                <form method="POST"
                    action="{{ route('unit-bisnis.admin-gu.transaksi.penerimaan.store-queue.receive', $pengeluaran) }}"
                    class="gu-transaction-page">
                    @csrf
                    <div class="gu-transaction-detail-list">
                        @foreach ($pengeluaran->details as $detail)
                            @if ((float) $detail->qty_sisa > 0)
                                <div class="gu-transaction-item">
                                    <div class="gu-transaction-card-heading">
                                        <div>
                                            <h3>{{ $detail->barang?->nama ?? 'Barang tidak tersedia' }}</h3>
                                            <p class="gu-transaction-help">{{ $detail->barang?->kode }} · dikirim
                                                {{ number_format((float) $detail->qty, 3, ',', '.') }}
                                                {{ $detail->satuan?->nama }}</p>
                                        </div>
                                        <span class="sigma-page-badge">Sisa
                                            {{ number_format((float) $detail->qty_sisa, 3, ',', '.') }}</span>
                                    </div>
                                    <div class="gu-transaction-field">
                                        <label for="qty-{{ $pengeluaran->id }}-{{ $detail->id }}">Qty diterima</label>
                                        <input id="qty-{{ $pengeluaran->id }}-{{ $detail->id }}" class="sigma-input"
                                            type="number" name="items[{{ $detail->id }}][qty]" min="0"
                                            max="{{ $detail->qty_sisa }}" step="0.0001" value="{{ $detail->qty_sisa }}">
                                    </div>
                                </div>
                            @endif
                        @endforeach
                    </div>

                    <div class="gu-transaction-form-grid">
                        <div class="gu-transaction-field">
                            <label for="tanggal-{{ $pengeluaran->id }}">Tanggal penerimaan</label>
                            <input id="tanggal-{{ $pengeluaran->id }}" class="sigma-input" type="date"
                                name="tanggal_penerimaan" value="{{ old('tanggal_penerimaan', now()->toDateString()) }}"
                                required>
                        </div>
                        <div class="gu-transaction-field">
                            <label for="operator-{{ $pengeluaran->id }}">Pelaksana fisik (opsional)</label>
                            <select id="operator-{{ $pengeluaran->id }}" class="sigma-select" name="pelaksana_fisik_id">
                                <option value="">Tidak dipilih</option>
                                @foreach ($pelaksanaFisiks as $pelaksana)
                                    <option value="{{ $pelaksana->id }}">{{ $pelaksana->name }}</option>
                                @endforeach
                            </select>
                        </div>
                    </div>
                    <div class="gu-transaction-field">
                        <label for="note-{{ $pengeluaran->id }}">Catatan (opsional)</label>
                        <textarea id="note-{{ $pengeluaran->id }}" class="sigma-input" name="catatan" rows="2" maxlength="1000"></textarea>
                    </div>
                    <div class="gu-transaction-note">
                        Penyimpanan membuat draft penerimaan. Posting dari daftar penerimaan akan menambah saldo stok dan
                        menjalankan kalkulasi HPP.
                    </div>
                    <button class="sigma-btn sigma-btn-primary" type="submit">Catat Qty Diterima</button>
                </form>
            </x-ui.card>
        @empty
            <x-ui.empty-state title="Antrean Store kosong"
                description="Semua qty dari pengeluaran Store sudah dicatat sebagai diterima, atau belum ada kiriman untuk unit ini.">
                <a class="sigma-btn sigma-btn-secondary"
                    href="{{ route('unit-bisnis.admin-gu.transaksi.penerimaan.index') }}">Lihat daftar penerimaan</a>
            </x-ui.empty-state>
        @endforelse
    </div>
@endsection
