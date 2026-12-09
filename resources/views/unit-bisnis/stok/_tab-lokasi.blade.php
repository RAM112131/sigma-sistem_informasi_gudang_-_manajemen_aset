{{-- ═══════════════════════════════════════════ TAB 2: LOKASI PENYIMPANAN (RAK) UNIT ═══ --}}
<div id="unit-stock-panel-lokasi" role="tabpanel" aria-labelledby="unit-stock-tab-lokasi"
    x-show="currentTab === 'lokasi_penyimpanan'" x-cloak>
    <section class="physical-stock-table-card" aria-labelledby="unit-rack-title">
        <header class="physical-stock-panel-header">
            <div>
                <h2 id="unit-rack-title">Lokasi Penyimpanan (Rak) — {{ $activeUnit?->nama ?? 'Gudang Unit' }}</h2>
                <p>Kelola area atau rak penyimpanan fisik pada {{ $activeUnit?->nama ?? 'Gudang Unit' }} agar
                    penempatan stok mudah dilacak.</p>
            </div>
            <span
                class="physical-stock-result-count">{{ number_format(($lokasiAllList ?? collect())->count(), 0, ',', '.') }}
                lokasi</span>
        </header>

        <div class="physical-stock-table-wrap">
            <table class="physical-stock-table">
                <thead>
                    <tr>
                        <th style="width:52px;text-align:center;">No.</th>
                        <th>Nama Lokasi / Rak</th>
                        <th>Keterangan</th>
                        <th>Jumlah Barang</th>
                        <th>Status</th>
                        @if ($canManageLokasi)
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
                            <td class="physical-stock-number">
                                <strong>{{ number_format((int) ($loc->stok_items_count ?? 0), 0, ',', '.') }}</strong>
                                <span class="physical-stock-unit">barang</span>
                            </td>
                            <td>
                                <span class="badge {{ $loc->is_aktif ? 'badge-success' : 'badge-muted' }}">
                                    {{ $loc->is_aktif ? 'Aktif' : 'Nonaktif' }}
                                </span>
                            </td>
                            @if ($canManageLokasi)
                                <td>
                                    <div class="physical-stock-actions">
                                        <button type="button" class="btn btn-sm btn-outline"
                                            data-action="{{ route('unit-bisnis.lokasi.update', $loc->id) }}"
                                            data-kode="{{ $loc->kode }}" data-nama="{{ $loc->nama }}"
                                            data-keterangan="{{ $loc->keterangan }}"
                                            data-aktif="{{ $loc->is_aktif ? '1' : '0' }}"
                                            @click="openEditRackModal($event.currentTarget)">
                                            Edit
                                        </button>
                                        <form method="POST"
                                            action="{{ route('unit-bisnis.lokasi.toggle', $loc->id) }}">
                                            @csrf
                                            @method('PATCH')
                                            <button type="submit" class="btn btn-sm btn-outline">
                                                {{ $loc->is_aktif ? 'Nonaktifkan' : 'Aktifkan' }}
                                            </button>
                                        </form>
                                        @if ((int) ($loc->stok_items_count ?? 0) === 0)
                                            <form method="POST"
                                                action="{{ route('unit-bisnis.lokasi.destroy', $loc->id) }}"
                                                onsubmit="return confirm('Hapus lokasi penyimpanan {{ $loc->nama }}?')">
                                                @csrf
                                                @method('DELETE')
                                                <button type="submit"
                                                    class="btn btn-sm btn-outline physical-rack-delete-btn">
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
                            <td colspan="{{ $canManageLokasi ? 6 : 5 }}" class="physical-stock-empty">
                                Belum ada lokasi penyimpanan terdaftar untuk {{ $activeUnit?->nama ?? 'Gudang Unit' }}.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <div class="physical-stock-mobile-list" aria-label="Daftar lokasi penyimpanan versi mobile">
            @forelse ($lokasiAllList ?? collect() as $loc)
                <article class="physical-stock-mobile-card">
                    <div class="physical-stock-mobile-head">
                        <div>
                            <span class="physical-stock-item-code">No. {{ $loop->iteration }}</span>
                            <span class="physical-stock-item-name">{{ $loc->nama }}</span>
                            <span
                                class="physical-stock-unit">{{ $loc->keterangan ?: 'Tanpa keterangan tambahan' }}</span>
                        </div>
                        <span class="badge {{ $loc->is_aktif ? 'badge-success' : 'badge-muted' }}">
                            {{ $loc->is_aktif ? 'Aktif' : 'Nonaktif' }}
                        </span>
                    </div>
                    <div class="physical-stock-mobile-stats">
                        <div>
                            <span>Barang Ditempatkan</span>
                            <strong>{{ number_format((int) ($loc->stok_items_count ?? 0), 0, ',', '.') }}
                                Barang</strong>
                        </div>
                    </div>
                    @if ($canManageLokasi)
                        <div class="physical-stock-mobile-actions">
                            <button type="button" class="btn btn-sm btn-outline"
                                data-action="{{ route('unit-bisnis.lokasi.update', $loc->id) }}"
                                data-kode="{{ $loc->kode }}" data-nama="{{ $loc->nama }}"
                                data-keterangan="{{ $loc->keterangan }}" data-aktif="{{ $loc->is_aktif ? '1' : '0' }}"
                                @click="openEditRackModal($event.currentTarget)">
                                Edit
                            </button>
                            <form method="POST" action="{{ route('unit-bisnis.lokasi.toggle', $loc->id) }}">
                                @csrf
                                @method('PATCH')
                                <button type="submit" class="btn btn-sm btn-outline">
                                    {{ $loc->is_aktif ? 'Nonaktifkan' : 'Aktifkan' }}
                                </button>
                            </form>
                            @if ((int) ($loc->stok_items_count ?? 0) === 0)
                                <form method="POST" action="{{ route('unit-bisnis.lokasi.destroy', $loc->id) }}"
                                    onsubmit="return confirm('Hapus lokasi penyimpanan {{ $loc->nama }}?')">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit"
                                        class="btn btn-sm btn-outline physical-rack-delete-btn">Hapus</button>
                                </form>
                            @endif
                        </div>
                    @endif
                </article>
            @empty
                <div class="physical-stock-empty">
                    Belum ada lokasi penyimpanan terdaftar untuk {{ $activeUnit?->nama ?? 'Gudang Unit' }}.
                </div>
            @endforelse
        </div>
    </section>
</div>
