@extends('layouts.app')

@section('title', 'Lembar Kerja Harian — ' . $unit->nama)

@section('content')
    <div class="sigma-stack" x-data="{
        tab: '{{ request('tab', 'hpp') }}',
        receiptRows: [{ barang_id: '', qty_real: 1, cost: 0, catatan: '' }],
        issueRows: [{ barang_id: '', qty: 1, divisi_peminta_id: '', kategori_penggunaan: 'belum_diklasifikasikan', catatan: '' }],
        addReceiptRow() { this.receiptRows.push({ barang_id: '', qty_real: 1, cost: 0, catatan: '' }); },
        removeReceiptRow(idx) { if (this.receiptRows.length > 1) this.receiptRows.splice(idx, 1); },
        addIssueRow() { this.issueRows.push({ barang_id: '', qty: 1, divisi_peminta_id: '', kategori_penggunaan: 'belum_diklasifikasikan', catatan: '' }); },
        removeIssueRow(idx) { if (this.issueRows.length > 1) this.issueRows.splice(idx, 1); }
    }">
        <x-ui.page-header title="Lembar Kerja Harian Admin GU" :subtitle="'Unit: ' . $unit->nama . ' · Single System-Entry Owner & Daily Bucket HPP'" :badge="$unit->nama">
            <x-slot:actions>
                <form method="GET" action="{{ route('unit-bisnis.admin-gu.lembar-kerja.index') }}"
                    class="flex w-full items-center gap-2">
                    <input type="hidden" name="tab" :value="tab">
                    <input type="date" name="tanggal" value="{{ $tanggal }}" class="sigma-input flex-1">
                    <button type="submit" class="sigma-btn sigma-btn-primary">
                        Muat Tanggal
                    </button>
                </form>
            </x-slot:actions>
        </x-ui.page-header>

        @if ($errors->any())
            <x-ui.alert type="danger" title="Validasi Lembar Kerja Gagal">
                <ul class="mt-1">
                    @foreach ($errors->all() as $error)
                        <li>&bull; {{ $error }}</li>
                    @endforeach
                </ul>
            </x-ui.alert>
        @endif
        @if (session('success'))
            <x-ui.alert type="success" title="Berhasil">{{ session('success') }}</x-ui.alert>
        @endif
        @if (session('error'))
            <x-ui.alert type="danger" title="Tidak dapat menyimpan tindak lanjut">{{ session('error') }}</x-ui.alert>
        @endif

        <div class="sigma-tabs" role="tablist">
            <button type="button" @click="tab = 'hpp'" class="sigma-tab" :class="tab === 'hpp' ? 'is-active' : ''">
                Kalkulasi HPP Harian
            </button>
            <button type="button" @click="tab = 'penerimaan'" class="sigma-tab"
                :class="tab === 'penerimaan' ? 'is-active' : ''">
                Penerimaan ({{ $pendingStorePengeluarans->count() }} Pengeluaran Store · {{ $draftPenerimaans->count() }}
                Draft)
            </button>
            <button type="button" @click="tab = 'pengeluaran'" class="sigma-tab"
                :class="tab === 'pengeluaran' ? 'is-active' : ''">
                Pengeluaran ({{ $pendingPengeluarans->count() }} Rekonsiliasi)
            </button>
            <button type="button" @click="tab = 'bukti_fisik'" class="sigma-tab"
                :class="tab === 'bukti_fisik' ? 'is-active' : ''">
                Bukti Fisik Recording ({{ $physicalReports->total() }})
            </button>
            <button type="button" @click="tab = 'kwh'" class="sigma-tab" :class="tab === 'kwh' ? 'is-active' : ''">
                Meter KWH Harian
            </button>
        </div>


        <div x-show="tab === 'hpp'" x-cloak>
            <x-ui.card :title="'Snapshot HPP Harian (' . \Illuminate\Support\Carbon::parse($tanggal)->format('d/m/Y') . ')'"
                subtitle="Agregasi penerimaan (SUMIFS), cost pertama (VLOOKUP), dan rata-rata harian" :flush="true">

                <div class="sigma-mobile-list">
                    @forelse ($hppHistories as $row)
                        <div class="sigma-mobile-item sigma-stack-sm">
                            <div class="flex items-start justify-between gap-2">
                                <div class="min-w-0">
                                    <p class="font-bold">{{ $row->barang?->nama ?? '-' }}</p>
                                    <p class="sigma-mono mt-1">{{ $row->barang?->kode ?? '-' }}</p>
                                </div>
                                @if ($row->has_multi_cost_warning)
                                    <x-ui.status-badge status="DIAJUKAN" label="Multi-Cost" />
                                @endif
                            </div>
                            <div class="sigma-kv-box">
                                <span>Awal: <strong
                                        class="tabular-nums">{{ number_format((float) $row->qty_awal, 2, ',', '.') }}</strong></span>
                                <span>Masuk: <strong
                                        class="tabular-nums">+{{ number_format((float) $row->qty_beli, 2, ',', '.') }}</strong></span>
                                <span>VLOOKUP: <strong class="tabular-nums">Rp
                                        {{ number_format((float) $row->cost_vlookup, 0, ',', '.') }}</strong></span>
                                <span>HPP Harian: <strong class="tabular-nums">Rp
                                        {{ number_format((float) $row->hpp_harian, 0, ',', '.') }}</strong></span>
                                <span>Keluar: <strong
                                        class="tabular-nums">-{{ number_format((float) $row->qty_keluar, 2, ',', '.') }}</strong></span>
                                <span>Saldo Akhir: <strong
                                        class="tabular-nums">{{ number_format((float) $row->qty_akhir, 2, ',', '.') }}</strong></span>
                            </div>
                            <div class="flex items-center justify-between text-xs font-bold">
                                <span class="text-slate-600">Nilai Persediaan Akhir</span>
                                <span class="sigma-total-amount tabular-nums">Rp
                                    {{ number_format((float) $row->nilai_akhir, 0, ',', '.') }}</span>
                            </div>
                        </div>
                    @empty
                        <x-ui.empty-state title="Belum ada kalkulasi HPP pada tanggal ini"
                            description="Catat penerimaan atau pengeluaran barang untuk membentuk bucket HPP harian." />
                    @endforelse
                </div>


                <div class="sigma-desktop-table">
                    <table class="sigma-table">
                        <thead>
                            <tr>
                                <th>Barang</th>
                                <th class="sigma-text-right">Qty Awal</th>
                                <th class="sigma-text-right">Qty Beli</th>
                                <th class="sigma-text-right">Cost VLOOKUP</th>
                                <th class="sigma-text-right">HPP Harian</th>
                                <th class="sigma-text-right">Qty Keluar</th>
                                <th class="sigma-text-right">Qty Akhir</th>
                                <th class="sigma-text-right">Nilai Akhir</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($hppHistories as $row)
                                <tr>
                                    <td class="font-semibold">
                                        <div>{{ $row->barang?->kode }} - {{ $row->barang?->nama }}</div>
                                        @if ($row->has_multi_cost_warning)
                                            <x-ui.status-badge status="DIAJUKAN" label=">1 harga terima" class="mt-1" />
                                        @endif
                                    </td>
                                    <td class="sigma-text-right tabular-nums text-slate-600">
                                        {{ number_format((float) $row->qty_awal, 2, ',', '.') }}</td>
                                    <td class="sigma-text-right font-semibold tabular-nums">
                                        {{ number_format((float) $row->qty_beli, 2, ',', '.') }}</td>
                                    <td class="sigma-text-right tabular-nums text-slate-600">Rp
                                        {{ number_format((float) $row->cost_vlookup, 0, ',', '.') }}</td>
                                    <td class="sigma-text-right font-bold tabular-nums">Rp
                                        {{ number_format((float) $row->hpp_harian, 0, ',', '.') }}</td>
                                    <td class="sigma-text-right font-semibold tabular-nums">
                                        {{ number_format((float) $row->qty_keluar, 2, ',', '.') }}</td>
                                    <td class="sigma-text-right font-bold tabular-nums">
                                        {{ number_format((float) $row->qty_akhir, 2, ',', '.') }}</td>
                                    <td class="sigma-text-right font-bold tabular-nums">Rp
                                        {{ number_format((float) $row->nilai_akhir, 0, ',', '.') }}</td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="8">
                                        <x-ui.empty-state title="Belum ada kalkulasi pergerakan HPP pada tanggal ini" />
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </x-ui.card>
        </div>


        <div x-show="tab === 'penerimaan'" x-cloak class="sigma-stack">
            @if ($pendingStorePengeluarans->isNotEmpty())
                <div class="sigma-transfer-box">
                    <h2 class="sigma-card-title">Pengeluaran Store Menunggu Penerimaan Resmi Admin GU</h2>
                    @foreach ($pendingStorePengeluarans as $out)
                        <div class="sigma-transfer-item">
                            <div>
                                <p class="font-bold">{{ $out->nomor_pengeluaran }} &middot; dari
                                    {{ $out->unitBisnis?->nama }}</p>
                                <p class="sigma-meta-line mt-1">
                                    {{ $out->tanggal_pengeluaran?->format('d/m/Y') }} &middot;
                                    {{ $out->details->count() }} item (HPP snapshot Store terbawa otomatis)
                                </p>
                                <p class="sigma-meta-line mt-1">
                                    @foreach ($out->details as $detail)
                                        {{ $detail->barang?->nama ?? '-' }}
                                        ({{ number_format((float) $detail->qty_sisa, 2, ',', '.') }} sisa)
                                        @if (!$loop->last)
                                            ,
                                        @endif
                                    @endforeach
                                </p>
                            </div>
                            <form method="POST"
                                action="{{ route('unit-bisnis.admin-gu.lembar-kerja.pengeluaran-store.receive', $out) }}"
                                class="flex flex-wrap items-center gap-2">
                                @csrf
                                <select name="pelaksana_fisik_id" class="sigma-select">
                                    <option value="">Pelaksana fisik (opsional)</option>
                                    @foreach ($pelaksanaFisiks as $u)
                                        <option value="{{ $u->id }}">{{ $u->name }}</option>
                                    @endforeach
                                </select>
                                <button type="submit" class="sigma-btn sigma-btn-primary sigma-btn-full sigma-btn-auto-sm">
                                    Terima &amp; Post ke HPP
                                </button>
                            </form>
                        </div>
                    @endforeach
                </div>
            @endif

            @if ($draftPenerimaans->isNotEmpty())
                <x-ui.card title="Draft Penerimaan Menunggu Posting"
                    subtitle="Periksa kembali sebelum mem-posting ke saldo stok &amp; HPP harian." :flush="true">
                    <div class="sigma-stack-sm p-4">
                        @foreach ($draftPenerimaans as $draftRcv)
                            <div
                                class="flex flex-wrap items-center justify-between gap-3 rounded-lg border border-amber-200 bg-amber-50/50 p-3">
                                <div>
                                    <p class="font-bold">{{ $draftRcv->nomor_penerimaan }} ·
                                        {{ $draftRcv->tanggal_penerimaan?->format('d/m/Y') }}</p>
                                    <p class="sigma-meta-line mt-1">
                                        {{ $draftRcv->supplier?->nama ?? $draftRcv->sumber_penerimaan }} ·
                                        {{ $draftRcv->details->count() }} item
                                    </p>
                                </div>
                                <form method="POST"
                                    action="{{ route('unit-bisnis.admin-gu.lembar-kerja.penerimaan.post', $draftRcv) }}">
                                    @csrf
                                    <button type="submit" class="sigma-btn sigma-btn-primary sigma-btn-sm">Post ke Stok
                                        &amp; HPP</button>
                                </form>
                            </div>
                        @endforeach
                    </div>
                </x-ui.card>
            @endif

            <x-ui.card title="Input Penerimaan Barang Harian"
                subtitle="Catat barang masuk dari supplier atau sumber lainnya">
                <form method="POST" action="{{ route('unit-bisnis.admin-gu.lembar-kerja.penerimaan.store') }}"
                    class="sigma-stack">
                    @csrf
                    <div class="sigma-grid-2">
                        <div>
                            <label class="sigma-label">Tanggal Penerimaan</label>
                            <input type="date" name="tanggal_penerimaan" value="{{ $tanggal }}" required
                                class="sigma-input">
                        </div>
                        <div>
                            <label class="sigma-label">Supplier</label>
                            <select name="supplier_id" class="sigma-select">
                                <option value="">-- Pilih Supplier --</option>
                                @foreach ($suppliers as $sup)
                                    <option value="{{ $sup->id_supplier }}">{{ $sup->nama }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div>
                            <label class="sigma-label">Pelaksana Fisik</label>
                            <select name="pelaksana_fisik_id" class="sigma-select">
                                <option value="">Pelaksana Fisik (RecordingGU)</option>
                                @foreach ($pelaksanaFisiks as $u)
                                    <option value="{{ $u->id }}">{{ $u->name }}</option>
                                @endforeach
                            </select>
                        </div>
                    </div>

                    <div class="sigma-stack-sm">
                        <div class="flex items-center justify-between gap-2">
                            <span class="sigma-label">Daftar Barang Diterima</span>
                            <button type="button" @click="addReceiptRow()"
                                class="sigma-btn sigma-btn-soft sigma-btn-sm">
                                + Tambah Item
                            </button>
                        </div>

                        <template x-for="(row, index) in receiptRows" :key="index">
                            <div class="sigma-row-card cols-12">
                                <div class="sigma-col-span-5">
                                    <label class="sigma-label">Barang</label>
                                    <select :name="`items[${index}][barang_id]`" x-model="row.barang_id" required
                                        class="sigma-select">
                                        <option value="">-- Pilih Barang --</option>
                                        @foreach ($barangs as $b)
                                            <option value="{{ $b->id }}">{{ $b->kode }} -
                                                {{ $b->nama }} ({{ $b->satuan?->nama }})</option>
                                        @endforeach
                                    </select>
                                </div>
                                <div class="sigma-col-span-2">
                                    <label class="sigma-label">Qty Receipt</label>
                                    <input type="number" step="0.01" min="0"
                                        :name="`items[${index}][qty_receipt]`" x-model="row.qty_receipt"
                                        placeholder="Opsional" class="sigma-input tabular-nums">
                                </div>
                                <div class="sigma-col-span-2">
                                    <label class="sigma-label">Qty Real</label>
                                    <input type="number" step="0.01" min="0.01"
                                        :name="`items[${index}][qty_real]`" x-model="row.qty_real" required
                                        class="sigma-input tabular-nums">
                                </div>
                                <div class="sigma-col-span-2">
                                    <label class="sigma-label">Qty Return</label>
                                    <input type="number" step="0.01" min="0"
                                        :name="`items[${index}][qty_return]`" x-model="row.qty_return" placeholder="0"
                                        class="sigma-input tabular-nums">
                                </div>
                                <div class="sigma-col-span-2">
                                    <label class="sigma-label">Cost / Harga</label>
                                    <input type="number" step="1" min="0" :name="`items[${index}][cost]`"
                                        x-model="row.cost" required class="sigma-input tabular-nums">
                                </div>
                                <div class="sigma-col-span-2">
                                    <label class="sigma-label">Total Netto</label>
                                    <input type="number" step="1" min="0"
                                        :name="`items[${index}][total_netto]`" x-model="row.total_netto"
                                        placeholder="Auto" class="sigma-input tabular-nums">
                                </div>
                                <div class="sigma-col-span-2">
                                    <label class="sigma-label">Catatan</label>
                                    <input type="text" :name="`items[${index}][catatan]`" x-model="row.catatan"
                                        placeholder="Opsional" class="sigma-input">
                                </div>
                                <div class="sigma-col-span-1 flex justify-end">
                                    <button type="button" @click="removeReceiptRow(index)"
                                        x-show="receiptRows.length > 1"
                                        class="sigma-btn sigma-btn-ghost-danger sigma-btn-sm">
                                        Hapus
                                    </button>
                                </div>
                            </div>
                        </template>
                    </div>

                    <input type="text" name="catatan" placeholder="No. SJ / Catatan dokumen penerimaan..."
                        class="sigma-input">

                    <div class="flex flex-wrap gap-3">
                        <button type="submit" name="status" value="draft"
                            class="sigma-btn sigma-btn-secondary sigma-btn-full sigma-btn-auto-sm">
                            Simpan Draft
                        </button>
                        <button type="submit" name="status" value="posted"
                            class="sigma-btn sigma-btn-primary sigma-btn-full sigma-btn-auto-sm">
                            Post Penerimaan &amp; Hitung HPP
                        </button>
                    </div>
                </form>
            </x-ui.card>
        </div>


        <div x-show="tab === 'pengeluaran'" x-cloak class="sigma-stack">
            @if ($pendingPengeluarans->isNotEmpty())
                <x-ui.card title="Verifikasi Draft Pengeluaran"
                    subtitle="Periksa draft atau transaksi lama yang belum diposting. Laporan aktivitas fisik Recording ada pada tab Bukti Fisik."
                    :flush="true">
                    <div class="sigma-stack p-4">
                        @foreach ($pendingPengeluarans as $pendingOut)
                            <div class="rounded-xl border border-slate-200 bg-slate-50/70 p-4">
                                <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
                                    <div>
                                        <p class="font-bold">{{ $pendingOut->nomor_pengeluaran }} ·
                                            {{ $pendingOut->tanggal_pengeluaran?->format('d/m/Y') }}</p>
                                        <p class="sigma-meta-line mt-0.5">
                                            Dicatat oleh: <strong>{{ $pendingOut->pencatat?->name ?? '-' }}</strong>
                                            @if ($pendingOut->nomor_bukti_asal)
                                                · No. BPB: <strong>{{ $pendingOut->nomor_bukti_asal }}</strong>
                                            @endif
                                        </p>
                                    </div>
                                    <x-ui.status-badge :status="$pendingOut->status" />
                                </div>

                                <form method="POST"
                                    action="{{ route('unit-bisnis.admin-gu.lembar-kerja.pengeluaran.reconcile', $pendingOut) }}"
                                    class="sigma-stack-sm">
                                    @csrf
                                    <div class="sigma-desktop-table">
                                        <table class="sigma-table">
                                            <thead>
                                                <tr>
                                                    <th>Barang</th>
                                                    <th>Qty</th>
                                                    <th>Divisi / Area Peminta</th>
                                                    <th>Klasifikasi</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                @foreach ($pendingOut->details as $d)
                                                    <tr>
                                                        <td class="font-semibold">{{ $d->barang?->kode }} -
                                                            {{ $d->barang?->nama }}</td>
                                                        <td>
                                                            <input type="number" step="0.01" min="0.01"
                                                                name="items[{{ $d->id }}][qty]"
                                                                value="{{ (float) $d->qty }}"
                                                                class="sigma-input tabular-nums">
                                                        </td>
                                                        <td>
                                                            <select name="items[{{ $d->id }}][divisi_peminta_id]"
                                                                required class="sigma-select">
                                                                <option value="">-- Pilih Divisi --</option>
                                                                @foreach ($divisis as $div)
                                                                    <option value="{{ $div->id_divisi_peminta }}"
                                                                        @selected((int) $d->divisi_peminta_id === (int) $div->id_divisi_peminta)>{{ $div->nama }}
                                                                    </option>
                                                                @endforeach
                                                            </select>
                                                        </td>
                                                        <td>
                                                            <select name="items[{{ $d->id }}][kategori_penggunaan]"
                                                                class="sigma-select">
                                                                @foreach (['belum_diklasifikasikan' => 'Belum Diklasifikasi', 'produksi' => 'Produksi', 'teknisi' => 'Teknisi', 'operasional' => 'Operasional', 'lainnya' => 'Lainnya'] as $kKey => $kLabel)
                                                                    <option value="{{ $kKey }}"
                                                                        @selected($d->kategori_penggunaan === $kKey)>{{ $kLabel }}
                                                                    </option>
                                                                @endforeach
                                                            </select>
                                                        </td>
                                                    </tr>
                                                @endforeach
                                            </tbody>
                                        </table>
                                    </div>
                                    <div class="flex flex-wrap items-center justify-between gap-2">
                                        <input type="text" name="catatan" value="{{ $pendingOut->catatan }}"
                                            placeholder="Catatan rekonsiliasi Admin GU..." class="sigma-input flex-1">
                                        <button type="submit" class="sigma-btn sigma-btn-primary sigma-btn-sm">Verifikasi
                                            &amp; Post</button>
                                    </div>
                                </form>

                                <form method="POST"
                                    action="{{ route('unit-bisnis.admin-gu.lembar-kerja.pengeluaran.reject', $pendingOut) }}"
                                    class="mt-2 flex flex-wrap items-center gap-2">
                                    @csrf
                                    <input type="text" name="alasan" required
                                        placeholder="Alasan tolak / duplikat dengan kertas..." class="sigma-input flex-1">
                                    <button type="submit" class="sigma-btn sigma-btn-ghost-danger sigma-btn-sm">Tolak /
                                        Batalkan</button>
                                </form>
                            </div>
                        @endforeach
                    </div>
                </x-ui.card>
            @endif

            <x-ui.card title="Input Pengeluaran Barang Harian (Dari Kertas / Catat Ulang Admin GU)"
                subtitle="Setiap pengeluaran langsung divalidasi anti-stok-negatif dan dihitung HPP hariannya">
                <form method="POST" action="{{ route('unit-bisnis.admin-gu.lembar-kerja.pengeluaran.store') }}"
                    class="sigma-stack">
                    @csrf
                    <div class="sigma-grid-3">
                        <div>
                            <label class="sigma-label">Tanggal Pengeluaran</label>
                            <input type="date" name="tanggal_pengeluaran" value="{{ $tanggal }}" required
                                class="sigma-input">
                        </div>
                        <div>
                            <label class="sigma-label">No. Bukti Asal / Kertas</label>
                            <input type="text" name="nomor_bukti_asal" placeholder="Contoh: BPB-012"
                                class="sigma-input">
                        </div>
                        <div>
                            <label class="sigma-label">Pelaksana Fisik</label>
                            <select name="pelaksana_fisik_id" class="sigma-select">
                                <option value="">Pelaksana Fisik (RecordingGU)</option>
                                @foreach ($pelaksanaFisiks as $u)
                                    <option value="{{ $u->id }}">{{ $u->name }}</option>
                                @endforeach
                            </select>
                        </div>
                    </div>

                    <div class="sigma-stack-sm">
                        <div class="flex items-center justify-between gap-2">
                            <span class="sigma-label">Daftar Barang Keluar</span>
                            <button type="button" @click="addIssueRow()" class="sigma-btn sigma-btn-soft sigma-btn-sm">
                                + Tambah Item
                            </button>
                        </div>

                        <template x-for="(row, index) in issueRows" :key="index">
                            <div class="sigma-row-card cols-12">
                                <div class="sigma-col-span-4">
                                    <label class="sigma-label">Barang</label>
                                    <select :name="`items[${index}][barang_id]`" x-model="row.barang_id" required
                                        class="sigma-select">
                                        <option value="">-- Pilih Barang --</option>
                                        @foreach ($barangs as $b)
                                            <option value="{{ $b->id }}">{{ $b->kode }} -
                                                {{ $b->nama }} ({{ $b->satuan?->nama }})</option>
                                        @endforeach
                                    </select>
                                </div>
                                <div class="sigma-col-span-2">
                                    <label class="sigma-label">Qty Keluar</label>
                                    <input type="number" step="0.01" min="0.01" :name="`items[${index}][qty]`"
                                        x-model="row.qty" required class="sigma-input tabular-nums">
                                </div>
                                <div class="sigma-col-span-3">
                                    <label class="sigma-label">Divisi / Area Peminta</label>
                                    <select :name="`items[${index}][divisi_peminta_id]`" x-model="row.divisi_peminta_id"
                                        required class="sigma-select">
                                        <option value="">-- Pilih Divisi --</option>
                                        @foreach ($divisis as $d)
                                            <option value="{{ $d->id_divisi_peminta }}">{{ $d->nama }}</option>
                                        @endforeach
                                    </select>
                                </div>
                                <div class="sigma-col-span-2">
                                    <label class="sigma-label">Klasifikasi</label>
                                    <select :name="`items[${index}][kategori_penggunaan]`"
                                        x-model="row.kategori_penggunaan" class="sigma-select">
                                        <option value="belum_diklasifikasikan">Belum Diklasifikasi</option>
                                        <option value="produksi">Produksi</option>
                                        <option value="teknisi">Teknisi</option>
                                        <option value="operasional">Operasional</option>
                                        <option value="lainnya">Lainnya</option>
                                    </select>
                                </div>
                                <div class="sigma-col-span-1 flex justify-end">
                                    <button type="button" @click="removeIssueRow(index)" x-show="issueRows.length > 1"
                                        class="sigma-btn sigma-btn-ghost-danger sigma-btn-sm">
                                        Hapus
                                    </button>
                                </div>
                            </div>
                        </template>
                    </div>

                    <input type="text" name="catatan"
                        placeholder="Catatan umum pengeluaran (opsional)..."
                        class="sigma-input">

                    <div class="flex flex-wrap gap-3">
                        <button type="submit" name="status" value="draft"
                            class="sigma-btn sigma-btn-secondary sigma-btn-full sigma-btn-auto-sm">
                            Simpan Draft
                        </button>
                        <button type="submit" name="status" value="posted"
                            class="sigma-btn sigma-btn-primary sigma-btn-full sigma-btn-auto-sm">
                            Post Pengeluaran
                        </button>
                    </div>
                </form>
            </x-ui.card>
        </div>


        <div x-show="tab === 'bukti_fisik'" x-cloak class="sigma-stack">
            <x-ui.card
                title="Bukti Aktivitas Fisik Recording"
                subtitle="Tinjau laporan fisik terlebih dahulu. Transaksi resmi tetap dicatat oleh Admin GU satu kali."
                :flush="true">
                <x-search.filter-bar
                    :action="route('unit-bisnis.admin-gu.lembar-kerja.index')"
                    target="#gu-physical-evidence-results"
                    :search-value="request('search', '')"
                    placeholder="Cari bukti, pihak, pelapor, atau nomor WMS"
                    aria-label="Cari bukti aktivitas fisik"
                    :hidden="['tab' => 'bukti_fisik']">
                    <label class="sr-only" for="gu-evidence-type">Jenis aktivitas</label>
                    <select id="gu-evidence-type" name="jenis_filter" data-filter-label="Jenis aktivitas">
                        <option value="">Semua aktivitas</option>
                        <option value="penerimaan" @selected(request('jenis_filter') === 'penerimaan')>Penerimaan fisik</option>
                        <option value="pengeluaran" @selected(request('jenis_filter') === 'pengeluaran')>Pengeluaran fisik</option>
                        <option value="pengembalian" @selected(request('jenis_filter') === 'pengembalian')>Pengembalian fisik</option>
                        <option value="opname" @selected(request('jenis_filter') === 'opname')>Hasil opname operasional</option>
                    </select>
                    <label class="sr-only" for="gu-evidence-status">Status laporan</label>
                    <select id="gu-evidence-status" name="status" data-filter-label="Status">
                        <option value="">Semua status</option>
                        <option value="dilaporkan" @selected(request('status') === 'dilaporkan')>Menunggu Admin GU</option>
                        <option value="ditinjau" @selected(request('status') === 'ditinjau')>Sedang ditinjau</option>
                        <option value="perlu_koreksi" @selected(request('status') === 'perlu_koreksi')>Perlu koreksi</option>
                        <option value="ditolak" @selected(request('status') === 'ditolak')>Ditolak</option>
                        <option value="selesai_dicatat" @selected(request('status') === 'selesai_dicatat')>Sudah dicatat di WMS</option>
                    </select>
                </x-search.filter-bar>

                <div id="gu-physical-evidence-results" class="sigma-stack p-4">
                    @forelse ($physicalReports as $report)
                        <article class="rounded-xl border border-slate-200 bg-white p-4">
                            <div class="mb-3 flex flex-wrap items-start justify-between gap-3">
                                <div>
                                    <p class="font-bold">
                                        {{ match ($report->jenis) {
                                            'penerimaan' => 'Penerimaan Fisik',
                                            'pengeluaran' => 'Pengeluaran Fisik',
                                            'pengembalian' => 'Pengembalian Fisik',
                                            'opname' => 'Hasil Opname Operasional',
                                            default => 'Aktivitas Fisik',
                                        } }}
                                        · {{ $report->tanggal?->format('d/m/Y') }}
                                    </p>
                                    <p class="sigma-meta-line mt-1">
                                        Bukti: {{ $report->nomor_bukti_asal ?: 'Tidak ada nomor' }}
                                        · Dilaporkan oleh {{ $report->pelapor?->name ?? '-' }}
                                        @if ($report->pihak_terkait)
                                            · {{ $report->pihak_terkait }}
                                        @endif
                                    </p>
                                </div>
                                <x-ui.status-badge :status="$report->status_label" />
                            </div>

                            <div class="sigma-kv-box mb-3">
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
                                            · Layak {{ number_format((float) ($item['qty_layak_pakai'] ?? 0), 2, ',', '.') }}
                                            · Rusak {{ number_format((float) ($item['qty_rusak'] ?? 0), 2, ',', '.') }}
                                        @endif
                                    </span>
                                    <span class="sigma-text-right font-bold tabular-nums">
                                        {{ number_format((float) ($item['qty'] ?? 0), 2, ',', '.') }}
                                        {{ $item['satuan'] ?? '' }}
                                    </span>
                                @endforeach
                            </div>

                            @if ($report->catatan)
                                <p class="sigma-meta-line mb-2">Catatan Recording: {{ $report->catatan }}</p>
                            @endif
                            @if ($report->catatan_admin)
                                <p class="mb-3 rounded-lg bg-amber-50 p-3 text-sm text-amber-900">
                                    Catatan Admin GU: {{ $report->catatan_admin }}
                                </p>
                            @endif
                            @if ($report->nomor_transaksi_wms)
                                <p class="sigma-meta-line mb-3">
                                    Transaksi WMS: <strong>{{ $report->nomor_transaksi_wms }}</strong>
                                </p>
                            @endif

                            @if (!in_array($report->status, ['ditolak', 'selesai_dicatat'], true))
                                @can('admin_gu.lembar_kerja.create')
                                @php
                                    $officialTab = match ($report->jenis) {
                                        'penerimaan' => 'penerimaan',
                                        'pengeluaran' => 'pengeluaran',
                                        default => null,
                                    };
                                @endphp
                                <div class="mb-3 flex flex-wrap items-center gap-2">
                                    @if ($officialTab)
                                        <a href="{{ route('unit-bisnis.admin-gu.lembar-kerja.index', ['tab' => $officialTab]) }}"
                                            class="sigma-btn sigma-btn-secondary sigma-btn-sm">
                                            Buka pencatatan resmi
                                        </a>
                                    @elseif ($report->jenis === 'pengembalian')
                                        <a href="{{ route('unit-bisnis.admin-gu.pengembalian.index') }}"
                                            class="sigma-btn sigma-btn-secondary sigma-btn-sm">
                                            Buka pencatatan pengembalian
                                        </a>
                                    @elseif ($report->jenis === 'opname')
                                        <a href="{{ route('unit-bisnis.admin-gu.stok-opname.index') }}"
                                            class="sigma-btn sigma-btn-secondary sigma-btn-sm">
                                            Buka proses stok opname
                                        </a>
                                    @endif
                                </div>

                                <form method="POST"
                                    action="{{ route('unit-bisnis.operasional-gu.bukti.status', $report->id) }}"
                                    class="sigma-grid-2 items-end border-t border-slate-100 pt-3">
                                    @csrf
                                    @method('PATCH')
                                    <div>
                                        <label class="sigma-label" for="evidence-status-{{ $report->id }}">Tindak lanjut</label>
                                        <select id="evidence-status-{{ $report->id }}" name="status" class="sigma-select">
                                            <option value="ditinjau">Sedang ditinjau</option>
                                            <option value="perlu_koreksi">Minta koreksi</option>
                                            <option value="ditolak">Tolak laporan</option>
                                            <option value="selesai_dicatat">Sudah dicatat di WMS</option>
                                        </select>
                                    </div>
                                    <div>
                                        <label class="sigma-label" for="evidence-transaction-{{ $report->id }}">
                                            Nomor transaksi WMS
                                        </label>
                                        <input id="evidence-transaction-{{ $report->id }}" type="text"
                                            name="nomor_transaksi_wms" maxlength="80"
                                            placeholder="Wajib jika sudah dicatat" class="sigma-input">
                                    </div>
                                    <div class="sigma-col-span-2">
                                        <label class="sigma-label" for="evidence-note-{{ $report->id }}">
                                            Catatan / alasan
                                        </label>
                                        <input id="evidence-note-{{ $report->id }}" type="text" name="catatan_admin"
                                            maxlength="1000" placeholder="Wajib untuk koreksi atau penolakan"
                                            class="sigma-input">
                                    </div>
                                    <div class="sigma-col-span-2 flex justify-end">
                                        <button type="submit" class="sigma-btn sigma-btn-primary">
                                            Simpan tindak lanjut
                                        </button>
                                    </div>
                                </form>
                                @endcan
                            @endif
                        </article>
                    @empty
                        <x-ui.empty-state
                            title="Belum ada laporan fisik"
                            description="Laporan penerimaan, pengeluaran, dan pengembalian dari Recording akan masuk ke sini." />
                    @endforelse

                    @if ($physicalReports->hasPages())
                        <div>{{ $physicalReports->links() }}</div>
                    @endif
                </div>
            </x-ui.card>
        </div>


        <div x-show="tab === 'kwh'" x-cloak class="sigma-grid-2">
            <x-ui.card title="Catat Meter KWH Harian">
                <form method="POST" action="{{ route('unit-bisnis.admin-gu.lembar-kerja.kwh.store') }}"
                    class="sigma-stack-sm">
                    @csrf
                    <div class="sigma-grid-3">
                        <div>
                            <label class="sigma-label">Tanggal</label>
                            <input type="date" name="tanggal_catat" value="{{ $tanggal }}" required
                                class="sigma-input">
                        </div>
                        <div>
                            <label class="sigma-label">Meter LWBP</label>
                            <input type="number" step="0.01" min="0" name="meter_lwbp" required
                                placeholder="0.00" class="sigma-input tabular-nums">
                        </div>
                        <div>
                            <label class="sigma-label">Meter WBP</label>
                            <input type="number" step="0.01" min="0" name="meter_wbp" required
                                placeholder="0.00" class="sigma-input tabular-nums">
                        </div>
                    </div>
                    <div class="sigma-grid-3">
                        <div>
                            <label class="sigma-label">CT Factor</label>
                            <input type="number" step="0.01" min="0" name="ct_factor" value="1"
                                class="sigma-input tabular-nums">
                        </div>
                        <div>
                            <label class="sigma-label">Tarif LWBP</label>
                            <input type="number" step="0.01" min="0" name="tarif_lwbp" value="0"
                                class="sigma-input tabular-nums">
                        </div>
                        <div>
                            <label class="sigma-label">Tarif WBP</label>
                            <input type="number" step="0.01" min="0" name="tarif_wbp" value="0"
                                class="sigma-input tabular-nums">
                        </div>
                    </div>
                    <input type="text" name="keterangan" placeholder="Keterangan pencatatan KWH..."
                        class="sigma-input">
                    <button type="submit" class="sigma-btn sigma-btn-primary sigma-btn-full sigma-btn-auto-sm">
                        Simpan KWH
                    </button>
                </form>
            </x-ui.card>

            <x-ui.card title="Riwayat Catatan KWH Terbaru" :flush="true">
                <div class="sigma-mobile-list">
                    @forelse ($kwhList as $k)
                        <div class="sigma-mobile-item sigma-stack-sm text-xs">
                            <div class="flex items-center justify-between font-bold">
                                <span>{{ $k->tanggal_catat?->format('d/m/Y') }}</span>
                                <span class="sigma-total-amount tabular-nums">Rp
                                    {{ number_format((float) $k->total_biaya, 0, ',', '.') }}</span>
                            </div>
                            <div class="flex justify-between text-slate-600">
                                <span>LWBP: {{ number_format((float) $k->meter_lwbp, 2) }}
                                    (+{{ number_format((float) $k->selisih_lwbp, 2) }})
                                </span>
                                <span>WBP: {{ number_format((float) $k->meter_wbp, 2) }}
                                    (+{{ number_format((float) $k->selisih_wbp, 2) }})</span>
                            </div>
                        </div>
                    @empty
                        <x-ui.empty-state title="Belum ada data KWH" />
                    @endforelse
                </div>

                <div class="sigma-desktop-table">
                    <table class="sigma-table">
                        <thead>
                            <tr>
                                <th>Tanggal</th>
                                <th class="sigma-text-right">LWBP</th>
                                <th class="sigma-text-right">WBP</th>
                                <th class="sigma-text-right">Total Biaya</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($kwhList as $k)
                                <tr>
                                    <td class="tabular-nums">{{ $k->tanggal_catat?->format('d/m/Y') }}</td>
                                    <td class="sigma-text-right tabular-nums text-slate-600">
                                        {{ number_format((float) $k->meter_lwbp, 2) }}
                                        (+{{ number_format((float) $k->selisih_lwbp, 2) }})
                                    </td>
                                    <td class="sigma-text-right tabular-nums text-slate-600">
                                        {{ number_format((float) $k->meter_wbp, 2) }}
                                        (+{{ number_format((float) $k->selisih_wbp, 2) }})</td>
                                    <td class="sigma-text-right font-bold tabular-nums">Rp
                                        {{ number_format((float) $k->total_biaya, 0, ',', '.') }}</td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="4">
                                        <x-ui.empty-state title="Belum ada data KWH" />
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </x-ui.card>
        </div>
    </div>
@endsection
