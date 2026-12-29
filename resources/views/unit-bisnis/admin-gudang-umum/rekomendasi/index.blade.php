@extends('layouts.app')

@section('title', 'Rekap Stok Minimum & Rekomendasi Pengadaan — ' . $unit->nama)
@section('mobile_title', 'Rekomendasi')

@section('content')
    <div class="sigma-stack">
        <x-ui.page-header title="Stok Minimum &amp; Rekomendasi Pengadaan" :subtitle="'Unit: ' .
            $unit->nama .
            ' · Laporan kebutuhan internal WMS (bukan PR/PO resmi dan tidak mengubah stok).'" :badge="$unit->nama">
            <x-slot:actions>
                <a class="sigma-btn sigma-btn-secondary"
                    href="{{ route('unit-bisnis.stok.index', ['status' => 'critical']) }}">Lihat Daftar Stok Kritis</a>
            </x-slot:actions>
        </x-ui.page-header>

        <section class="sigma-grid-4" aria-label="Ringkasan kesiapan minimum stok">
            <x-ui.card title="Total SKU Aktif">
                <strong class="text-2xl font-bold">{{ number_format($minStats['total_sku']) }}</strong>
            </x-ui.card>
            <x-ui.card title="Min. Stok Terisi">
                <strong class="text-2xl font-bold">{{ number_format($minStats['configured_sku']) }}</strong>
            </x-ui.card>
            <x-ui.card title="Min. Stok Belum Diatur">
                <strong class="text-2xl font-bold">{{ number_format($minStats['unconfigured_sku']) }}</strong>
            </x-ui.card>
            <x-ui.card title="SKU Kritis / Habis">
                <strong class="text-2xl font-bold">{{ number_format($minStats['critical_sku']) }}</strong>
            </x-ui.card>
        </section>

        @if ($minStats['unconfigured_sku'] > 0)
            <x-ui.alert type="warning" title="Perhatian Kualitas Data Minimum Stok">
                Terdapat <strong>{{ number_format($minStats['unconfigured_sku']) }}</strong> SKU aktif yang belum
                memiliki batas <code>minimum_stok</code> di unit ini. Tanpa batas minimum, sistem hanya bisa
                mendeteksi barang yang stoknya sudah 0 (habis).
            </x-ui.alert>
        @endif

        @can('admin_gu.lembar_kerja.create')
            <x-ui.card title="Buat Draft Rekomendasi Pengadaan">
                <form method="POST" action="{{ route('unit-bisnis.admin-gu.rekomendasi.store') }}" class="sigma-grid-4">
                    @csrf
                    <div>
                        <label class="sigma-label" for="rek-tgl">Tanggal Laporan</label>
                        <input id="rek-tgl" class="sigma-input" type="date" name="tanggal_laporan"
                            value="{{ now()->toDateString() }}" required>
                    </div>
                    <div>
                        <label class="sigma-label" for="rek-awal">Analisis Pemakaian Dari</label>
                        <input id="rek-awal" class="sigma-input" type="date" name="periode_awal"
                            value="{{ now()->subDays(29)->toDateString() }}">
                    </div>
                    <div>
                        <label class="sigma-label" for="rek-akhir">Sampai</label>
                        <input id="rek-akhir" class="sigma-input" type="date" name="periode_akhir"
                            value="{{ now()->toDateString() }}">
                    </div>
                    <div class="flex items-end">
                        <button class="sigma-btn sigma-btn-primary sigma-btn-full" type="submit">Generate Draft</button>
                    </div>
                </form>
            </x-ui.card>
        @endcan

        <x-ui.card title="Riwayat Laporan Kebutuhan" :flush="true">
            <div class="overflow-x-auto">
                <table class="sigma-table">
                    <thead>
                        <tr>
                            <th>Nomor</th>
                            <th>Tanggal</th>
                            <th>Periode Analisis</th>
                            <th class="sigma-text-right">Jumlah SKU</th>
                            <th>Ref PR/PO Eksternal</th>
                            <th>Status</th>
                            <th>Dibuat Oleh</th>
                            <th class="sigma-text-right">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($rekomendasis as $rek)
                            <tr>
                                <td class="font-bold">{{ $rek->nomor_rekomendasi }}</td>
                                <td>{{ $rek->tanggal_laporan?->format('d/m/Y') }}</td>
                                <td class="text-xs text-slate-600">
                                    {{ $rek->periode_awal?->format('d/m/Y') }} –
                                    {{ $rek->periode_akhir?->format('d/m/Y') }}
                                </td>
                                <td class="sigma-text-right tabular-nums">{{ number_format($rek->details_count) }}</td>
                                <td class="text-xs text-slate-600">
                                    @if ($rek->nomor_pr_eksternal || $rek->nomor_po_eksternal)
                                        PR: {{ $rek->nomor_pr_eksternal ?: '—' }} · PO:
                                        {{ $rek->nomor_po_eksternal ?: '—' }}
                                    @else
                                        —
                                    @endif
                                </td>
                                <td><x-ui.status-badge :status="$rek->status" /></td>
                                <td>{{ $rek->creator?->name ?? '—' }}</td>
                                <td class="sigma-text-right">
                                    <a class="sigma-btn sigma-btn-secondary sigma-btn-sm"
                                        href="{{ route('unit-bisnis.admin-gu.rekomendasi.show', $rek) }}">Buka</a>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="8">
                                    <x-ui.empty-state title="Belum ada rekomendasi pengadaan"
                                        description="Klik Generate Draft untuk menyusun kebutuhan berdasarkan stok kritis dan riwayat pemakaian." />
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            @if ($rekomendasis->hasPages())
                <x-slot:footer>{{ $rekomendasis->links() }}</x-slot:footer>
            @endif
        </x-ui.card>
    </div>
@endsection
