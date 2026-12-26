@extends('layouts.app')

@section('title', 'Pengajuan & Keputusan Opname — ' . config('app.name', 'SIGMA'))

@section('content')
    @push('styles')
        @vite('resources/css/pages/unit-bisnis/admin-gudang-umum/stok-opname/index.css')
    @endpush

    <div class="stocktake-dashboard gu-transaction-page">
        <x-ui.page-header title="Pengajuan & Keputusan Stok Opname"
            subtitle="Tinjau hasil hitung fisik. Keputusan posting penyesuaian memerlukan permission khusus."
            badge="Antrean keputusan" />
        @include('unit-bisnis.admin-gudang-umum.stok-opname._tabs', ['activeTab' => 'review'])

        <div class="gu-transaction-cards">
            @forelse ($opnames as $opname)
                <article class="gu-transaction-card">
                    <div class="gu-transaction-card-heading">
                        <div>
                            <h3>{{ $opname->nomor_opname }}</h3>
                            <div class="gu-transaction-card-meta">
                                <span>Periode {{ $opname->periode?->locale('id')->translatedFormat('F Y') }}</span>
                                <span>Diajukan {{ $opname->diajukan_at?->format('d/m/Y H:i') }}</span>
                                <span>Oleh {{ $opname->dibuatOleh?->name ?? 'Pengguna tidak tersedia' }}</span>
                            </div>
                        </div>
                        <x-ui.status-badge :status="$opname->status" />
                    </div>

                    <div class="gu-transaction-detail-list">
                        @foreach ($opname->details as $detail)
                            @if ((float) $detail->selisih_qty !== 0.0)
                                <div class="gu-transaction-detail-row">
                                    <span>{{ $detail->barang?->kode }} — {{ $detail->barang?->nama }}
                                        <small>{{ $detail->alasan_selisih }}</small></span>
                                    <span>{{ number_format((float) $detail->qty_sistem, 3, ',', '.') }}
                                        → {{ number_format((float) $detail->qty_fisik, 3, ',', '.') }}</span>
                                </div>
                            @endif
                        @endforeach
                    </div>

                    @can('opname.adjust.approve')
                        <div class="gu-transaction-form-grid">
                            <form method="POST"
                                action="{{ route('unit-bisnis.admin-gu.stok-opname.approve', $opname) }}"
                                class="gu-transaction-page">
                                @csrf
                                <div class="gu-transaction-field">
                                    <label for="approve-note-{{ $opname->id }}">Catatan keputusan (opsional)</label>
                                    <input id="approve-note-{{ $opname->id }}" class="sigma-input"
                                        name="catatan_keputusan" maxlength="1000">
                                </div>
                                <button class="sigma-btn sigma-btn-primary" type="submit"
                                    onclick="return confirm('Setujui dan posting seluruh selisih opname ini?')">
                                    Setujui & posting penyesuaian
                                </button>
                            </form>
                            <form method="POST"
                                action="{{ route('unit-bisnis.admin-gu.stok-opname.reject', $opname) }}"
                                class="gu-transaction-page">
                                @csrf
                                <div class="gu-transaction-field">
                                    <label for="reject-note-{{ $opname->id }}">Alasan penolakan</label>
                                    <textarea id="reject-note-{{ $opname->id }}" class="sigma-input"
                                        name="catatan_keputusan" rows="2" minlength="5" maxlength="1000" required></textarea>
                                </div>
                                <button class="sigma-btn sigma-btn-ghost-danger" type="submit">Tolak pengajuan</button>
                            </form>
                        </div>
                    @else
                        <p class="gu-transaction-note">
                            Keputusan menunggu pemegang permission <strong>opname.adjust.approve</strong>.
                            Pengajuan ini belum mengubah saldo.
                        </p>
                    @endcan
                </article>
            @empty
                <x-ui.empty-state title="Tidak ada pengajuan yang menunggu keputusan"
                    description="Pengajuan yang lengkap akan tampil di antrean ini." />
            @endforelse
        </div>

        @if ($opnames->hasPages())
            <div>{{ $opnames->links() }}</div>
        @endif
    </div>
@endsection
