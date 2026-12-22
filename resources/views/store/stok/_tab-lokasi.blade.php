<div id="store-stock-panel-lokasi" role="tabpanel" aria-labelledby="store-stock-tab-lokasi"
    x-show="currentTab === 'lokasi_penyimpanan'" x-cloak>
    <section class="store-stock-panel" aria-labelledby="store-rack-title">
        <header class="store-stock-panel-header">
            <div>
                <h2 id="store-rack-title">Lokasi Penyimpanan (Rak) — {{ $activeUnit?->nama ?? 'Gudang Store' }}</h2>
                <p>Kelola kode rak fisik seperti Rak A, Rak B, atau Rak C agar petugas Store mudah menemukan
                    barang.</p>
            </div>
            <span class="store-stock-result-count">{{ number_format($lokasiAllList->count(), 0, ',', '.') }} rak</span>
        </header>


        <div class="table-responsive store-stock-desktop-table">
            <table class="data-table">
                <thead>
                    <tr>
                        <th style="width:52px;text-align:center;">No.</th>
                        <th>Nama Lokasi / Rak</th>
                        <th>Keterangan</th>
                        <th>Jumlah Barang</th>
                        <th>Status</th>
                        @if ($canCreateStoreStok)
                            <th class="text-right">Aksi</th>
                        @endif
                    </tr>
                </thead>
                <tbody>
                    @forelse ($lokasiAllList as $loc)
                        <tr>
                            <td style="text-align:center;color:var(--text-muted);">{{ $loop->iteration }}</td>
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
                                                onsubmit="return confirm('Hapus lokasi rak {{ $loc->nama }}?')">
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


        <div class="store-stock-mobile-list" aria-label="Daftar rak penyimpanan versi mobile">
            @forelse ($lokasiAllList as $loc)
                @php
                    $stokCount = (int) ($loc->stok_items_count ?? 0);
                    $rackPayload = [
                        'no' => $loop->iteration,
                        'kode' => (string) $loc->kode,
                        'nama' => (string) $loc->nama,
                        'keterangan' => $loc->keterangan ?: 'Tanpa keterangan tambahan',
                        'keterangan_raw' => (string) ($loc->keterangan ?? ''),
                        'stok_count' => $stokCount,
                        'stok_count_fmt' => number_format($stokCount, 0, ',', '.') . ' Barang',
                        'is_aktif' => (bool) $loc->is_aktif,
                        'status_text' => $loc->is_aktif ? 'Aktif' : 'Nonaktif',
                        'badge' => $loc->is_aktif ? 'badge-success' : 'badge-muted',
                        'update_action' => route('store.lokasi.update', $loc->id),
                        'toggle_action' => route('store.lokasi.toggle', $loc->id),
                        'destroy_action' => route('store.lokasi.destroy', $loc->id),
                        'toggle_label' => $loc->is_aktif ? 'Nonaktifkan Rak' : 'Aktifkan Rak',
                        'can_delete' => $stokCount === 0,
                    ];
                @endphp
                <button type="button" class="store-stock-mobile-row"
                    @click="openRackDetail(@js($rackPayload))"
                    aria-label="Lihat detail {{ $loc->nama }}, {{ $stokCount }} barang">
                    <div class="store-stock-row-main">
                        <span class="store-stock-row-title">{{ $loc->nama }}</span>
                        <span class="store-stock-row-meta">
                            <span>{{ $loc->keterangan ?: 'Tanpa keterangan' }}</span>
                        </span>
                    </div>
                    <div class="store-stock-row-side">
                        <strong class="store-stock-row-qty tabular-nums">
                            {{ number_format($stokCount, 0, ',', '.') }}
                        </strong>
                        <span class="badge {{ $loc->is_aktif ? 'badge-success' : 'badge-muted' }}">
                            {{ $loc->is_aktif ? 'Aktif' : 'Nonaktif' }}
                        </span>
                    </div>
                    <span class="store-stock-row-chevron" aria-hidden="true">&rsaquo;</span>
                </button>
            @empty
                <div class="store-stock-empty-cell">Belum ada lokasi rak terdaftar untuk Gudang Store.</div>
            @endforelse
        </div>

        <x-ui.bottom-sheet name="store-rack-detail" title="Detail Lokasi / Rak">
            <div class="store-stock-sheet-detail" x-show="selectedRackDetail">
                <div class="store-stock-sheet-head">
                    <div class="min-w-0">
                        <span class="store-stock-code" x-text="'No. ' + (selectedRackDetail?.no ?? '')"></span>
                        <h3 class="store-stock-sheet-title" x-text="selectedRackDetail?.nama"></h3>
                        <span class="store-stock-unit" x-text="selectedRackDetail?.kode"></span>
                    </div>
                    <span class="badge" :class="selectedRackDetail?.badge"
                        x-text="selectedRackDetail?.status_text"></span>
                </div>

                <dl class="store-stock-sheet-grid">
                    <div>
                        <dt>Barang Ditempatkan</dt>
                        <dd class="tabular-nums" x-text="selectedRackDetail?.stok_count_fmt"></dd>
                    </div>
                    <div>
                        <dt>Status</dt>
                        <dd x-text="selectedRackDetail?.status_text"></dd>
                    </div>
                    <div class="store-stock-sheet-full">
                        <dt>Keterangan</dt>
                        <dd x-text="selectedRackDetail?.keterangan"></dd>
                    </div>
                </dl>

                @if ($canCreateStoreStok)
                    <div class="store-stock-sheet-actions">
                        <button type="button" class="btn btn-primary" @click="editSelectedRackDetail()">
                            Edit Lokasi / Rak
                        </button>
                        <form method="POST" :action="selectedRackDetail?.toggle_action">
                            @csrf
                            @method('PATCH')
                            <button type="submit" class="btn btn-outline"
                                x-text="selectedRackDetail?.toggle_label"></button>
                        </form>
                        <template x-if="selectedRackDetail?.can_delete">
                            <form method="POST" :action="selectedRackDetail?.destroy_action"
                                @submit="if (!confirm('Hapus lokasi rak ' + (selectedRackDetail?.nama || '') + '?')) $event.preventDefault()">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="btn btn-outline store-rack-delete-btn">
                                    Hapus Rak
                                </button>
                            </form>
                        </template>
                    </div>
                @endif
            </div>
        </x-ui.bottom-sheet>
    </section>
</div>
