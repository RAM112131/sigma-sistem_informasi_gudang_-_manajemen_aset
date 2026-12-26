@extends('layouts.app')

@section('title', 'Riwayat Penyesuaian Opname — ' . config('app.name', 'SIGMA'))

@section('content')
    @push('styles')
        @vite('resources/css/pages/unit-bisnis/admin-gudang-umum/stok-opname/index.css')
    @endpush

    <div class="stocktake-dashboard gu-transaction-page">
        <x-ui.page-header title="Riwayat Keputusan & Penyesuaian Stok"
            subtitle="Hasil persetujuan opname dan keputusan penolakan. Hanya penyesuaian yang disetujui membuat mutasi stok."
            badge="Permission khusus" />
        @include('unit-bisnis.admin-gudang-umum.stok-opname._tabs', ['activeTab' => 'adjustments'])

        <div class="gu-transaction-cards">
            @forelse ($opnames as $opname)
                <article class="gu-transaction-card">
                    <div class="gu-transaction-card-heading">
                        <div>
                            <h3>{{ $opname->nomor_opname }}</h3>
                            <div class="gu-transaction-card-meta">
                                <span>Periode {{ $opname->periode?->locale('id')->translatedFormat('F Y') }}</span>
                                <span>Keputusan {{ $opname->keputusan_at?->format('d/m/Y H:i') ?? '-' }}</span>
                                <span>{{ $opname->keputusanOleh?->name ?? 'Pengguna tidak tersedia' }}</span>
                            </div>
                        </div>
                        <x-ui.status-badge :status="$opname->status" />
                    </div>

                    @if ($opname->catatan_keputusan)
                        <p class="gu-transaction-note">{{ $opname->catatan_keputusan }}</p>
                    @endif

                    <div class="gu-transaction-detail-list">
                        @foreach ($opname->details->filter(fn($detail) => (float) $detail->selisih_qty !== 0.0) as $detail)
                            <div class="gu-transaction-detail-row">
                                <span>{{ $detail->barang?->kode }} — {{ $detail->barang?->nama }}</span>
                                <span>{{ number_format((float) $detail->selisih_qty, 3, ',', '.') }}
                                    ({{ $detail->status_tindak_lanjut }})
                                </span>
                            </div>
                        @endforeach
                    </div>
                </article>
            @empty
                <x-ui.empty-state title="Belum ada keputusan opname"
                    description="Keputusan dan penyesuaian yang diproses akan tampil di sini." />
            @endforelse
        </div>

        @if ($opnames->hasPages())
            <div>{{ $opnames->links() }}</div>
        @endif
    </div>
@endsection
