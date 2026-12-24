@extends('layouts.app')

@section('title', 'Stok Opname — ' . config('app.name', 'SIGMA'))

@section('content')
    @php
        $isApplied = in_array($opname?->status, ['disetujui', 'selesai', 'diterapkan'], true);
        $canCreate = auth()->user()?->can('admin_gu.stok_opname.create') ?? false;
        $canReset = auth()->user()?->can('admin_gu.stok_opname.update') ?? false;
        $statusLabels = [
            'semua' => 'Semua',
            'belum' => 'Belum dihitung',
            'kurang' => 'Kurang',
            'sesuai' => 'Sesuai',
            'lebih' => 'Lebih',
        ];
        $statusCounts = [
            'semua' => $metrics['total'],
            'belum' => $metrics['belum'],
            'kurang' => $metrics['kurang'],
            'sesuai' => $metrics['sesuai'],
            'lebih' => $metrics['lebih'],
        ];
    @endphp

    @push('styles')
        @vite('resources/css/pages/unit-bisnis/admin-gudang-umum/stok-opname/index.css')
    @endpush

    <div class="stocktake-dashboard space-y-5 pb-10">
        <header class="stocktake-page-header">
            <div>
                <span class="stocktake-page-eyebrow">Stok Opname Bulanan · {{ $unit->nama }}</span>
                <h1 class="stocktake-page-title">Hitung Stok Fisik</h1>
                <p class="stocktake-page-description">
                    Catat jumlah fisik, bandingkan dengan saldo sistem, lalu simpan draf untuk ditinjau.
                </p>
            </div>
            <div class="stocktake-page-controls">
                <form class="stocktake-period-form" method="GET"
                    action="{{ route('unit-bisnis.admin-gu.stok-opname.index') }}">
                    <label for="stocktake-period">Periode</label>
                    <select id="stocktake-period" class="stocktake-control" name="periode">
                        @foreach ($periodOptions as $value => $label)
                            <option value="{{ $value }}" @selected($period === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                    <input type="hidden" name="status" value="{{ $filters['status'] }}">
                    <input type="hidden" name="q" value="{{ $filters['q'] }}">
                    <input type="hidden" name="per_page" value="{{ $filters['per_page'] }}">
                    <button class="stocktake-control stocktake-period-submit" type="submit">Buka periode</button>
                </form>
                @if ($isApplied)
                    <a class="stocktake-print-action"
                        href="{{ route('unit-bisnis.admin-gu.stok-opname.pdf', ['periode' => $period]) }}">
                        Unduh berita acara
                    </a>
                @endif
            </div>
        </header>

        @include('unit-bisnis.admin-gudang-umum.stok-opname._tabs', ['activeTab' => 'index'])

        @if (session('success'))
            <div class="stocktake-feedback stocktake-feedback-success" role="status">{{ session('success') }}</div>
        @endif
        @if ($errors->any())
            <div class="stocktake-feedback stocktake-feedback-error" role="alert">
                <strong>Periksa kembali data opname.</strong>
                <ul>
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <section class="stocktake-kpis" aria-label="Ringkasan progres opname">
            <article class="stocktake-kpi">
                <span class="stocktake-kpi-heading">Total SKU</span>
                <strong class="stocktake-kpi-value">{{ number_format($metrics['total']) }}</strong>
                <span class="stocktake-kpi-foot">Barang dalam daftar unit</span>
            </article>
            <article class="stocktake-kpi">
                <span class="stocktake-kpi-heading">Sudah dihitung</span>
                <strong class="stocktake-kpi-value">{{ number_format($metrics['dihitung']) }}</strong>
                <span class="stocktake-kpi-foot">{{ number_format($metrics['progress'], 1, ',', '.') }}% progres</span>
            </article>
            <article class="stocktake-kpi">
                <span class="stocktake-kpi-heading">Belum dihitung</span>
                <strong class="stocktake-kpi-value">{{ number_format($metrics['belum']) }}</strong>
                <span class="stocktake-kpi-foot">Perlu hitung fisik</span>
            </article>
            <article class="stocktake-kpi">
                <span class="stocktake-kpi-heading">Selisih kurang</span>
                <strong class="stocktake-kpi-value">{{ number_format($metrics['kurang']) }}</strong>
                <span class="stocktake-kpi-foot">SKU di bawah saldo</span>
            </article>
            <article class="stocktake-kpi">
                <span class="stocktake-kpi-heading">Selisih lebih</span>
                <strong class="stocktake-kpi-value">{{ number_format($metrics['lebih']) }}</strong>
                <span class="stocktake-kpi-foot">SKU di atas saldo</span>
            </article>
        </section>

        <section class="stocktake-panel" aria-labelledby="stocktake-list-title">
            <header class="stocktake-panel-heading">
                <div>
                    <h2 id="stocktake-list-title">Daftar hitung · {{ $periodLabel }}</h2>
                    <p>
                        @if ($isApplied)
                            Opname sudah diterapkan. Daftar ini hanya dapat dilihat.
                        @elseif ($opname)
                            Draf belum mengubah saldo. Catatan selisih wajib diisi sebelum penyesuaian diterapkan.
                        @else
                            Saldo sistem dikunci saat draf pertama kali disimpan.
                        @endif
                    </p>
                </div>
                @if ($opname)
                    <span class="stocktake-state-badge {{ $isApplied ? 'is-applied' : 'is-draft' }}">
                        {{ $isApplied ? 'Sudah diterapkan' : 'Draf' }}
                    </span>
                @endif
            </header>

            <div class="stocktake-filter-bar">
                <nav class="stocktake-status-filters" aria-label="Filter status hitungan">
                    @foreach ($statusLabels as $status => $label)
                        <a class="stocktake-status-tab {{ $filters['status'] === $status ? 'is-active' : '' }}"
                            href="{{ route('unit-bisnis.admin-gu.stok-opname.index', [
                                'periode' => $period,
                                'status' => $status,
                                'q' => $filters['q'],
                                'per_page' => $filters['per_page'],
                            ]) }}"
                            @if ($filters['status'] === $status) aria-current="page" @endif>
                            {{ $label }} <span>{{ number_format($statusCounts[$status]) }}</span>
                        </a>
                    @endforeach
                </nav>
                <form class="stocktake-search-form" method="GET"
                    action="{{ route('unit-bisnis.admin-gu.stok-opname.index') }}">
                    <input type="hidden" name="periode" value="{{ $period }}">
                    <input type="hidden" name="status" value="{{ $filters['status'] }}">
                    <label class="stocktake-search">
                        <span class="sr-only">Cari kode atau nama barang</span>
                        <input class="stocktake-search-input" type="search" name="q" value="{{ $filters['q'] }}"
                            placeholder="Cari kode atau nama barang">
                    </label>
                    <label class="sr-only" for="stocktake-per-page">Jumlah barang per halaman</label>
                    <select id="stocktake-per-page" class="stocktake-control" name="per_page">
                        @foreach ($pageSizes as $pageSize)
                            <option value="{{ $pageSize }}" @selected($filters['per_page'] === $pageSize)>
                                {{ $pageSize }} / halaman
                            </option>
                        @endforeach
                    </select>
                    <button class="stocktake-search-submit" type="submit">Terapkan</button>
                </form>
            </div>

            @if ($items->isEmpty())
                <div class="stocktake-empty">
                    @if ($filters['q'] !== '')
                        <h3>Barang tidak ditemukan</h3>
                        <p>Ubah kata pencarian atau filter status, lalu coba lagi.</p>
                    @elseif ($filters['status'] !== 'semua')
                        <h3>Tidak ada barang pada filter ini</h3>
                        <p>Coba status lain untuk melihat barang yang perlu dihitung.</p>
                    @else
                        <h3>Belum ada barang aktif pada unit ini</h3>
                        <p>Aktifkan akses barang pada unit ini untuk memulai opname.</p>
                    @endif
                </div>
            @else
                @if ($canReset && $opname && !$isApplied)
                    <form id="stocktake-reset-form" method="POST"
                        action="{{ route('unit-bisnis.admin-gu.stok-opname.reset') }}"
                        onsubmit="return confirm('Kosongkan semua hitungan fisik untuk periode ini?')" hidden>
                        @csrf
                        <input type="hidden" name="periode" value="{{ $period }}">
                    </form>
                @endif
                @if ($canCreate && !$isApplied)
                    <form id="stocktake-entry-form" method="POST"
                        action="{{ route('unit-bisnis.admin-gu.stok-opname.draft') }}">
                        @csrf
                        <input type="hidden" name="periode" value="{{ $period }}">
                        <input type="hidden" name="status" value="{{ $filters['status'] }}">
                        <input type="hidden" name="q" value="{{ $filters['q'] }}">
                        <input type="hidden" name="per_page" value="{{ $filters['per_page'] }}">
                        <input type="hidden" name="page" value="{{ $items->currentPage() }}">
                @endif

                <div class="stocktake-table-wrap">
                    <table class="stocktake-table">
                        <caption class="sr-only">Daftar barang untuk stok opname periode {{ $periodLabel }}</caption>
                        <thead>
                            <tr>
                                <th scope="col">Barang</th>
                                <th scope="col">Saldo sistem</th>
                                <th scope="col">Stok fisik</th>
                                <th scope="col">Selisih</th>
                                <th scope="col">Status</th>
                                <th scope="col">Catatan selisih</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($items as $index => $item)
                                @php
                                    $barang = $item['barang'];
                                    $physicalValue = old(
                                        'items.' . $index . '.qty_fisik',
                                        $item['qty_fisik'] === null ? '' : (string) $item['qty_fisik'],
                                    );
                                    $noteValue = old('items.' . $index . '.catatan', $item['catatan']);
                                @endphp
                                <tr x-data="stocktakeRow(...@js([$physicalValue, (float) $item['saldo_sistem'], (float) ($barang->harga_satuan ?? 0), (string) ($barang->satuan?->nama ?? ''), (string) $noteValue, (bool) $item['snapshot_fresh']]))">
                                    <td class="stocktake-item-cell">
                                        <span class="stocktake-item-code">{{ $barang->kode }}</span>
                                        <strong class="stocktake-item-name">{{ $barang->nama }}</strong>
                                        <span
                                            class="stocktake-item-unit">{{ $barang->satuan?->nama ?? 'Tanpa satuan' }}</span>
                                        <input type="hidden" name="items[{{ $index }}][barang_id]"
                                            value="{{ $barang->getKey() }}">
                                    </td>
                                    <td data-label="Saldo sistem">
                                        <strong class="stocktake-system-quantity">
                                            {{ rtrim(rtrim(number_format((float) $item['saldo_sistem'], 3, ',', '.'), '0'), ',') }}
                                        </strong>
                                        <span class="stocktake-item-unit">{{ $barang->satuan?->nama }}</span>
                                    </td>
                                    <td data-label="Stok fisik">
                                        <label class="sr-only" for="stocktake-qty-{{ $barang->getKey() }}">
                                            Stok fisik {{ $barang->nama }}
                                        </label>
                                        <input id="stocktake-qty-{{ $barang->getKey() }}" class="stocktake-qty-input"
                                            type="number" min="0" max="999999999.999" step="0.001"
                                            inputmode="decimal" name="items[{{ $index }}][qty_fisik]"
                                            x-model="quantity" value="{{ $physicalValue }}" @disabled(!$canCreate || $isApplied)>
                                    </td>
                                    <td data-label="Selisih">
                                        <strong class="stocktake-difference" :class="differenceClass"
                                            x-text="difference === null ? '—' : formatQuantity(difference)">
                                            {{ $item['qty_selisih'] === null ? '—' : number_format($item['qty_selisih'], 3, ',', '.') }}
                                        </strong>
                                        <span class="stocktake-impact" x-show="difference !== null"
                                            x-text="formatMoney(difference * unitPrice)"></span>
                                    </td>
                                    <td data-label="Status">
                                        <span class="stocktake-row-status" :class="statusBadgeClass">
                                            <span x-text="status.charAt(0).toUpperCase() + status.slice(1)">
                                                {{ ucfirst($item['status']) }}
                                            </span>
                                        </span>
                                    </td>
                                    <td class="stocktake-note-cell" data-label="Catatan selisih">
                                        <label class="sr-only" for="stocktake-note-{{ $barang->getKey() }}">
                                            Catatan selisih {{ $barang->nama }}
                                        </label>
                                        <textarea id="stocktake-note-{{ $barang->getKey() }}" class="stocktake-note-input"
                                            name="items[{{ $index }}][catatan]" rows="2" maxlength="1000" x-model="note"
                                            placeholder="Wajib jika ada selisih" @disabled(!$canCreate || $isApplied)>{{ $noteValue }}</textarea>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                @if (($canCreate || $canReset) && !$isApplied)
                    <div class="stocktake-actions">
                        <div>
                            <strong>Kelola hitungan periode</strong>
                            <span>{{ $canCreate ? 'Simpan draf tidak mengubah saldo persediaan.' : 'Kosongkan hitungan yang tersimpan bila perlu.' }}</span>
                        </div>
                        <div class="stocktake-action-buttons">
                            @if ($canReset && $opname)
                                <button class="stocktake-reset-button" type="submit" form="stocktake-reset-form">
                                    Kosongkan hitungan
                                </button>
                            @endif
                            @if ($canCreate)
                                <button class="stocktake-save-button" type="submit" form="stocktake-entry-form">
                                    Simpan draf
                                </button>
                                @can('opname.adjust.approve')
                                    @if ($opname && $metrics['belum'] === 0)
                                        <button class="stocktake-apply-button" type="submit" form="stocktake-entry-form"
                                            formaction="{{ route('unit-bisnis.admin-gu.stok-opname.apply') }}"
                                            onclick="return confirm('Terapkan penyesuaian stok opname? Saldo unit akan berubah dan tindakan ini tercatat pada kartu stok.')">
                                            Terapkan penyesuaian
                                        </button>
                                    @endif
                                @endcan
                            @endif
                        </div>
                    </div>
                @endif
                @if ($canCreate && !$isApplied)
                    </form>
                @elseif ($isApplied)
                    <div class="stocktake-lock-notice">
                        Penyesuaian sudah diterapkan. Lihat atau unduh berita acara opname untuk dokumentasi.
                    </div>
                @elseif (!$canReset)
                    <div class="stocktake-lock-notice">
                        Anda hanya memiliki akses baca untuk halaman ini. Minta Admin GU berwenang menyimpan hitungan.
                    </div>
                @endif

                @if ($items->hasPages())
                    <div class="stocktake-pagination">
                        {{ $items->links() }}
                    </div>
                @endif
            @endif
        </section>
    </div>
@endsection
