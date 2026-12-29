@extends('layouts.app')

@section('title', 'Pencatatan & Rekap KWH — ' . $unit->nama)
@section('mobile_title', 'Rekap KWH')

@section('content')
    @php
        $fmtNum = static fn(mixed $v): string => rtrim(rtrim(number_format((float) $v, 4, ',', '.'), '0'), ',');
    @endphp

    <div class="sigma-stack">
        <x-ui.page-header title="Pencatatan &amp; Rekap KWH" :subtitle="'Unit: ' .
            $unit->nama .
            ' · Periode: ' .
            $periodLabel .
            ' · Pencatatan angka bacaan meter LWBP &amp; WBP.'" :badge="$unit->nama" />

        <x-ui.alert type="warning" title="Release Gate RG-05 Aktif — Perhitungan Biaya Otomatis Dikunci">
            Sistem hanya mencatat angka bacaan meter dan menghitung <strong>selisih pemakaian LWBP/WBP</strong> dari
            bacaan sebelumnya. Perhitungan tarif, faktor kali golongan VA (197 VA / 164 VA), pajak 3%, dan materai
            <strong>belum diaktifkan</strong> sampai rumus sheet <code>KWH</code> asli diverifikasi.
        </x-ui.alert>

        <section class="sigma-grid-4" aria-label="Ringkasan KWH bulan ini">
            <x-ui.card title="Jumlah Catatan">
                <strong class="text-2xl font-bold">{{ number_format($summary['record_count']) }}</strong>
            </x-ui.card>
            <x-ui.card title="Sudah Posted">
                <strong class="text-2xl font-bold">{{ number_format($summary['posted_count']) }}</strong>
            </x-ui.card>
            <x-ui.card title="Total Selisih LWBP">
                <strong class="text-2xl font-bold tabular-nums">{{ $fmtNum($summary['total_selisih_lwbp']) }}</strong>
            </x-ui.card>
            <x-ui.card title="Total Selisih WBP">
                <strong class="text-2xl font-bold tabular-nums">{{ $fmtNum($summary['total_selisih_wbp']) }}</strong>
            </x-ui.card>
        </section>

        @can('admin_gu.lembar_kerja.create')
            <x-ui.card title="Input Bacaan Meter KWH">
                @if ($latestReading)
                    <p class="mb-3 text-xs text-slate-600">
                        Bacaan terakhir ({{ $latestReading->tanggal_catat->format('d/m/Y') }}):
                        LWBP
                        <strong>{{ $latestReading->meter_lwbp !== null ? $fmtNum($latestReading->meter_lwbp) : '—' }}</strong> ·
                        WBP <strong>{{ $latestReading->meter_wbp !== null ? $fmtNum($latestReading->meter_wbp) : '—' }}</strong>
                    </p>
                @endif
                <form method="POST" action="{{ route('unit-bisnis.admin-gu.kwh.store') }}" class="sigma-grid-4">
                    @csrf
                    <div>
                        <label class="sigma-label" for="kwh-tgl">Tanggal Catat</label>
                        <input id="kwh-tgl" class="sigma-input" type="date" name="tanggal_catat"
                            value="{{ old('tanggal_catat', $today) }}" required>
                    </div>
                    <div>
                        <label class="sigma-label" for="kwh-lwbp">Angka Meter LWBP</label>
                        <input id="kwh-lwbp" class="sigma-input" type="number" step="0.0001" min="0" name="meter_lwbp"
                            value="{{ old('meter_lwbp') }}" placeholder="Contoh: 12345.5">
                    </div>
                    <div>
                        <label class="sigma-label" for="kwh-wbp">Angka Meter WBP</label>
                        <input id="kwh-wbp" class="sigma-input" type="number" step="0.0001" min="0" name="meter_wbp"
                            value="{{ old('meter_wbp') }}" placeholder="Contoh: 2345.0">
                    </div>
                    <div>
                        <label class="sigma-label" for="kwh-ct">Faktor CT (Referensi)</label>
                        <input id="kwh-ct" class="sigma-input" type="number" step="0.01" min="0.01" name="ct_factor"
                            value="{{ old('ct_factor', $latestReading?->ct_factor ?? '1.00') }}">
                    </div>
                    <div style="grid-column: 1 / -1;" class="flex flex-wrap items-end gap-3">
                        <div style="flex: 1 1 260px;">
                            <label class="sigma-label" for="kwh-ket">Keterangan</label>
                            <input id="kwh-ket" class="sigma-input" type="text" name="keterangan" maxlength="1000"
                                value="{{ old('keterangan') }}" placeholder="Catatan bacaan meter / kondisi panel...">
                        </div>
                        <button class="sigma-btn sigma-btn-primary" type="submit">Simpan Draft</button>
                    </div>
                </form>
            </x-ui.card>
        @endcan

        <x-ui.card title="Daftar Pencatatan — {{ $periodLabel }}" :flush="true">
            <x-slot:actions>
                <form method="GET" action="{{ route('unit-bisnis.admin-gu.kwh.index') }}"
                    class="flex items-center gap-2">
                    <input class="sigma-input" type="month" name="bulan" value="{{ $bulan }}" required>
                    <button class="sigma-btn sigma-btn-secondary sigma-btn-sm" type="submit">Tampilkan</button>
                </form>
            </x-slot:actions>
            <div class="overflow-x-auto">
                <table class="sigma-table">
                    <thead>
                        <tr>
                            <th>Tanggal</th>
                            <th class="sigma-text-right">Meter LWBP</th>
                            <th class="sigma-text-right">Selisih LWBP</th>
                            <th class="sigma-text-right">Meter WBP</th>
                            <th class="sigma-text-right">Selisih WBP</th>
                            <th class="sigma-text-right">Faktor CT</th>
                            <th>Status</th>
                            <th>Keterangan</th>
                            <th class="sigma-text-right">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($records as $record)
                            <tr>
                                <td class="font-bold">{{ $record->tanggal_catat->format('d/m/Y') }}</td>
                                <td class="sigma-text-right tabular-nums">
                                    {{ $record->meter_lwbp !== null ? $fmtNum($record->meter_lwbp) : '—' }}
                                </td>
                                <td class="sigma-text-right tabular-nums font-bold">
                                    {{ $record->selisih_lwbp !== null ? $fmtNum($record->selisih_lwbp) : '—' }}
                                </td>
                                <td class="sigma-text-right tabular-nums">
                                    {{ $record->meter_wbp !== null ? $fmtNum($record->meter_wbp) : '—' }}
                                </td>
                                <td class="sigma-text-right tabular-nums font-bold">
                                    {{ $record->selisih_wbp !== null ? $fmtNum($record->selisih_wbp) : '—' }}
                                </td>
                                <td class="sigma-text-right tabular-nums">
                                    {{ number_format((float) $record->ct_factor, 2, ',', '.') }}</td>
                                <td><x-ui.status-badge :status="$record->status" /></td>
                                <td class="text-xs text-slate-600">{{ $record->keterangan ?: '—' }}</td>
                                <td class="sigma-text-right">
                                    @if ($record->status !== 'posted')
                                        @can('admin_gu.lembar_kerja.create')
                                            <form method="POST"
                                                action="{{ route('unit-bisnis.admin-gu.kwh.post', $record) }}">
                                                @csrf
                                                <button class="sigma-btn sigma-btn-primary sigma-btn-sm"
                                                    type="submit">Posting</button>
                                            </form>
                                        @endcan
                                    @else
                                        <span class="text-xs text-slate-500">Terkunci</span>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="9">
                                    <x-ui.empty-state title="Belum ada pencatatan KWH di bulan ini"
                                        description="Gunakan form di atas untuk mencatat angka meter LWBP/WBP harian." />
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </x-ui.card>
    </div>
@endsection
