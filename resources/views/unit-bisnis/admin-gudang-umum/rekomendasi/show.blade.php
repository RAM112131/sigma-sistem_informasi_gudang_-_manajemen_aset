@extends('layouts.app')

@section('title', $rekomendasi->nomor_rekomendasi . ' — Pengajuan Kebutuhan')
@section('mobile_title', 'Detail Pengajuan')

@push('styles')
    @vite('resources/css/pages/unit-bisnis/admin-gudang-umum/rekomendasi.css')
@endpush

@section('content')
    @php
        $fmtQty = static fn(mixed $v): string => rtrim(rtrim(number_format((float) $v, 4, ',', '.'), '0'), ',');
        $fmtMoney = static fn(mixed $v): string => number_format((float) $v, 0, ',', '.');
        $isDraft = $rekomendasi->status === 'draft';
        $grandEst = 0.0;
        foreach ($rekomendasi->details as $d) {
            $grandEst += (float) $d->qty_rekomendasi * (float) ($d->estimasi_hpp ?? 0);
        }
    @endphp

    <div class="rek-page">
        <x-ui.page-header :title="'Pengajuan · ' . $rekomendasi->nomor_rekomendasi" :subtitle="'Unit: ' .
            $unit->nama .
            ' · Tanggal: ' .
            $rekomendasi->tanggal_laporan->format('d/m/Y')" :badge="strtoupper($rekomendasi->status)">
            <x-slot:actions>
                <div class="rek-header-actions">
                    <a class="sigma-btn sigma-btn-secondary" href="{{ route('unit-bisnis.admin-gu.rekomendasi.index') }}">
                        ← Kembali
                    </a>
                    @can('admin_gu.laporan.export')
                        <a class="sigma-btn sigma-btn-primary"
                            href="{{ route('unit-bisnis.admin-gu.rekomendasi.export-excel', $rekomendasi) }}">
                            Export Excel
                        </a>
                    @endcan
                </div>
            </x-slot:actions>
        </x-ui.page-header>

        @if ($errors->any())
            <x-ui.alert type="danger" title="Gagal Menyimpan Perubahan">
                <ul class="list-disc pl-4">
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </x-ui.alert>
        @endif

        <section class="rek-summary-strip" aria-label="Ringkasan dokumen pengajuan">
            <article class="rek-metric {{ $isDraft ? 'is-warning' : 'is-primary' }}">
                <span class="rek-metric-label">Status Dokumen</span>
                <strong class="rek-metric-value">{{ $isDraft ? 'Draft' : ($rekomendasi->status === 'batal' ? 'Batal' : 'Selesai') }}</strong>
                <span class="rek-metric-note">
                    {{ $isDraft ? 'Qty masih bisa diubah' : 'Terkunci · tidak mengubah stok' }}
                </span>
            </article>
            <article class="rek-metric">
                <span class="rek-metric-label">Tujuan Pengajuan</span>
                <strong class="rek-metric-value" style="font-size: 1.1rem;">{{ $rekomendasi->tujuanLabel() }}</strong>
                <span class="rek-metric-note">Pihak / unit tujuan</span>
            </article>
            <article class="rek-metric">
                <span class="rek-metric-label">Jumlah Barang</span>
                <strong class="rek-metric-value">{{ number_format($rekomendasi->details->count()) }}</strong>
                <span class="rek-metric-note">barang dalam dokumen ini</span>
            </article>
            <article class="rek-metric">
                <span class="rek-metric-label">Total Estimasi Nilai</span>
                <strong class="rek-metric-value" style="font-size: 1.25rem;">Rp {{ $fmtMoney($grandEst) }}</strong>
                <span class="rek-metric-note">Berdasarkan HPP terakhir</span>
            </article>
        </section>

        @if (!$isDraft)
            <x-ui.alert type="info" title="Dokumen Sudah Selesai">
                Diselesaikan oleh <strong>{{ $rekomendasi->finalizedBy?->name ?? 'Sistem' }}</strong> pada
                {{ $rekomendasi->finalized_at?->format('d/m/Y H:i') }}. Isi barang terkunci dan siap diexport ke Excel.
                Tidak ada perubahan stok otomatis.
            </x-ui.alert>
        @endif

        <section class="rek-panel" aria-labelledby="rek-items-heading">
            <header class="rek-panel-header">
                <div>
                    <h2 id="rek-items-heading" class="rek-panel-title">Daftar Barang Diajukan</h2>
                    <p class="rek-panel-subtitle">
                        {{ $isDraft ? 'Sesuaikan qty pengajuan atau catatan, lalu simpan perubahan atau selesaikan.' : 'Rincian barang yang sudah selesai dicatat.' }}
                    </p>
                </div>
            </header>

            <form id="rek-update-form" method="POST"
                action="{{ route('unit-bisnis.admin-gu.rekomendasi.update', $rekomendasi) }}">
                @csrf
                @method('PUT')

                <div class="rek-table-wrap">
                    <table class="rek-table">
                        <thead>
                            <tr>
                                <th>Barang</th>
                                <th class="rek-num">Stok Saat Ini</th>
                                <th class="rek-num">Pemakaian</th>
                                <th class="rek-num">Qty Pengajuan</th>
                                <th class="rek-num">Estimasi Nilai</th>
                                <th>Alasan</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($rekomendasi->details as $detail)
                                @php
                                    $est = (float) $detail->qty_rekomendasi * (float) ($detail->estimasi_hpp ?? 0);
                                @endphp
                                <tr>
                                    <td>
                                        <span class="rek-item-code">{{ $detail->barang?->kode }}</span>
                                        <div class="rek-item-name">
                                            {{ $detail->barang?->nama }}
                                            @if ($detail->barang?->satuan?->nama)
                                                <span class="rek-unit-pill">{{ $detail->barang->satuan->nama }}</span>
                                            @endif
                                        </div>
                                        @if ($detail->barang?->kategori?->nama)
                                            <div class="rek-sub">{{ $detail->barang->kategori->nama }}</div>
                                        @endif
                                    </td>
                                    <td class="rek-num">
                                        <strong>{{ $fmtQty($detail->qty_stok_saat_laporan) }}</strong>
                                        <div class="rek-sub">
                                            Min:
                                            {{ $detail->minimum_stok !== null ? $fmtQty($detail->minimum_stok) : 'Belum diatur' }}
                                        </div>
                                    </td>
                                    <td class="rek-num">
                                        {{ $fmtQty($detail->qty_pemakaian_periode ?? 0) }}
                                    </td>
                                    <td class="rek-num">
                                        @if ($isDraft)
                                            <input class="sigma-input rek-qty-input" type="text" inputmode="decimal"
                                                name="items[{{ $detail->id }}][qty_rekomendasi]"
                                                value="{{ old("items.{$detail->id}.qty_rekomendasi", $fmtQty($detail->qty_rekomendasi)) }}"
                                                placeholder="0,00"
                                                aria-label="Qty pengajuan {{ $detail->barang?->nama }}" required>
                                        @else
                                            <strong>{{ $fmtQty($detail->qty_rekomendasi) }}</strong>
                                        @endif
                                    </td>
                                    <td class="rek-num">
                                        <strong>Rp {{ $fmtMoney($est) }}</strong>
                                        <div class="rek-sub">@ Rp {{ $fmtMoney($detail->estimasi_hpp ?? 0) }}</div>
                                    </td>
                                    <td>
                                        <div class="rek-reason">{{ $detail->alasan }}</div>
                                        @if ($detail->catatan)
                                            <div class="rek-sub">Catatan: {{ $detail->catatan }}</div>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                        <tfoot>
                            <tr>
                                <td colspan="4" class="rek-num">TOTAL ESTIMASI NILAI</td>
                                <td class="rek-num">Rp {{ $fmtMoney($grandEst) }}</td>
                                <td></td>
                            </tr>
                        </tfoot>
                    </table>
                </div>

                @if ($isDraft)
                    <div class="rek-footer-bar">
                        <div class="flex flex-wrap items-center gap-2" style="flex: 1 1 320px;">
                            <input class="sigma-input" type="text" name="tujuan" maxlength="120"
                                list="rek-tujuan-list" value="{{ old('tujuan', $rekomendasi->tujuanLabel()) }}"
                                placeholder="Tujuan pengajuan..." style="max-width: 220px;">
                            <datalist id="rek-tujuan-list">
                                <option value="Supplier Luar"></option>
                                <option value="Store"></option>
                            </datalist>
                            <input class="sigma-input rek-footer-note" type="text" name="catatan" maxlength="1000"
                                value="{{ old('catatan', $rekomendasi->catatan) }}"
                                placeholder="Catatan umum pengajuan (opsional)...">
                        </div>
                        @can('admin_gu.lembar_kerja.create')
                            <div class="rek-footer-buttons">
                                <button class="sigma-btn sigma-btn-secondary" type="submit">Simpan Perubahan Draft</button>
                                <button class="sigma-btn sigma-btn-primary" type="submit" form="rek-finalize-form">
                                    Finalisasi Pengajuan
                                </button>
                                <button class="sigma-btn sigma-btn-danger" type="submit" form="rek-delete-form">
                                    Hapus Draft
                                </button>
                            </div>
                        @endcan
                    </div>
                @elseif ($rekomendasi->catatan)
                    <div class="rek-footer-bar">
                        <span class="rek-sub"><strong>Catatan umum:</strong> {{ $rekomendasi->catatan }}</span>
                    </div>
                @endif
            </form>

            @if ($isDraft)
                @can('admin_gu.lembar_kerja.create')
                    <form id="rek-finalize-form" method="POST"
                        action="{{ route('unit-bisnis.admin-gu.rekomendasi.finalize', $rekomendasi) }}"
                        onsubmit="return confirm('Finalisasi pengajuan ini? Setelah difinalisasi, qty tidak dapat diubah atau dihapus.');">
                        @csrf
                    </form>
                    <form id="rek-delete-form" method="POST"
                        action="{{ route('unit-bisnis.admin-gu.rekomendasi.destroy', $rekomendasi) }}"
                        onsubmit="return confirm('Hapus draft {{ $rekomendasi->nomor_rekomendasi }}? Tindakan ini tidak dapat dibatalkan.');">
                        @csrf
                        @method('DELETE')
                    </form>
                @endcan
            @endif
        </section>

        @if (!$isDraft)
            <section class="rek-panel" aria-labelledby="rek-refs-heading">
                <header class="rek-panel-header">
                    <div>
                        <h2 id="rek-refs-heading" class="rek-panel-title">Referensi PR / PO Eksternal</h2>
                        <p class="rek-panel-subtitle">Opsional — catat nomor PR atau PO dari sistem Purchasing perusahaan
                            untuk arsip.</p>
                    </div>
                </header>
                <div class="rek-panel-body">
                    <form method="POST" action="{{ route('unit-bisnis.admin-gu.rekomendasi.refs', $rekomendasi) }}"
                        class="rek-refs-grid">
                        @csrf
                        @method('PATCH')
                        <div>
                            <label class="sigma-label" for="ref-pr">Nomor PR Eksternal</label>
                            <input id="ref-pr" class="sigma-input" type="text" name="nomor_pr_eksternal"
                                maxlength="80" value="{{ old('nomor_pr_eksternal', $rekomendasi->nomor_pr_eksternal) }}"
                                placeholder="Contoh: PR-2026-001">
                        </div>
                        <div>
                            <label class="sigma-label" for="ref-po">Nomor PO Eksternal</label>
                            <input id="ref-po" class="sigma-input" type="text" name="nomor_po_eksternal"
                                maxlength="80" value="{{ old('nomor_po_eksternal', $rekomendasi->nomor_po_eksternal) }}"
                                placeholder="Contoh: PO-2026-001">
                        </div>
                        @can('admin_gu.lembar_kerja.create')
                            <div>
                                <button class="sigma-btn sigma-btn-secondary" type="submit">Simpan Referensi</button>
                            </div>
                        @endcan
                    </form>
                </div>
            </section>
        @else
            <section class="rek-panel">
                <details>
                    <summary class="rek-details-toggle">Referensi PR / PO Eksternal (Opsional — biasanya diisi setelah
                        Final)</summary>
                    <div class="rek-panel-body">
                        <form method="POST" action="{{ route('unit-bisnis.admin-gu.rekomendasi.refs', $rekomendasi) }}"
                            class="rek-refs-grid">
                            @csrf
                            @method('PATCH')
                            <div>
                                <label class="sigma-label" for="ref-pr">Nomor PR Eksternal</label>
                                <input id="ref-pr" class="sigma-input" type="text" name="nomor_pr_eksternal"
                                    maxlength="80"
                                    value="{{ old('nomor_pr_eksternal', $rekomendasi->nomor_pr_eksternal) }}"
                                    placeholder="Contoh: PR-2026-001">
                            </div>
                            <div>
                                <label class="sigma-label" for="ref-po">Nomor PO Eksternal</label>
                                <input id="ref-po" class="sigma-input" type="text" name="nomor_po_eksternal"
                                    maxlength="80"
                                    value="{{ old('nomor_po_eksternal', $rekomendasi->nomor_po_eksternal) }}"
                                    placeholder="Contoh: PO-2026-001">
                            </div>
                            @can('admin_gu.lembar_kerja.create')
                                <div>
                                    <button class="sigma-btn sigma-btn-secondary" type="submit">Simpan Referensi</button>
                                </div>
                            @endcan
                        </form>
                    </div>
                </details>
            </section>
        @endif
    </div>
@endsection
