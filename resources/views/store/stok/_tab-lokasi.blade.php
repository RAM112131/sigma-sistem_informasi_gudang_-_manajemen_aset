{{-- ═══════════════════════════════════════════ TAB 2: LOKASI PENYIMPANAN (RAK) ═══ --}}
<div id="store-stock-panel-lokasi" role="tabpanel" aria-labelledby="store-stock-tab-lokasi"
    x-show="currentTab === 'lokasi_penyimpanan'" x-cloak>
    <section class="store-stock-panel" aria-labelledby="store-rack-title">
        <header class="store-stock-panel-header">
            <div>
                <h2 id="store-rack-title">Lokasi Penyimpanan (Rak) — {{ $activeUnit?->nama ?? 'Gudang Store' }}</h2>
                <p>Kelola kode rak fisik seperti Rak A, Rak B, atau Area Transit agar petugas Store mudah menemukan
                    barang.</p>
            </div>
            @if ($canCreateStoreStok)
                <button type="button" class="btn btn-primary btn-sm" @click="openCreateRackModal()">
                    + Tambah Rak
                </button>
            @endif
        </header>

        {{-- Desktop Rack Table --}}
        <div class="table-responsive store-stock-desktop-table">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Kode Rak</th>
                        <th>Nama Lokasi / Rak</th>
                        <th>Keterangan</th>
                        <th>Jumlah SKU</th>
                        <th>Status</th>
                        @if ($canCreateStoreStok)
                            <th class="text-right">Aksi</th>
                        @endif
                    </tr>
                </thead>
                <tbody>
                    @forelse ($lokasiAllList as $loc)
                        <tr>
                            <td><span class="store-stock-code">{{ $loc->kode }}</span></td>
                            <td><strong>{{ $loc->nama }}</strong></td>
                            <td>{{ $loc->keterangan ?: '—' }}</td>
                            <td>
                                <span
                                    class="store-stock-amount">{{ number_format((int) ($loc->stok_items_count ?? 0), 0, ',', '.') }}</span>
                                <span class="store-stock-unit">barang</span>
                            </td>
                            <td>
                                <span class="badge {{ $loc->is_aktif ? 'badge-success' : 'badge-muted' }}">
                                    {{ $loc->is_aktif ? 'Aktif' : 'Nonaktif' }}
                                </span>
                            </td>
                            @if ($canCreateStoreStok)
                                <td>
                                    <div class="store-stock-row-actions">
                                        <button type="button" class="btn btn-sm btn-outline"
                                            data-action="{{ route('store.lokasi.update', $loc->id) }}"
                                            data-kode="{{ $loc->kode }}" data-nama="{{ $loc->nama }}"
                                            data-keterangan="{{ $loc->keterangan }}"
                                            data-aktif="{{ $loc->is_aktif ? '1' : '0' }}"
                                            @click="openEditRackModal($event.currentTarget)">
                                            Edit
                                        </button>
                                        <form method="POST" action="{{ route('store.lokasi.toggle', $loc->id) }}">
                                            @csrf
                                            @method('PATCH')
                                            <button type="submit" class="btn btn-sm btn-outline">
                                                {{ $loc->is_aktif ? 'Nonaktifkan' : 'Aktifkan' }}
                                            </button>
                                        </form>
                                        @if ((int) ($loc->stok_items_count ?? 0) === 0)
                                            <form method="POST" action="{{ route('store.lokasi.destroy', $loc->id) }}"
                                                onsubmit="return confirm('Hapus lokasi rak {{ $loc->kode }}?')">
                                                @csrf
                                                @method('DELETE')
                                                <button type="submit"
                                                    class="btn btn-sm btn-outline store-rack-delete-btn">
                                                    Hapus
                                                </button>
                                            </form>
                                        @endif
                                    </div>
                                </td>
                            @endif
                        </tr>
                    @empty
                        <tr>
                            <td colspan="{{ $canCreateStoreStok ? 6 : 5 }}" class="store-stock-empty-cell">
                                Belum ada lokasi rak terdaftar untuk Gudang Store.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        {{-- Mobile Rack Cards --}}
        <div class="store-stock-mobile-list" aria-label="Daftar rak penyimpanan versi mobile">
            @forelse ($lokasiAllList as $loc)
                <article class="store-stock-mobile-card">
                    <div class="store-stock-mobile-head">
                        <div>
                            <span class="store-stock-code">{{ $loc->kode }}</span>
                            <h3>{{ $loc->nama }}</h3>
                            <span class="store-stock-unit">{{ $loc->keterangan ?: 'Tanpa keterangan tambahan' }}</span>
                        </div>
                        <span class="badge {{ $loc->is_aktif ? 'badge-success' : 'badge-muted' }}">
                            {{ $loc->is_aktif ? 'Aktif' : 'Nonaktif' }}
                        </span>
                    </div>
                    <div class="store-stock-mobile-grid">
                        <div class="store-stock-mobile-stat">
                            <span>Barang Ditempatkan</span>
                            <strong>{{ number_format((int) ($loc->stok_items_count ?? 0), 0, ',', '.') }} SKU</strong>
                        </div>
                    </div>
                    @if ($canCreateStoreStok)
                        <div class="store-stock-mobile-actions">
                            <button type="button" class="btn btn-sm btn-outline"
                                data-action="{{ route('store.lokasi.update', $loc->id) }}"
                                data-kode="{{ $loc->kode }}" data-nama="{{ $loc->nama }}"
                                data-keterangan="{{ $loc->keterangan }}" data-aktif="{{ $loc->is_aktif ? '1' : '0' }}"
                                @click="openEditRackModal($event.currentTarget)">
                                Edit
                            </button>
                            <form method="POST" action="{{ route('store.lokasi.toggle', $loc->id) }}">
                                @csrf
                                @method('PATCH')
                                <button type="submit" class="btn btn-sm btn-outline">
                                    {{ $loc->is_aktif ? 'Nonaktifkan' : 'Aktifkan' }}
                                </button>
                            </form>
                            @if ((int) ($loc->stok_items_count ?? 0) === 0)
                                <form method="POST" action="{{ route('store.lokasi.destroy', $loc->id) }}"
                                    onsubmit="return confirm('Hapus lokasi rak {{ $loc->kode }}?')">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit"
                                        class="btn btn-sm btn-outline store-rack-delete-btn">Hapus</button>
                                </form>
                            @endif
                        </div>
                    @endif
                </article>
            @empty
                <div class="store-stock-empty-cell">Belum ada lokasi rak terdaftar untuk Gudang Store.</div>
            @endforelse
        </div>
    </section>
</div>
