@php
    $panelId = $panelId ?? 'gudang-stock-panel-lokasi';
    $tabId = $tabId ?? 'gudang-stock-tab-lokasi';
    $titleId = $titleId ?? 'gudang-rack-title';
    $unitLabel = $unitLabel ?? ($activeUnit?->nama ?? 'Gudang');
    $canManage = $canManage ?? false;
    $routes = $routes ?? [];
    $ui = $ui ?? 'store';
@endphp

@php
    $isStoreUi = $ui === 'store';
    $wrapClass = $isStoreUi ? 'store-stock-panel' : 'physical-stock-table-card';
    $headerClass = $isStoreUi ? 'store-stock-panel-header' : 'physical-stock-panel-header';
    $countClass = $isStoreUi ? 'store-stock-result-count' : 'physical-stock-result-count';
    $tableWrapClass = $isStoreUi ? 'table-responsive store-stock-desktop-table' : 'physical-stock-table-wrap';
    $tableClass = $isStoreUi ? 'data-table' : 'physical-stock-table';
    $actionsClass = $isStoreUi ? 'store-stock-row-actions' : 'physical-stock-actions';
    $emptyClass = $isStoreUi ? 'store-stock-empty-cell' : 'physical-stock-empty';
    $mobileListClass = $isStoreUi ? 'store-stock-mobile-list' : 'physical-stock-mobile-list';
    $mobileCardClass = $isStoreUi ? 'store-stock-mobile-card' : 'physical-stock-mobile-card';
    $mobileHeadClass = $isStoreUi ? 'store-stock-mobile-head' : 'physical-stock-mobile-head';
    $mobileGridClass = $isStoreUi ? 'store-stock-mobile-grid' : 'physical-stock-mobile-stats';
    $mobileStatClass = $isStoreUi ? 'store-stock-mobile-stat' : null;
    $codeClass = $isStoreUi ? 'store-stock-code' : 'physical-stock-item-code';
    $nameClass = $isStoreUi ? '' : 'physical-stock-item-name';
    $unitClass = $isStoreUi ? 'store-stock-unit' : 'physical-stock-unit';
    $deleteClass = $isStoreUi ? 'store-rack-delete-btn' : 'physical-rack-delete-btn';
    $countLabel = $isStoreUi ? 'rak' : 'lokasi';
    $emptyMessage = $isStoreUi
        ? 'Belum ada lokasi rak terdaftar untuk Gudang Store.'
        : 'Belum ada lokasi penyimpanan terdaftar untuk '.($activeUnit?->nama ?? 'Gudang Unit').'.';
@endphp

<div id="{{ $panelId }}" role="tabpanel" aria-labelledby="{{ $tabId }}"
    x-show="currentTab === 'lokasi_penyimpanan'" x-cloak>
    <section class="{{ $wrapClass }}" aria-labelledby="{{ $titleId }}">
        <header class="{{ $headerClass }}">
            <div>
                <h2 id="{{ $titleId }}">Lokasi Penyimpanan (Rak) — {{ $unitLabel }}</h2>
                <p>Kelola area atau rak penyimpanan fisik pada {{ $unitLabel }} agar penempatan stok mudah dilacak.</p>
            </div>
            <span class="{{ $countClass }}">{{ number_format(($lokasiAllList ?? collect())->count(), 0, ',', '.') }}
                {{ $countLabel }}</span>
        </header>

        <div class="{{ $tableWrapClass }}">
            <table class="{{ $tableClass }}">
                <thead>
                    <tr>
                        <th style="width:52px;text-align:center;">No.</th>
                        <th>Nama Lokasi / Rak</th>
                        <th>Keterangan</th>
                        <th>Jumlah Barang</th>
                        <th>Status</th>
                        @if ($canManage)
                            <th style="text-align:right;">Aksi</th>
                        @endif
                    </tr>
                </thead>
                <tbody>
                    @forelse ($lokasiAllList ?? collect() as $loc)
                        <tr>
                            <td style="text-align:center;color:var(--text-muted);">{{ $loop->iteration }}</td>
                            <td><strong>{{ $loc->nama }}</strong></td>
                            <td>{{ $loc->keterangan ?: '—' }}</td>
                            <td class="{{ $isStoreUi ? '' : 'physical-stock-number' }}">
                                @if ($isStoreUi)
                                    <span class="store-stock-amount">{{ number_format((int) ($loc->stok_items_count ?? 0), 0, ',', '.') }}</span>
                                    <span class="store-stock-unit">barang</span>
                                @else
                                    <strong>{{ number_format((int) ($loc->stok_items_count ?? 0), 0, ',', '.') }}</strong>
                                    <span class="physical-stock-unit">barang</span>
                                @endif
                            </td>
                            <td>
                                <span class="badge {{ $loc->is_aktif ? 'badge-success' : 'badge-muted' }}">
                                    {{ $loc->is_aktif ? 'Aktif' : 'Nonaktif' }}
                                </span>
                            </td>
                            @if ($canManage)
                                <td>
                                    <div class="{{ $actionsClass }}">
                                        <button type="button" class="btn btn-sm btn-outline"
                                            data-action="{{ route($routes['update'], $loc->id) }}"
                                            data-kode="{{ $loc->kode }}" data-nama="{{ $loc->nama }}"
                                            data-keterangan="{{ $loc->keterangan }}"
                                            data-aktif="{{ $loc->is_aktif ? '1' : '0' }}"
                                            @click="openEditRackModal($event.currentTarget)">
                                            Edit
                                        </button>
                                        <form method="POST" action="{{ route($routes['toggle'], $loc->id) }}">
                                            @csrf
                                            @method('PATCH')
                                            <button type="submit" class="btn btn-sm btn-outline">
                                                {{ $loc->is_aktif ? 'Nonaktifkan' : 'Aktifkan' }}
                                            </button>
                                        </form>
                                        @if ((int) ($loc->stok_items_count ?? 0) === 0)
                                            <form method="POST" action="{{ route($routes['destroy'], $loc->id) }}"
                                                onsubmit="return confirm('Hapus lokasi {{ $loc->nama }}?')">
                                                @csrf
                                                @method('DELETE')
                                                <button type="submit" class="btn btn-sm btn-outline {{ $deleteClass }}">Hapus</button>
                                            </form>
                                        @endif
                                    </div>
                                </td>
                            @endif
                        </tr>
                    @empty
                        <tr>
                            <td colspan="{{ $canManage ? 6 : 5 }}" class="{{ $emptyClass }}">{{ $emptyMessage }}</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <div class="{{ $mobileListClass }}" aria-label="Daftar lokasi penyimpanan versi mobile">
            @forelse ($lokasiAllList ?? collect() as $loc)
                <article class="{{ $mobileCardClass }}">
                    <div class="{{ $mobileHeadClass }}">
                        <div>
                            <span class="{{ $codeClass }}">No. {{ $loop->iteration }}</span>
                            @if ($isStoreUi)
                                <h3>{{ $loc->nama }}</h3>
                            @else
                                <span class="{{ $nameClass }}">{{ $loc->nama }}</span>
                            @endif
                            <span class="{{ $unitClass }}">{{ $loc->keterangan ?: 'Tanpa keterangan tambahan' }}</span>
                        </div>
                        <span class="badge {{ $loc->is_aktif ? 'badge-success' : 'badge-muted' }}">
                            {{ $loc->is_aktif ? 'Aktif' : 'Nonaktif' }}
                        </span>
                    </div>
                    <div class="{{ $mobileGridClass }}">
                        <div @class([$mobileStatClass => $isStoreUi])>
                            <span>Barang Ditempatkan</span>
                            <strong>{{ number_format((int) ($loc->stok_items_count ?? 0), 0, ',', '.') }} Barang</strong>
                        </div>
                    </div>
                    @if ($canManage)
                        <div class="{{ $isStoreUi ? 'store-stock-mobile-actions' : 'physical-stock-mobile-actions' }}">
                            <button type="button" class="btn btn-sm btn-outline"
                                data-action="{{ route($routes['update'], $loc->id) }}"
                                data-kode="{{ $loc->kode }}" data-nama="{{ $loc->nama }}"
                                data-keterangan="{{ $loc->keterangan }}" data-aktif="{{ $loc->is_aktif ? '1' : '0' }}"
                                @click="openEditRackModal($event.currentTarget)">
                                Edit
                            </button>
                            <form method="POST" action="{{ route($routes['toggle'], $loc->id) }}">
                                @csrf
                                @method('PATCH')
                                <button type="submit" class="btn btn-sm btn-outline">
                                    {{ $loc->is_aktif ? 'Nonaktifkan' : 'Aktifkan' }}
                                </button>
                            </form>
                            @if ((int) ($loc->stok_items_count ?? 0) === 0)
                                <form method="POST" action="{{ route($routes['destroy'], $loc->id) }}"
                                    onsubmit="return confirm('Hapus lokasi {{ $loc->nama }}?')">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="btn btn-sm btn-outline {{ $deleteClass }}">Hapus</button>
                                </form>
                            @endif
                        </div>
                    @endif
                </article>
            @empty
                <div class="{{ $emptyClass }}">{{ $emptyMessage }}</div>
            @endforelse
        </div>
    </section>
</div>
