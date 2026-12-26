@extends('layouts.app')

@section('title', 'Aksi Reversal — ' . $unit->nama)

@section('content')
    @push('styles')
        @vite('resources/css/pages/unit-bisnis/admin-gudang-umum/transaksi.css')
    @endpush

    <div class="gu-transaction-page">
        <x-ui.page-header title="Aksi Reversal" :subtitle="'Pilih satu transaksi posted untuk dibalik di ' . $unit->nama . '.'" :back-href="route('unit-bisnis.admin-gu.transaksi.koreksi.index')" />

        <x-ui.alert type="warning" title="Tindakan ini tidak dapat dibatalkan">
            Sistem akan membuat mutasi baru dengan qty berlawanan, mengubah status dokumen asal menjadi reversed, dan
            menghitung ulang HPP mulai tanggal reversal. Pastikan transaksi yang dipilih benar.
        </x-ui.alert>

        @if ($errors->any())
            <x-ui.alert type="danger" title="Reversal tidak dapat diproses">
                <ul>
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </x-ui.alert>
        @endif

        <x-ui.card title="Transaksi yang akan direversal">
            @if ($selected)
                @php
                    $selectedNumber =
                        $selectedType === 'penerimaan' ? $selected->nomor_penerimaan : $selected->nomor_pengeluaran;
                    $selectedDate =
                        $selectedType === 'penerimaan' ? $selected->tanggal_penerimaan : $selected->tanggal_pengeluaran;
                @endphp
                <div class="gu-transaction-card">
                    <div class="gu-transaction-card-heading">
                        <div>
                            <h3>{{ $selectedNumber }}</h3>
                            <div class="gu-transaction-card-meta">
                                <span>{{ ucfirst($selectedType) }}</span>
                                <span>{{ $selectedDate?->format('d/m/Y') }}</span>
                            </div>
                        </div>
                        <span class="sigma-page-badge">Posted</span>
                    </div>
                </div>
                <form method="POST" action="{{ route('unit-bisnis.admin-gu.transaksi.koreksi.store') }}"
                    class="gu-transaction-page">
                    @csrf
                    <input type="hidden" name="jenis" value="{{ $selectedType }}">
                    <input type="hidden" name="transaksi_id" value="{{ $selected->getKey() }}">
                    <div class="gu-transaction-field">
                        <label for="reversal-reason">Alasan reversal</label>
                        <textarea id="reversal-reason" class="sigma-input" name="alasan" rows="4" minlength="5" maxlength="1000"
                            required>{{ old('alasan') }}</textarea>
                        @error('alasan')
                            <p class="gu-transaction-error">{{ $message }}</p>
                        @enderror
                    </div>
                    <div class="gu-transaction-actions">
                        <a class="sigma-btn sigma-btn-secondary"
                            href="{{ route('unit-bisnis.admin-gu.transaksi.koreksi.index') }}">Batal</a>
                        <button class="sigma-btn sigma-btn-ghost-danger" type="submit"
                            onclick="return confirm('Buat mutasi pembalik untuk transaksi ini?')">Konfirmasi
                            reversal</button>
                    </div>
                </form>
            @else
                <p class="gu-transaction-help">Pilih transaksi yang sudah posted terlebih dahulu.</p>
                <div class="gu-transaction-cards">
                    @forelse ($recentTransactions as $transaction)
                        <article class="gu-transaction-card">
                            <div class="gu-transaction-card-heading">
                                <div>
                                    <h3>{{ $transaction->nomor }}</h3>
                                    <div class="gu-transaction-card-meta">
                                        <span>{{ ucfirst($transaction->jenis) }}</span>
                                        <span>{{ \Illuminate\Support\Carbon::parse($transaction->tanggal)->format('d/m/Y') }}</span>
                                    </div>
                                </div>
                                <a class="sigma-btn sigma-btn-secondary"
                                    href="{{ route('unit-bisnis.admin-gu.transaksi.koreksi.create', ['jenis' => $transaction->jenis, 'id' => $transaction->id]) }}">
                                    Pilih
                                </a>
                            </div>
                        </article>
                    @empty
                        <x-ui.empty-state title="Tidak ada transaksi posted"
                            description="Penerimaan dan pengeluaran posted akan muncul di sini." />
                    @endforelse
                </div>
            @endif
        </x-ui.card>
    </div>
@endsection
