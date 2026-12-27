@extends('layouts.app')

@section('title', 'Periode &amp; Penutupan — ' . $unit->nama)

@section('content')
    <div class="sigma-stack">
        <x-ui.page-header title="Periode Stok &amp; Penutupan" :subtitle="'Unit: ' . $unit->nama . ' · Kontrol tutup buku periode stok sesuai PRD v0.9.'" :badge="$unit->nama" />

        @if ($pendingReceipts > 0 || $pendingIssues > 0 || ($pendingOpnames ?? 0) > 0 || ($pendingReturns ?? 0) > 0)
            <x-ui.alert type="warning" title="Dokumen Belum Selesai">
                Terdapat <strong>{{ $pendingReceipts }}</strong> draft penerimaan,
                <strong>{{ $pendingIssues }}</strong> pengeluaran draft/menunggu rekonsiliasi,
                <strong>{{ $pendingOpnames ?? 0 }}</strong> pengajuan stok opname, dan
                <strong>{{ $pendingReturns ?? 0 }}</strong> pengembalian draft/diperiksa. Selesaikan sebelum menutup
                periode.
            </x-ui.alert>
        @endif

        <x-ui.card title="Buka Periode Baru">
            <form method="POST" action="{{ route('unit-bisnis.admin-gu.periode.store') }}" class="sigma-grid-4">
                @csrf
                <div>
                    <label class="sigma-label">Kode Periode</label>
                    <input type="text" name="kode_periode" value="{{ now()->format('Y-m') }}" required class="sigma-input"
                        placeholder="2026-12">
                </div>
                <div>
                    <label class="sigma-label">Tanggal Mulai</label>
                    <input type="date" name="tanggal_mulai" value="{{ now()->startOfMonth()->toDateString() }}" required
                        class="sigma-input">
                </div>
                <div>
                    <label class="sigma-label">Tanggal Selesai</label>
                    <input type="date" name="tanggal_selesai" value="{{ now()->endOfMonth()->toDateString() }}" required
                        class="sigma-input">
                </div>
                <div class="flex items-end">
                    <button type="submit" class="sigma-btn sigma-btn-primary sigma-btn-full">Buka Periode</button>
                </div>
            </form>
        </x-ui.card>

        <x-ui.card title="Daftar Periode Stok" :flush="true">
            <div class="sigma-desktop-table">
                <table class="sigma-table">
                    <thead>
                        <tr>
                            <th>Kode</th>
                            <th>Rentang Tanggal</th>
                            <th>Status</th>
                            <th>Dibuka / Ditutup Oleh</th>
                            <th class="sigma-text-right">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($periodes as $periode)
                            <tr>
                                <td class="font-bold">{{ $periode->kode_periode }}</td>
                                <td class="tabular-nums text-slate-600">
                                    {{ $periode->tanggal_mulai?->format('d/m/Y') }} &ndash;
                                    {{ $periode->tanggal_selesai?->format('d/m/Y') }}
                                </td>
                                <td><x-ui.status-badge :status="$periode->status" /></td>
                                <td class="text-xs text-slate-600">
                                    <div>Dibuka: {{ $periode->pembuka?->name ?? '-' }}</div>
                                    @if ($periode->penutup)
                                        <div>Ditutup: {{ $periode->penutup->name }}
                                            ({{ $periode->ditutup_at?->format('d/m/Y H:i') }})
                                        </div>
                                    @endif
                                    @if ($periode->alasan_buka_kembali)
                                        <div class="text-amber-700">Alasan buka kembali:
                                            {{ $periode->alasan_buka_kembali }}</div>
                                    @endif
                                </td>
                                <td class="sigma-text-right">
                                    @if ($periode->status !== 'ditutup')
                                        <form method="POST"
                                            action="{{ route('unit-bisnis.admin-gu.periode.close', $periode) }}">
                                            @csrf
                                            <button type="submit" class="sigma-btn sigma-btn-secondary sigma-btn-sm">Tutup
                                                Periode</button>
                                        </form>
                                    @else
                                        @can('periode.reopen')
                                            <form method="POST"
                                                action="{{ route('unit-bisnis.admin-gu.periode.reopen', $periode) }}"
                                                class="inline-flex items-center gap-2">
                                                @csrf
                                                <input type="text" name="alasan_buka_kembali" required
                                                    placeholder="Alasan wajib..." class="sigma-input">
                                                <button type="submit"
                                                    class="sigma-btn sigma-btn-ghost-danger sigma-btn-sm">Buka Kembali</button>
                                            </form>
                                        @else
                                            <span class="text-xs text-slate-400">Terkunci</span>
                                        @endcan
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="5">
                                    <x-ui.empty-state title="Belum ada periode stok tercatat" />
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            @if ($periodes->hasPages())
                <x-slot:footer>{{ $periodes->links() }}</x-slot:footer>
            @endif
        </x-ui.card>
    </div>
@endsection
