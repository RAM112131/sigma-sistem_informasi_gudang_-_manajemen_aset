@extends('layouts.app')

@php
    $jenisLabels = [
        'penerimaan' => 'Penerimaan Fisik',
        'pengeluaran' => 'Pengeluaran Fisik',
        'pengembalian' => 'Pengembalian Fisik',
        'opname' => 'Hasil Opname Operasional',
    ];
    $jenis = array_key_exists($jenis, $jenisLabels) ? $jenis : 'pengeluaran';
    $reportableLabels = array_intersect_key($jenisLabels, array_flip($reportableJenis));
    $historyLabels = array_intersect_key($jenisLabels, array_flip($historyJenis));
    $defaultCategory = array_key_first($kategoriOptions) ?? 'belum_diklasifikasikan';
    $initialItems = old('items', [
        [
            'barang_id' => '',
            'qty' => 1,
            'divisi_peminta_id' => '',
            'kategori_penggunaan' => $defaultCategory,
            'kondisi' => 'layak',
            'qty_layak_pakai' => '',
            'qty_rusak' => '',
            'catatan' => '',
        ],
    ]);
@endphp

@section('title', 'Operasional Gudang Umum — ' . $unit->nama)

@section('content')
    <div class="sigma-stack" x-data="{
        items: @js($initialItems),
        addItem() {
            this.items.push({
                barang_id: '',
                qty: 1,
                divisi_peminta_id: '',
                kategori_penggunaan: @js($defaultCategory),
                kondisi: 'layak',
                qty_layak_pakai: '',
                qty_rusak: '',
                catatan: '',
            });
        },
        removeItem(index) {
            if (this.items.length > 1) this.items.splice(index, 1);
        },
    }">
        <x-ui.page-header title="Operasional Fisik Gudang Umum" :subtitle="'Laporkan aktivitas fisik untuk ditinjau Admin GU. Laporan ini tidak mengubah stok; pencatatan transaksi resmi tetap dilakukan Admin GU.'" :badge="$unit->nama">
            <x-slot:actions>
                <a href="{{ route('unit-bisnis.stok.index') }}" class="sigma-btn sigma-btn-secondary">
                    Lihat Stok Unit
                </a>
            </x-slot:actions>
        </x-ui.page-header>

        @if (session('success'))
            <x-ui.alert type="success" title="Berhasil">{{ session('success') }}</x-ui.alert>
        @endif
        @if (session('error'))
            <x-ui.alert type="danger"
                :title="($isAdminReviewer ?? false) ? 'Tidak dapat memproses tindak lanjut' : 'Tidak dapat mengirim laporan'">{{ session('error') }}</x-ui.alert>
        @endif
        @if ($errors->any())
            <x-ui.alert type="danger" title="Periksa kembali laporan">
                <ul class="mt-1">
                    @foreach ($errors->all() as $error)
                        <li>&bull; {{ $error }}</li>
                    @endforeach
                </ul>
            </x-ui.alert>
        @endif

        @if ($canReport)
            <x-ui.card title="Laporkan Aktivitas Fisik"
                subtitle="Pilih aktivitas, isi rincian barang, lalu kirim ke Admin GU.">
                <nav class="sigma-tabs overflow-x-auto" aria-label="Jenis aktivitas fisik">
                    @foreach ($reportableLabels as $key => $label)
                        <a href="{{ route('unit-bisnis.operasional-gu.index', ['jenis' => $key]) }}"
                            class="sigma-tab whitespace-nowrap {{ $jenis === $key ? 'is-active' : '' }}"
                            @if ($jenis === $key) aria-current="page" @endif>
                            {{ $label }}
                        </a>
                    @endforeach
                </nav>

                <form method="POST" action="{{ route('unit-bisnis.operasional-gu.bukti.store') }}"
                    class="sigma-stack mt-4">
                    @csrf
                    <input type="hidden" name="jenis" value="{{ $jenis }}">

                    <div class="sigma-grid-2">
                        <div>
                            <label for="physical-report-date" class="sigma-label">Tanggal aktivitas</label>
                            <input id="physical-report-date" type="date" name="tanggal"
                                value="{{ old('tanggal', now()->toDateString()) }}" required class="sigma-input">
                        </div>
                        <div>
                            <label for="physical-report-reference" class="sigma-label">Nomor bukti / dokumen</label>
                            <input id="physical-report-reference" type="text" name="nomor_bukti_asal"
                                value="{{ old('nomor_bukti_asal') }}" maxlength="80"
                                placeholder="Nomor BPB, surat jalan, atau bukti terkait" class="sigma-input">
                        </div>
                        @if (in_array($jenis, ['penerimaan', 'pengembalian'], true))
                            <div>
                                <label for="physical-report-party" class="sigma-label">
                                    {{ $jenis === 'penerimaan' ? 'Sumber / pihak pengirim' : 'Bagian yang mengembalikan' }}
                                </label>
                                <input id="physical-report-party" type="text" name="pihak_terkait"
                                    value="{{ old('pihak_terkait') }}" maxlength="150" class="sigma-input">
                            </div>
                        @endif
                        <div class="{{ $jenis === 'pengeluaran' ? 'sigma-col-span-2' : '' }}">
                            <label for="physical-report-note" class="sigma-label">Catatan aktivitas</label>
                            <input id="physical-report-note" type="text" name="catatan" value="{{ old('catatan') }}"
                                maxlength="1000" placeholder="Keterangan fisik atau kondisi dokumen" class="sigma-input">
                        </div>
                    </div>

                    <div class="sigma-stack-sm">
                        <div class="flex items-center justify-between gap-3">
                            <div>
                                <h2 class="font-bold">Rincian Barang</h2>
                                @if ($jenis === 'pengeluaran')
                                    <p class="sigma-meta-line">Setiap barang keluar wajib menunjuk divisi peminta.</p>
                                @elseif ($jenis === 'opname')
                                    <p class="sigma-meta-line">Masukkan jumlah hasil hitung fisik; angka 0 diperbolehkan.
                                    </p>
                                @endif
                            </div>
                            <button type="button" @click="addItem()" class="sigma-btn sigma-btn-soft sigma-btn-sm">
                                + Tambah Barang
                            </button>
                        </div>

                        <template x-for="(item, index) in items" :key="index">
                            <div class="sigma-row-card cols-12">
                                <div class="sigma-col-span-5">
                                    <label class="sigma-label" :for="`physical-barang-${index}`">Barang</label>
                                    <select :id="`physical-barang-${index}`" :name="`items[${index}][barang_id]`"
                                        x-model="item.barang_id" required class="sigma-select">
                                        <option value="">-- Pilih Barang --</option>
                                        @foreach ($barangs as $barang)
                                            <option value="{{ $barang->id }}">
                                                {{ $barang->kode }} - {{ $barang->nama }} ({{ $barang->satuan?->nama }})
                                            </option>
                                        @endforeach
                                    </select>
                                </div>
                                <div class="sigma-col-span-2">
                                    <label class="sigma-label" :for="`physical-qty-${index}`">Qty fisik</label>
                                    <input :id="`physical-qty-${index}`" type="number"
                                        min="{{ $jenis === 'opname' ? '0' : '0.01' }}" step="0.01"
                                        :name="`items[${index}][qty]`" x-model="item.qty" required
                                        class="sigma-input tabular-nums">
                                </div>

                                @if ($jenis === 'pengeluaran')
                                    <div class="sigma-col-span-3">
                                        <label class="sigma-label" :for="`physical-division-${index}`">Divisi
                                            peminta</label>
                                        <select :id="`physical-division-${index}`"
                                            :name="`items[${index}][divisi_peminta_id]`" x-model="item.divisi_peminta_id"
                                            required class="sigma-select">
                                            <option value="">-- Pilih Divisi --</option>
                                            @foreach ($divisis as $divisi)
                                                <option value="{{ $divisi->id_divisi_peminta }}">{{ $divisi->nama }}
                                                </option>
                                            @endforeach
                                        </select>
                                    </div>
                                    <div class="sigma-col-span-2">
                                        <label class="sigma-label" :for="`physical-category-${index}`">Penggunaan</label>
                                        <select :id="`physical-category-${index}`"
                                            :name="`items[${index}][kategori_penggunaan]`"
                                            x-model="item.kategori_penggunaan" class="sigma-select">
                                            @foreach ($kategoriOptions as $category => $label)
                                                <option value="{{ $category }}">{{ $label }}</option>
                                            @endforeach
                                        </select>
                                    </div>
                                @elseif ($jenis === 'pengembalian')
                                    <div class="sigma-col-span-3">
                                        <label class="sigma-label" :for="`physical-condition-${index}`">Kondisi</label>
                                        <select :id="`physical-condition-${index}`" :name="`items[${index}][kondisi]`"
                                            x-model="item.kondisi" required class="sigma-select">
                                            <option value="layak">Layak</option>
                                            <option value="rusak">Rusak</option>
                                            <option value="karantina">Karantina</option>
                                        </select>
                                    </div>
                                    <div class="sigma-col-span-2">
                                        <label class="sigma-label" :for="`physical-good-${index}`">Qty layak</label>
                                        <input :id="`physical-good-${index}`" type="number" min="0"
                                            step="0.01" :name="`items[${index}][qty_layak_pakai]`"
                                            x-model="item.qty_layak_pakai" class="sigma-input tabular-nums">
                                    </div>
                                    <div class="sigma-col-span-2">
                                        <label class="sigma-label" :for="`physical-damaged-${index}`">Qty rusak</label>
                                        <input :id="`physical-damaged-${index}`" type="number" min="0"
                                            step="0.01" :name="`items[${index}][qty_rusak]`" x-model="item.qty_rusak"
                                            class="sigma-input tabular-nums">
                                    </div>
                                @endif

                                <div
                                    class="sigma-col-span-{{ in_array($jenis, ['penerimaan', 'opname'], true) ? '5' : '3' }}">
                                    <label class="sigma-label" :for="`physical-item-note-${index}`">Catatan item</label>
                                    <input :id="`physical-item-note-${index}`" type="text"
                                        :name="`items[${index}][catatan]`" x-model="item.catatan" maxlength="500"
                                        class="sigma-input">
                                </div>
                                <div class="sigma-col-span-1 flex justify-end">
                                    <button type="button" @click="removeItem(index)" x-show="items.length > 1"
                                        class="sigma-btn sigma-btn-ghost-danger sigma-btn-sm">
                                        Hapus
                                    </button>
                                </div>
                            </div>
                        </template>
                    </div>

                    <div class="flex justify-end">
                        <button type="submit" class="sigma-btn sigma-btn-primary">
                            Kirim Bukti ke Admin GU
                        </button>
                    </div>
                    <p class="sigma-meta-line">
                        Laporan fisik ini belum mengubah saldo stok. Admin GU akan mencatat transaksi resmi di WMS.
                    </p>
                </form>
            </x-ui.card>
        @else
            @if ($isAdminReviewer ?? false)
                <x-ui.alert type="info" title="Mode Tinjauan Admin GU">
                    Tinjau bukti aktivitas fisik yang dikirim Recording GU, lalu catat transaksi resminya pada menu
                    Penerimaan/Pengeluaran/Opname dan perbarui status tindak lanjutnya di bawah.
                </x-ui.alert>
            @else
                <x-ui.alert type="info" title="Mode monitoring">
                    Akun Anda dapat melihat aktivitas unit, tetapi tidak memiliki izin untuk mengirim laporan fisik.
                </x-ui.alert>
            @endif
        @endif

        <x-ui.card title="Riwayat Bukti Operasional" subtitle="Pantau tindak lanjut Admin GU.">
            <x-search.filter-bar :action="route('unit-bisnis.operasional-gu.index')" target="#physical-evidence-results" :search-value="request('search', '')"
                placeholder="Cari nomor bukti, pihak, atau transaksi WMS" aria-label="Cari bukti operasional">
                <label class="sr-only" for="physical-evidence-type">Jenis aktivitas</label>
                <select id="physical-evidence-type" name="jenis_filter" data-filter-label="Jenis aktivitas">
                    <option value="">Semua aktivitas</option>
                    @foreach ($historyLabels as $key => $label)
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
                        @if ($report->status === 'perlu_koreksi')
                            <p class="text-sm text-slate-600">
                                Setelah dikoreksi, kirim laporan fisik baru agar catatan awal tetap terlacak.
                            </p>
                        @endif
                        @if ($report->nomor_transaksi_wms)
                            <p class="sigma-meta-line">
                                Nomor transaksi WMS: <strong>{{ $report->nomor_transaksi_wms }}</strong>
                            </p>
                        @endif
                        @if ($isAdminReviewer ?? false)
                            @php
                                $officialModuleUrl = match ($report->jenis) {
                                    'penerimaan' => route('unit-bisnis.admin-gu.transaksi.penerimaan.index'),
                                    'pengeluaran' => route('unit-bisnis.admin-gu.transaksi.pengeluaran.index'),
                                    'pengembalian' => auth()->user()?->can('admin_gu.pengembalian.read') || auth()->user()?->can('admin_gu.pengembalian.create')
                                        ? route('unit-bisnis.admin-gu.transaksi.pengembalian.index')
                                        : null,
                                    'opname' => auth()->user()?->can('admin_gu.stok_opname.read') || auth()->user()?->can('admin_gu.stok_opname.create') || auth()->user()?->can('admin_gu.stok_opname.update')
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
                        @endif
                        @if (($canUpdateStatus ?? false) && !in_array($report->status, ['selesai_dicatat', 'ditolak'], true))
                            @php
                                $isFailedUpdate = (string) old('report_id') === (string) $report->id;
                                $selectedStatus = $isFailedUpdate ? old('status', $report->status) : $report->status;
                                $inputTrxWms = $isFailedUpdate ? old('nomor_transaksi_wms', $report->nomor_transaksi_wms) : $report->nomor_transaksi_wms;
                                $inputCatatanAdmin = $isFailedUpdate ? old('catatan_admin', $report->catatan_admin) : $report->catatan_admin;
                            @endphp
                            <details class="mt-2 rounded-lg border border-slate-200 bg-slate-50 p-3" @if ($isFailedUpdate) open @endif>
                                <summary class="cursor-pointer text-sm font-bold text-[#145C54]">
                                    Tindak Lanjuti Bukti (Admin GU)
                                </summary>
                                <form method="POST"
                                    action="{{ route('unit-bisnis.operasional-gu.bukti.status', $report->id) }}"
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
                                                <option value="ditinjau" @selected($selectedStatus === 'ditinjau')>Sedang Ditinjau</option>
                                                <option value="selesai_dicatat" @selected($selectedStatus === 'selesai_dicatat')>Sudah Dicatat di WMS</option>
                                                <option value="perlu_koreksi" @selected($selectedStatus === 'perlu_koreksi')>Perlu Koreksi</option>
                                                <option value="ditolak" @selected($selectedStatus === 'ditolak')>Ditolak</option>
                                            </select>
                                        </div>
                                        <div>
                                            <label class="sigma-label" for="trx-wms-{{ $report->id }}">No. Transaksi WMS (wajib jika selesai)</label>
                                            <input id="trx-wms-{{ $report->id }}" type="text"
                                                name="nomor_transaksi_wms" maxlength="80"
                                                value="{{ $inputTrxWms }}"
                                                placeholder="Contoh: RCV-GU-..." class="sigma-input">
                                        </div>
                                    </div>
                                    <div>
                                        <label class="sigma-label" for="catatan-admin-{{ $report->id }}">Catatan Admin GU (wajib jika koreksi/ditolak)</label>
                                        <input id="catatan-admin-{{ $report->id }}" type="text"
                                            name="catatan_admin" maxlength="1000"
                                            value="{{ $inputCatatanAdmin }}" class="sigma-input">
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
                    <x-ui.empty-state title="Belum ada bukti operasional"
                        description="Laporan yang dikirim akan muncul di sini bersama status tindak lanjutnya." />
                @endforelse
            </div>

            @if ($buktiOperasionals->hasPages())
                <x-slot:footer>{{ $buktiOperasionals->links() }}</x-slot:footer>
            @endif
        </x-ui.card>
    </div>
@endsection
