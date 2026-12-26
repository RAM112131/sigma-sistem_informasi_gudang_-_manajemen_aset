@extends('layouts.app')

@section('title', 'Sesi Stok Opname — ' . config('app.name', 'SIGMA'))

@section('content')
    @push('styles')
        @vite('resources/css/pages/unit-bisnis/admin-gudang-umum/stok-opname/index.css')
    @endpush

    <div class="stocktake-dashboard">
        <x-ui.page-header title="Sesi Opname & Input Fisik"
            subtitle="Bandingkan saldo sistem dengan hasil hitung fisik per barang dan ajukan selisih untuk keputusan."
            badge="{{ $periodLabel }}" />

        @include('unit-bisnis.admin-gudang-umum.stok-opname._tabs', ['activeTab' => 'input'])

        @if ($errors->any())
            <x-ui.alert type="danger" title="Data opname belum dapat disimpan">
                <ul>
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </x-ui.alert>
        @endif

        @if ($opname && $opname->status !== 'draft')
            <x-ui.alert type="{{ $opname->status === 'ditolak' ? 'warning' : 'info' }}"
                title="Sesi {{ ucfirst($opname->status) }}">
                @if ($opname->status === 'diajukan')
                    Hitungan sedang menunggu keputusan. Saldo stok belum berubah.
                    <a href="{{ route('unit-bisnis.admin-gu.stok-opname.review') }}">Lihat antrean pengajuan</a>.
                @elseif ($opname->status === 'selesai')
                    Penyesuaian telah diposting oleh {{ $opname->approvedBy?->name ?? 'pengguna berwenang' }}.
                    <a href="{{ route('unit-bisnis.admin-gu.stok-opname.pdf', ['periode' => $period]) }}">Unduh berita
                        acara</a>.
                @else
                    {{ $opname->catatan_keputusan ?: 'Pengajuan ditolak; saldo stok tidak berubah.' }}
                @endif
            </x-ui.alert>
        @endif

        <form method="GET" class="gu-transaction-toolbar">
            <div class="gu-transaction-field">
                <label for="stocktake-period">Periode</label>
                <select id="stocktake-period" class="sigma-select" name="periode">
                    @foreach ($periodOptions as $value => $label)
                        <option value="{{ $value }}" @selected($period === $value)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div class="gu-transaction-field">
                <label for="stocktake-search">Cari barang</label>
                <input id="stocktake-search" class="sigma-input" type="search" name="q" value="{{ $filters['q'] }}"
                    placeholder="Kode atau nama barang">
            </div>
            <div class="gu-transaction-field">
                <label for="stocktake-status">Status hitung</label>
                <select id="stocktake-status" class="sigma-select" name="status">
                    @foreach (['semua' => 'Semua', 'belum' => 'Belum dihitung', 'sesuai' => 'Sesuai', 'kurang' => 'Kurang', 'lebih' => 'Lebih'] as $value => $label)
                        <option value="{{ $value }}" @selected($filters['status'] === $value)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div class="gu-transaction-field">
                <label for="stocktake-size">Baris per halaman</label>
                <select id="stocktake-size" class="sigma-select" name="per_page">
                    @foreach ($pageSizes as $size)
                        <option value="{{ $size }}" @selected($filters['per_page'] === $size)>{{ $size }}</option>
                    @endforeach
                </select>
            </div>
            <div class="gu-transaction-actions">
                <button class="sigma-btn sigma-btn-primary" type="submit">Terapkan</button>
                <a class="sigma-btn sigma-btn-secondary"
                    href="{{ route('unit-bisnis.admin-gu.stok-opname.index', ['periode' => $period]) }}">Reset</a>
            </div>
        </form>

        <div class="stocktake-kpis">
            @foreach ([['label' => 'Total barang', 'value' => $metrics['total']], ['label' => 'Sudah dihitung', 'value' => $metrics['dihitung']], ['label' => 'Belum dihitung', 'value' => $metrics['belum']], ['label' => 'Selisih kurang', 'value' => $metrics['kurang']], ['label' => 'Selisih lebih', 'value' => $metrics['lebih']]] as $metric)
                <article class="stocktake-kpi">
                    <span class="stocktake-kpi-heading">{{ $metric['label'] }}</span>
                    <strong class="stocktake-kpi-value">{{ number_format($metric['value']) }}</strong>
                </article>
            @endforeach
        </div>

        @if ($items->isEmpty())
            <x-ui.empty-state title="Tidak ada barang aktif pada unit ini"
                description="Hubungkan barang dengan unit melalui akses stok aktif sebelum memulai opname." />
        @else
            <form method="POST" action="{{ route('unit-bisnis.admin-gu.stok-opname.draft') }}"
                class="gu-transaction-page">
                @csrf
                <input type="hidden" name="periode" value="{{ $period }}">
                <input type="hidden" name="status" value="{{ $filters['status'] }}">
                <input type="hidden" name="q" value="{{ $filters['q'] }}">
                <input type="hidden" name="per_page" value="{{ $filters['per_page'] }}">

                <div class="gu-transaction-cards">
                    @foreach ($items as $index => $item)
                        @php $barang = $item['barang']; @endphp
                        <article class="gu-transaction-card">
                            <div class="gu-transaction-card-heading">
                                <div>
                                    <h3>{{ $barang->nama }}</h3>
                                    <div class="gu-transaction-card-meta">
                                        <span>{{ $barang->kode }}</span>
                                        <span>{{ $barang->satuan?->nama }}</span>
                                        <span>Sistem:
                                            {{ number_format((float) $item['saldo_sistem'], 3, ',', '.') }}</span>
                                    </div>
                                </div>
                                <span class="sigma-page-badge">{{ ucfirst($item['status']) }}</span>
                            </div>
                            <input type="hidden" name="items[{{ $index }}][barang_id]"
                                value="{{ $barang->id }}">
                            <div class="gu-transaction-form-grid">
                                <div class="gu-transaction-field">
                                    <label for="physical-{{ $barang->id }}">Qty fisik</label>
                                    <input id="physical-{{ $barang->id }}" class="sigma-input" type="number"
                                        name="items[{{ $index }}][qty_fisik]" min="0" step="0.001"
                                        value="{{ old("items.{$index}.qty_fisik", $item['qty_fisik']) }}"
                                        @disabled($opname && !in_array($opname->status, ['draft', 'ditolak'], true))>
                                </div>
                                <div class="gu-transaction-field">
                                    <label for="reason-{{ $barang->id }}">Alasan selisih</label>
                                    <input id="reason-{{ $barang->id }}" class="sigma-input" type="text"
                                        name="items[{{ $index }}][catatan]"
                                        value="{{ old("items.{$index}.catatan", $item['catatan']) }}" maxlength="1000"
                                        @disabled($opname && !in_array($opname->status, ['draft', 'ditolak'], true))>
                                </div>
                            </div>
                            @if ($item['qty_selisih'] !== null)
                                <p class="gu-transaction-help">
                                    Selisih {{ number_format((float) $item['qty_selisih'], 3, ',', '.') }}
                                    · Nilai Rp {{ number_format((float) $item['nilai_selisih'], 2, ',', '.') }}
                                </p>
                            @else
                                <p class="gu-transaction-help">Belum ada hitungan fisik yang disimpan.</p>
                            @endif
                        </article>
                    @endforeach
                </div>

                @if ($items->hasPages())
                    <div>{{ $items->links() }}</div>
                @endif

                @if (!$opname || in_array($opname->status, ['draft', 'ditolak'], true))
                    <div class="gu-transaction-actions">
                        <button class="sigma-btn sigma-btn-secondary" type="submit"
                            formaction="{{ route('unit-bisnis.admin-gu.stok-opname.draft') }}">
                            Simpan Draf
                        </button>
                        <button class="sigma-btn sigma-btn-primary" type="submit"
                            formaction="{{ route('unit-bisnis.admin-gu.stok-opname.submit') }}">
                            Ajukan untuk Keputusan
                        </button>
                    </div>
                @endif
            </form>
        @endif
    </div>
@endsection
