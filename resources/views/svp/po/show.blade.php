@extends('layouts.app')

@section('title', 'Detail PO ' . $pembelian->nomor_po . ' — ' . config('app.name', 'SIGMA'))

@section('content')
    <div class="sigma-stack">
        <x-ui.page-header :title="$pembelian->nomor_po"
            :subtitle="($pembelian->unitBisnis?->nama ?? '-') . ' · Tanggal ' . ($pembelian->tanggal?->format('d/m/Y') ?? '-')"
            :backHref="route('svp.po.index')"
            backLabel="Kembali ke Daftar PO">
            <x-slot:actions>
                <x-ui.status-badge :status="$pembelian->status" />
            </x-slot:actions>
        </x-ui.page-header>

        <x-ui.detail-grid :cols="3" :items="[
            ['label' => 'Tujuan Pembelian', 'value' => $pembelian->tujuan_type === 'internal_store' ? 'Internal Store' : 'External Supplier'],
            ['label' => 'Supplier / Tujuan', 'value' => $pembelian->supplier?->nama ?? $pembelian->tujuanUnitBisnis?->nama ?? '-'],
            ['label' => 'Dibuat Oleh', 'value' => $pembelian->pembuat?->name ?? '-'],
        ]" />

        @if ($pembelian->catatan || $pembelian->decision_note)
            <div class="sigma-grid-2">
                @if ($pembelian->catatan)
                    <x-ui.alert type="info" title="Catatan Pemohon">{{ $pembelian->catatan }}</x-ui.alert>
                @endif
                @if ($pembelian->decision_note)
                    <x-ui.alert :type="$pembelian->status === 'DITOLAK' ? 'danger' : 'success'"
                        title="Keputusan SVP ({{ $pembelian->approver?->name ?? 'SVP' }})">
                        {{ $pembelian->decision_note }}
                    </x-ui.alert>
                @endif
            </div>
        @endif

        @php $grandTotal = 0; @endphp

        <x-ui.card title="Rincian Barang PO" :flush="true">
            {{-- Mobile Card List --}}
            <div class="sigma-mobile-list">
                @foreach ($pembelian->details as $detail)
                    @php $sub = (float) $detail->qty_diminta * (float) $detail->estimasi_harga; $grandTotal += $sub; @endphp
                    <div class="sigma-mobile-item sigma-stack-sm">
                        <div class="flex items-start justify-between gap-2">
                            <p class="font-bold">{{ $detail->barang?->nama ?? '-' }}</p>
                            <span class="sigma-mono">{{ $detail->barang?->kode ?? '-' }}</span>
                        </div>
                        <div class="flex items-center justify-between text-xs text-slate-600">
                            <span>{{ number_format((float) $detail->qty_diminta, 2, ',', '.') }} {{ $detail->barang?->satuan?->nama ?? '' }} &times; Rp {{ number_format((float) $detail->estimasi_harga, 0, ',', '.') }}</span>
                            <span class="font-bold tabular-nums text-slate-900">Rp {{ number_format($sub, 0, ',', '.') }}</span>
                        </div>
                    </div>
                @endforeach
                <div class="sigma-total-bar">
                    <span>Total Estimasi PO</span>
                    <span class="sigma-total-amount tabular-nums">Rp {{ number_format($grandTotal, 0, ',', '.') }}</span>
                </div>
            </div>

            {{-- Desktop Table --}}
            <div class="sigma-desktop-table">
                <table class="sigma-table">
                    <thead>
                        <tr>
                            <th>Kode</th>
                            <th>Nama Barang</th>
                            <th class="sigma-text-right">Qty Diminta</th>
                            <th class="sigma-text-right">Est. Harga</th>
                            <th class="sigma-text-right">Subtotal Est.</th>
                        </tr>
                    </thead>
                    <tbody>
                        @php $grandTotal = 0; @endphp
                        @foreach ($pembelian->details as $detail)
                            @php $sub = (float) $detail->qty_diminta * (float) $detail->estimasi_harga; $grandTotal += $sub; @endphp
                            <tr>
                                <td class="sigma-mono">{{ $detail->barang?->kode ?? '-' }}</td>
                                <td class="font-semibold">{{ $detail->barang?->nama ?? '-' }}</td>
                                <td class="sigma-text-right tabular-nums">{{ number_format((float) $detail->qty_diminta, 2, ',', '.') }} {{ $detail->barang?->satuan?->nama ?? '' }}</td>
                                <td class="sigma-text-right tabular-nums text-slate-600">Rp {{ number_format((float) $detail->estimasi_harga, 0, ',', '.') }}</td>
                                <td class="sigma-text-right font-bold tabular-nums">Rp {{ number_format($sub, 0, ',', '.') }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                    <tfoot>
                        <tr>
                            <td colspan="4" class="sigma-text-right text-slate-600">Total Estimasi PO</td>
                            <td class="sigma-text-right sigma-total-amount tabular-nums">Rp {{ number_format($grandTotal, 0, ',', '.') }}</td>
                        </tr>
                    </tfoot>
                </table>
            </div>
        </x-ui.card>

        @if ($pembelian->status === 'DIAJUKAN')
            @can('approve', $pembelian)
                <div class="sigma-grid-2">
                    <form method="POST" action="{{ route('svp.po.approve', $pembelian) }}" class="sigma-alert tone-success sigma-stack-sm">
                        @csrf
                        <h2 class="sigma-card-title">Setujui PO</h2>
                        <textarea name="catatan_approval" rows="2" required minlength="3"
                            placeholder="Catatan keputusan persetujuan (wajib diisi)..." class="sigma-textarea">{{ old('catatan_approval') }}</textarea>
                        @error('catatan_approval')
                            <p class="sigma-error-text">{{ $message }}</p>
                        @enderror
                        <button type="submit" class="sigma-btn sigma-btn-primary sigma-btn-full sigma-btn-auto-sm">
                            Setujui PO
                        </button>
                    </form>

                    <form method="POST" action="{{ route('svp.po.reject', $pembelian) }}" class="sigma-alert tone-danger sigma-stack-sm">
                        @csrf
                        <h2 class="sigma-card-title">Tolak PO</h2>
                        <textarea name="alasan_penolakan" rows="2" required minlength="3"
                            placeholder="Alasan penolakan (wajib diisi)..." class="sigma-textarea">{{ old('alasan_penolakan') }}</textarea>
                        @error('alasan_penolakan')
                            <p class="sigma-error-text">{{ $message }}</p>
                        @enderror
                        <button type="submit" class="sigma-btn sigma-btn-danger sigma-btn-full sigma-btn-auto-sm">
                            Tolak PO
                        </button>
                    </form>
                </div>
            @else
                <x-ui.alert type="warning">
                    Keputusan persetujuan / penolakan PO hanya dapat dilakukan oleh akun ber-role <strong>SVP</strong> yang bukan pembuat PO (Super Admin tidak otomatis menyetujui PO).
                </x-ui.alert>
            @endcan
        @endif
    </div>
@endsection
