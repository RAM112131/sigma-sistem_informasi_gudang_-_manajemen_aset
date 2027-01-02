@extends('layouts.app')

@php
    $jenisLabels = [
        'penerimaan' => 'Penerimaan Fisik',
        'pengeluaran' => 'Pengeluaran Fisik',
        'pengembalian' => 'Pengembalian Fisik',
        'opname' => 'Hasil Opname Fisik',
    ];
@endphp

@section('title', 'Tindak Lanjut Bukti Fisik — ' . $unit->nama)

@section('content')
    <div class="sigma-stack">
        <x-ui.page-header title="Tindak Lanjut Bukti Fisik" :subtitle="'Tinjau bukti aktivitas fisik yang tersimpan dan cocokkan dengan transaksi resmi WMS.'" :badge="$unit->nama" />

        @if (session('success'))
            <x-ui.alert type="success" title="Berhasil">{{ session('success') }}</x-ui.alert>
        @endif
        @if (session('error'))
            <x-ui.alert type="danger" title="Tidak dapat memproses tindak lanjut">{{ session('error') }}</x-ui.alert>
        @endif
        @if ($errors->any())
            <x-ui.alert type="danger" title="Periksa kembali tindak lanjut">
                <ul class="mt-1">
                    @foreach ($errors->all() as $error)
                        <li>&bull; {{ $error }}</li>
                    @endforeach
                </ul>
            </x-ui.alert>
        @endif

        <x-ui.alert type="info" title="Mode Tinjauan Admin GU">
            Bukti fisik yang sudah tersimpan tetap dapat ditinjau. Pencatatan dan perubahan saldo stok dilakukan melalui
            transaksi resmi Gudang Umum.
        </x-ui.alert>

        <x-ui.card title="Riwayat Bukti Fisik" subtitle="Riwayat lama tetap tersedia untuk audit dan tindak lanjut.">
            <x-search.filter-bar :action="route('unit-bisnis.admin-gu.laporan-fisik.index')" target="#physical-evidence-results" :search-value="request('search', '')"
                placeholder="Cari nomor bukti, pihak, atau transaksi WMS" aria-label="Cari bukti fisik">
                <label class="sr-only" for="physical-evidence-type">Jenis aktivitas</label>
                <select id="physical-evidence-type" name="jenis_filter" data-filter-label="Jenis aktivitas">
                    <option value="">Semua aktivitas</option>
                    @foreach ($jenisLabels as $key => $label)
                        <option value="{{ $key }}" @selected(request('jenis_filter') === $key)>{{ $label }}</option>
                    @endforeach
                </select>
                <label class="sr-only" for="physical-evidence-status">Status laporan</label>
                <select id="physical-evidence-status" name="status" data-filter-label="Status">
                    <option value="">Semua status</option>
                    @foreach ([
            'dilaporkan' => 'Menunggu Admin GU',
            'ditinjau' => 'Sedang Ditinjau',
            'perlu_koreksi' => 'Perlu Koreksi',
            'ditolak' => 'Ditolak',
            'selesai_dicatat' => 'Sudah Dicatat di WMS',
        ] as $status => $label)
                        <option value="{{ $status }}" @selected(request('status') === $status)>{{ $label }}</option>
                    @endforeach
                </select>
            </x-search.filter-bar>

            <div id="physical-evidence-results" class="sigma-mobile-list">
                @forelse ($buktiOperasionals as $report)
                    <article class="sigma-mobile-item sigma-stack-sm">
                        <div class="flex flex-wrap items-start justify-between gap-2">
                            <div>
                                <p class="font-bold">{{ $jenisLabels[$report->jenis] ?? 'Aktivitas Fisik' }}</p>
                                <p class="sigma-meta-line mt-1">
                                    {{ $report->tanggal?->format('d/m/Y') }} ·
                                    {{ $report->nomor_bukti_asal ?: 'Tanpa nomor bukti' }}
                                </p>
                            </div>
                            <x-ui.status-badge :status="$report->status_label" />
                        </div>
                        <p class="sigma-meta-line">
                            {{ $report->pihak_terkait ?: 'Pihak/divisi dicatat pada rincian barang' }}
                            · Dilaporkan {{ $report->pelapor?->name ?? '-' }}
                        </p>
                        <div class="sigma-kv-box">
                            @foreach ($report->items as $item)
                                <span class="truncate">
                                    {{ $item['kode_barang'] ?? '' }} {{ $item['nama_barang'] ?? 'Barang' }}
                                    @if (!empty($item['divisi_peminta']))
                                        · {{ $item['divisi_peminta'] }}
                                    @endif
                                    @if (!empty($item['kategori_penggunaan']))
                                        · {{ str($item['kategori_penggunaan'])->replace('_', ' ')->title() }}
                                    @endif
                                    @if (!empty($item['kondisi']))
                                        · {{ ucfirst($item['kondisi']) }}
                                        (Layak {{ number_format((float) ($item['qty_layak_pakai'] ?? 0), 2, ',', '.') }},
                                        rusak {{ number_format((float) ($item['qty_rusak'] ?? 0), 2, ',', '.') }})
                                    @endif
                                </span>
                                <span class="sigma-text-right font-bold tabular-nums">
                                    {{ number_format((float) ($item['qty'] ?? 0), 2, ',', '.') }}
                                    {{ $item['satuan'] ?? '' }}
                                </span>
                            @endforeach
                        </div>
                        @if ($report->catatan)
                            <p class="sigma-meta-line">Catatan fisik: {{ $report->catatan }}</p>
                        @endif
                        @if ($report->catatan_admin)
                            <p class="rounded-lg bg-amber-50 p-3 text-sm text-amber-900">
                                Catatan Admin GU: {{ $report->catatan_admin }}
                            </p>
                        @endif
                        @if ($report->nomor_transaksi_wms)
                            <p class="sigma-meta-line">
                                Nomor transaksi WMS: <strong>{{ $report->nomor_transaksi_wms }}</strong>
                            </p>
                        @endif

                        @php
                            $officialModuleUrl = match ($report->jenis) {
                                'penerimaan' => route('unit-bisnis.admin-gu.transaksi.penerimaan.index'),
                                'pengeluaran' => route('unit-bisnis.admin-gu.transaksi.pengeluaran.index'),
                                'pengembalian' => auth()->user()?->can('admin_gu.pengembalian.read') ||
                                auth()->user()?->can('admin_gu.pengembalian.create')
                                    ? route('unit-bisnis.admin-gu.transaksi.pengembalian.index')
                                    : null,
                                'opname' => auth()->user()?->can('admin_gu.stok_opname.read') ||
                                auth()->user()?->can('admin_gu.stok_opname.create') ||
                                auth()->user()?->can('admin_gu.stok_opname.update')
                                    ? route('unit-bisnis.admin-gu.stok-opname.index')
                                    : null,
                                default => null,
                            };
                            $officialModuleLabel = match ($report->jenis) {
                                'penerimaan' => 'Buka Daftar Penerimaan',
                                'pengeluaran' => 'Buka Daftar Pengeluaran',
                                'pengembalian' => 'Buka Daftar Pengembalian',
                                'opname' => 'Buka Stok Opname',
                                default => null,
                            };
                        @endphp
                        @if ($officialModuleUrl && $officialModuleLabel)
                            <div>
                                <a href="{{ $officialModuleUrl }}" class="sigma-btn sigma-btn-secondary sigma-btn-sm">
                                    {{ $officialModuleLabel }} &rarr;
                                </a>
                            </div>
                        @endif

                        @if ($canUpdateStatus && !in_array($report->status, ['selesai_dicatat', 'ditolak'], true))
                            @php
                                $isFailedUpdate = (string) old('report_id') === (string) $report->id;
                                $selectedStatus = $isFailedUpdate ? old('status', $report->status) : $report->status;
                                $inputTrxWms = $isFailedUpdate
                                    ? old('nomor_transaksi_wms', $report->nomor_transaksi_wms)
                                    : $report->nomor_transaksi_wms;
                                $inputCatatanAdmin = $isFailedUpdate
                                    ? old('catatan_admin', $report->catatan_admin)
                                    : $report->catatan_admin;
                            @endphp
                            <details class="mt-2 rounded-lg border border-slate-200 bg-slate-50 p-3"
                                @if ($isFailedUpdate) open @endif>
                                <summary class="cursor-pointer text-sm font-bold text-[#145C54]">
                                    Tindak Lanjuti Bukti
                                </summary>
                                <form method="POST"
                                    action="{{ route('unit-bisnis.admin-gu.laporan-fisik.status', $report->id) }}"
                                    class="sigma-stack-sm mt-3">
                                    @csrf
                                    @method('PATCH')
                                    <input type="hidden" name="report_id" value="{{ $report->id }}">
                                    @if (request()->filled('jenis_filter'))
                                        <input type="hidden" name="jenis_filter" value="{{ request('jenis_filter') }}">
                                    @endif
                                    @if (request()->filled('status'))
                                        <input type="hidden" name="status_filter" value="{{ request('status') }}">
                                    @endif
                                    @if (request()->filled('search'))
                                        <input type="hidden" name="search" value="{{ request('search') }}">
                                    @endif
                                    <div class="sigma-grid-2">
                                        <div>
                                            <label class="sigma-label" for="status-{{ $report->id }}">Status</label>
                                            <select id="status-{{ $report->id }}" name="status" required
                                                class="sigma-select">
                                                <option value="ditinjau" @selected($selectedStatus === 'ditinjau')>Sedang Ditinjau
                                                </option>
                                                <option value="selesai_dicatat" @selected($selectedStatus === 'selesai_dicatat')>Sudah Dicatat
                                                    di WMS</option>
                                                <option value="perlu_koreksi" @selected($selectedStatus === 'perlu_koreksi')>Perlu Koreksi
                                                </option>
                                                <option value="ditolak" @selected($selectedStatus === 'ditolak')>Ditolak</option>
                                            </select>
                                        </div>
                                        <div>
                                            <label class="sigma-label" for="trx-wms-{{ $report->id }}">
                                                No. Transaksi WMS (wajib jika selesai)
                                            </label>
                                            <input id="trx-wms-{{ $report->id }}" type="text"
                                                name="nomor_transaksi_wms" maxlength="80" value="{{ $inputTrxWms }}"
                                                placeholder="Contoh: RCV-GU-..." class="sigma-input">
                                        </div>
                                    </div>
                                    <div>
                                        <label class="sigma-label" for="catatan-admin-{{ $report->id }}">
                                            Catatan Admin GU (wajib jika koreksi/ditolak)
                                        </label>
                                        <input id="catatan-admin-{{ $report->id }}" type="text" name="catatan_admin"
                                            maxlength="1000" value="{{ $inputCatatanAdmin }}" class="sigma-input">
                                    </div>
                                    <div class="flex justify-end">
                                        <button type="submit" class="sigma-btn sigma-btn-primary sigma-btn-sm">
                                            Simpan Tindak Lanjut
                                        </button>
                                    </div>
                                </form>
                            </details>
                        @endif
                    </article>
                @empty
                    <x-ui.empty-state title="Belum ada bukti fisik tersimpan"
                        description="Bukti fisik terdahulu akan tetap tersedia di sini bila masih ada." />
                @endforelse
            </div>

            @if ($buktiOperasionals->hasPages())
                <x-slot:footer>{{ $buktiOperasionals->links() }}</x-slot:footer>
            @endif
        </x-ui.card>
    </div>
@endsection
