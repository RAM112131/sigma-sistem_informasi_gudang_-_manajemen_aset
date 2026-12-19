<div x-show="stockHistoryOpen" x-cloak x-transition.opacity class="stock-card-backdrop" role="presentation"
    @click.self="closeStockHistory()" @keydown.escape.window="if (stockHistoryOpen) closeStockHistory()">
    <section x-show="stockHistoryOpen" x-transition class="stock-card-modal" role="dialog" aria-modal="true"
        aria-labelledby="stock-card-title" x-ref="stockHistoryDialog" tabindex="-1"
        @keydown.tab="trapStockHistoryFocus($event)">
        <header class="stock-card-modal-header">
            <div>
                <h2 id="stock-card-title">Kartu Stok</h2>
                <div class="stock-card-modal-subtitle" x-show="stockHistoryBarang">
                    <span x-text="stockHistoryBarang?.nama"></span>
                    <span aria-hidden="true"> · </span>
                    <span x-text="stockHistoryBarang?.kode"></span>
                </div>
            </div>

            <button x-ref="stockHistoryClose" class="stock-card-close" type="button" aria-label="Tutup kartu stok"
                @click="closeStockHistory()">
                <svg aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <path d="m18 6-12 12M6 6l12 12" />
                </svg>
            </button>
        </header>
        <div class="stock-card-modal-body">
            <div x-show="stockHistoryLoading" class="stock-card-feedback" role="status">Memuat riwayat mutasi...</div>
            <div x-show="stockHistoryError" class="stock-card-feedback is-error" role="alert"
                x-text="stockHistoryError"></div>
            <template x-if="stockHistoryBarang && !stockHistoryLoading && !stockHistoryError">
                <div>
                    <div class="stock-card-modal-summary">
                        <span>Kategori: <strong x-text="stockHistoryBarang.kategori"></strong></span>
                        <span>Satuan: <strong x-text="stockHistoryBarang.satuan"></strong></span>
                        <span>Minimum: <strong
                                x-text="formatStockQuantity(stockHistoryBarang.minimum_stok)"></strong></span>
                        <span>Lokasi: <strong x-text="stockHistoryBarang.lokasi || 'Belum ditentukan'"></strong></span>
                        <span>Gudang: <strong x-text="stockHistoryGudang"></strong></span>
                    </div>
                    <div class="stock-card-table-wrap">
                        <table class="stock-card-table">
                            <thead>
                                <tr>
                                    <th>Waktu Mutasi</th>
                                    <th>Jenis Transaksi</th>
                                    <th>No. Dokumen / Referensi</th>
                                    <th>Pihak Terkait</th>
                                    <th>Lokasi</th>
                                    <th>Qty Masuk</th>
                                    <th>Qty Keluar</th>
                                    <th>Saldo Stok</th>
                                    <th>Petugas</th>
                                </tr>
                            </thead>
                            <tbody>
                                <template x-for="(mutation, index) in stockHistoryMutations"
                                    :key="`${mutation.ref}-${index}`">
                                    <tr>
                                        <td class="physical-stock-number" x-text="formatStockDate(mutation.tanggal)">
                                        </td>
                                        <td><span class="badge" :class="mutation.badge" x-text="mutation.jenis"></span>
                                        </td>
                                        <td class="physical-stock-number" x-text="mutation.ref"></td>
                                        <td x-text="mutation.pihak"></td>
                                        <td x-text="mutation.lokasi || '—'"></td>
                                        <td class="is-in physical-stock-number"
                                            x-text="mutation.masuk > 0 ? '+' + formatStockQuantity(mutation.masuk) : '—'">
                                        </td>
                                        <td class="is-out physical-stock-number"
                                            x-text="mutation.keluar > 0 ? '-' + formatStockQuantity(mutation.keluar) : '—'">
                                        </td>
                                        <td class="is-balance physical-stock-number"><span
                                                x-text="formatStockQuantity(mutation.saldo)"></span> <span
                                                x-text="stockHistoryBarang.satuan"></span></td>
                                        <td x-text="mutation.petugas"></td>
                                    </tr>
                                </template>
                                <tr x-show="stockHistoryMutations.length === 0">
                                    <td colspan="9" class="stock-card-feedback">Belum ada data mutasi tercatat untuk
                                        barang ini.</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </template>
        </div>
    </section>
</div>

@if ($canDeleteStok)
    <div id="stock-delete-confirm-modal" x-show="stockDeleteOpen" x-cloak x-transition.opacity
        class="stock-card-backdrop" role="presentation" @click.self="closeStockDelete()"
        @keydown.escape.window="if (stockDeleteOpen) closeStockDelete()">
        <section class="stock-card-modal stock-edit-modal" role="dialog" aria-modal="true"
            aria-labelledby="stock-delete-title" aria-describedby="stock-delete-description" tabindex="-1">
            <header class="stock-card-modal-header">
                <div>
                    <h2 id="stock-delete-title">Hapus barang dari daftar stok?</h2>
                    <div class="stock-card-modal-subtitle" x-text="stockDeleteForm.name"></div>
                </div>
                <button x-ref="stockDeleteClose" class="stock-edit-close" type="button"
                    aria-label="Tutup konfirmasi hapus" @click="closeStockDelete()">
                    <svg aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <path d="m18 6-12 12M6 6l12 12" />
                    </svg>
                </button>
            </header>
            <div class="stock-card-modal-body">
                <div id="stock-delete-description" class="stock-delete-notice" role="note">
                    <svg aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                        stroke-width="1.8">
                        <path d="M12 3 2.8 20h18.4L12 3Z" />
                        <path d="M12 9v5m0 3h.01" />
                    </svg>
                    <span>
                        Penghapusan hanya dapat dilakukan jika saldo fisik sudah nol dan tidak ada transaksi yang masih
                        menunggu pencatatan atau verifikasi. Riwayat transaksi yang sudah ada tetap tersimpan.
                    </span>
                </div>
                <form :action="stockDeleteForm.action" method="POST">
                    @csrf
                    @method('DELETE')
                    <div class="stock-edit-actions">
                        <button x-ref="stockDeleteCancel" class="stock-edit-button" type="button"
                            @click="closeStockDelete()">Batal</button>
                        <button class="stock-edit-button is-danger" type="submit">Hapus Barang</button>
                    </div>
                </form>
            </div>
        </section>
    </div>
@endif

@if ($canEditStok)
    @php
        $stockEditHasErrors =
            old('_method') === 'PUT' &&
            ($errors->has('minimum_stok') || $errors->has('harga_satuan') || $errors->has('lokasi_id'));
        $stockEditOldId = $stockEditHasErrors ? old('barang_id') : null;
    @endphp

    <div x-show="stockEditOpen" x-cloak x-transition.opacity class="stock-card-backdrop" role="presentation"
        @click.self="closeStockEdit()" @keydown.escape.window="if (stockEditOpen) closeStockEdit()"
        @if ($stockEditOldId) data-id="{{ $stockEditOldId }}"
            data-action="{{ route('unit-bisnis.stok.update', ['barang' => $stockEditOldId]) }}"
            data-kode="{{ old('kode') }}"
            data-nama="{{ old('nama') }}"
            data-lokasi-id="{{ old('lokasi_id') }}"
            data-minimum-stok="{{ old('minimum_stok') }}"
            data-harga-satuan="{{ old('harga_satuan') }}"
            x-init="openStockEdit($el)" @endif>
        <section class="stock-card-modal stock-edit-modal" role="dialog" aria-modal="true"
            aria-labelledby="stock-edit-title" tabindex="-1">
            <header class="stock-card-modal-header">
                <div>
                    <h2 id="stock-edit-title" x-text="stockEditForm.nama || 'Edit Parameter Stok Unit'"></h2>
                    <div class="stock-card-modal-subtitle">
                        <span x-text="stockEditForm.kode"></span>
                        <span aria-hidden="true"> · </span>
                        <span x-text="stockEditForm.kategori"></span>
                        <span aria-hidden="true"> · </span>
                        Saldo: <strong x-text="`${stockEditForm.saldo} ${stockEditForm.satuan}`"></strong>
                    </div>
                </div>
                <button x-ref="stockEditClose" class="stock-edit-close" type="button" aria-label="Tutup form edit"
                    @click="closeStockEdit()">
                    <svg aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                        stroke-width="2">
                        <path d="m18 6-12 12M6 6l12 12" />
                    </svg>
                </button>
            </header>
            <div class="stock-card-modal-body">
                <div class="stock-edit-notice" role="note">
                    Pengaturan berlaku khusus untuk {{ $activeUnit?->nama ?? 'Unit Bisnis' }}. Saldo fisik diubah lewat
                    transaksi/stok opname dan identitas master barang dikelola di Master Data.
                </div>
                <form :action="stockEditForm.action" method="POST">
                    @csrf
                    @method('PUT')
                    <input type="hidden" name="barang_id" x-model="stockEditForm.id">

                    <div class="stock-edit-grid">
                        <div class="stock-edit-field is-full">
                            <label for="stock-edit-lokasi">Lokasi / Rak Penyimpanan</label>
                            <select id="stock-edit-lokasi" name="lokasi_id" x-model="stockEditForm.lokasi_id">
                                <option value="">Belum Ditentukan</option>
                                @foreach ($lokasiList as $loc)
                                    <option value="{{ $loc->id }}">{{ $loc->nama }}</option>
                                @endforeach
                            </select>
                            @error('lokasi_id')
                                <p class="form-error" role="alert">{{ $message }}</p>
                            @enderror
                        </div>
                        <div class="stock-edit-field">
                            <label for="stock-edit-minimum">Stok Minimum (Alert Menipis)</label>
                            <input id="stock-edit-minimum" x-ref="stockEditMinimum" type="number"
                                name="minimum_stok" min="0" step="1"
                                x-model="stockEditForm.minimum_stok" required>
                            @error('minimum_stok')
                                <p class="form-error" role="alert">{{ $message }}</p>
                            @enderror
                        </div>
                        <div class="stock-edit-field">
                            <label for="stock-edit-price">HPP Berlaku (Rp)</label>
                            <input id="stock-edit-price" type="number" name="harga_satuan" min="0"
                                step="0.01" x-model="stockEditForm.harga_satuan" placeholder="0">
                            @error('harga_satuan')
                                <p class="form-error" role="alert">{{ $message }}</p>
                            @enderror
                        </div>
                    </div>

                    <div class="stock-edit-actions">
                        <button class="stock-edit-button" type="button" @click="closeStockEdit()">Batal</button>
                        <button class="stock-edit-button is-primary" type="submit">Simpan Perubahan</button>
                    </div>
                </form>
            </div>
        </section>
    </div>
@endif

@if ($canImportStok)

    <div x-show="initialStockModalOpen" x-cloak x-transition.opacity class="stock-card-backdrop" role="presentation"
        @click.self="closeInitialStockModal()"
        @keydown.escape.window="if (initialStockModalOpen) closeInitialStockModal()">
        <section class="stock-card-modal stock-edit-modal" role="dialog" aria-modal="true"
            aria-labelledby="unit-initial-stock-title" tabindex="-1">
            <header class="stock-card-modal-header">
                <div>
                    <h2 id="unit-initial-stock-title">Tambah Stok Awal {{ $activeUnit?->nama ?? 'Unit Bisnis' }}</h2>
                    <div class="stock-card-modal-subtitle">Saldo awal tercatat langsung di tabel stok dan buku mutasi
                        unit.</div>
                </div>
                <button class="stock-edit-close" type="button" aria-label="Tutup form stok awal"
                    @click="closeInitialStockModal()">
                    <svg aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                        stroke-width="2">
                        <path d="m18 6-12 12M6 6l12 12" />
                    </svg>
                </button>
            </header>
            <div class="stock-card-modal-body">
                <form action="{{ route('unit-bisnis.stok.awal.store') }}" method="POST">
                    @csrf
                    <div class="stock-edit-grid">
                        <div class="stock-edit-field is-full">
                            <div style="display:flex; align-items:center; justify-content:space-between; gap:12px;">
                                <label for="unit-initial-barang">Pilih Barang Katalog</label>
                                @if ($canQuickAddBarang ?? false)
                                    <button type="button" class="btn btn-outline btn-sm"
                                        @click="window.dispatchEvent(new CustomEvent('open-quick-add', { detail: {} }))">
                                        + Quick-Add Barang Baru
                                    </button>
                                @endif
                            </div>
                            <select id="unit-initial-barang" name="barang_id" x-model="initialStockForm.barang_id"
                                @change="onInitialBarangChange('unit-initial-barang')" required>
                                <option value="">— Pilih Barang —</option>
                                @foreach ($initialStockBarangs as $brgOption)
                                    @php
                                        $existingUnitStok = $brgOption->stoks->first();
                                    @endphp
                                    <option value="{{ $brgOption->id }}"
                                        data-lokasi="{{ $existingUnitStok?->lokasi_id ?? '' }}"
                                        data-minimum="{{ (float) ($existingUnitStok?->minimum_stok ?? ($brgOption->minimum_stok ?? 0)) }}"
                                        data-harga="{{ (float) ($existingUnitStok?->hpp_terakhir ?? ($brgOption->harga_satuan ?? 0)) }}">
                                        {{ $brgOption->kode }} — {{ $brgOption->nama }}
                                        ({{ $brgOption->satuan?->nama ?? '-' }})
                                        {{ $existingUnitStok ? ' · Stok: ' . number_format((float) $existingUnitStok->qty, 0, ',', '.') : '' }}
                                    </option>
                                @endforeach
                            </select>
                        </div>

                        <div class="stock-edit-field">
                            <label for="unit-initial-qty">Jumlah Stok Awal</label>
                            <input id="unit-initial-qty" type="number" name="qty" min="0.01"
                                step="0.01" x-model="initialStockForm.qty" placeholder="Contoh: 10" required>
                        </div>

                        <div class="stock-edit-field">
                            <label for="unit-initial-tanggal">Tanggal Acuan</label>
                            <input id="unit-initial-tanggal" type="date" name="tanggal_acuan"
                                x-model="initialStockForm.tanggal_acuan" required>
                        </div>

                        <div class="stock-edit-field">
                            <label for="unit-initial-lokasi">Lokasi / Rak Penyimpanan</label>
                            <select id="unit-initial-lokasi" name="lokasi_id" x-model="initialStockForm.lokasi_id">
                                <option value="">Belum Ditentukan</option>
                                @foreach ($lokasiList as $loc)
                                    <option value="{{ $loc->id }}">{{ $loc->nama }}</option>
                                @endforeach
                            </select>
                        </div>

                        <div class="stock-edit-field">
                            <label for="unit-initial-harga">HPP Berlaku (Rp)</label>
                            <input id="unit-initial-harga" type="number" name="harga_awal" min="0"
                                step="0.01" x-model="initialStockForm.harga_awal" placeholder="0">
                        </div>

                        <div class="stock-edit-field">
                            <label for="unit-initial-min">Minimum Stok (Alert Menipis)</label>
                            <input id="unit-initial-min" type="number" name="minimum_stok" min="0"
                                step="1" x-model="initialStockForm.minimum_stok" placeholder="0">
                        </div>

                        <div class="stock-edit-field">
                            <label for="unit-initial-catatan">Catatan</label>
                            <input id="unit-initial-catatan" type="text" name="catatan" maxlength="255"
                                x-model="initialStockForm.catatan" placeholder="Opsional: saldo awal unit bisnis">
                        </div>
                    </div>

                    <div class="stock-edit-actions">
                        <button class="stock-edit-button" type="button"
                            @click="closeInitialStockModal()">Batal</button>
                        <button class="stock-edit-button is-primary" type="submit">Simpan Stok Awal</button>
                    </div>
                </form>
            </div>
        </section>
    </div>
@endif

@if ($canManageLokasi)
    <div x-show="rackModalOpen" x-cloak x-transition.opacity class="stock-card-backdrop" role="presentation"
        @click.self="closeRackModal()" @keydown.escape.window="if (rackModalOpen) closeRackModal()">
        <section class="stock-card-modal stock-edit-modal" role="dialog" aria-modal="true"
            aria-labelledby="unit-rack-modal-title" tabindex="-1">
            <header class="stock-card-modal-header">
                <div>
                    <h2 id="unit-rack-modal-title"
                        x-text="rackForm.mode === 'edit' ? 'Edit Lokasi / Rak' : 'Tambah Lokasi / Rak Baru'"></h2>
                    <div class="stock-card-modal-subtitle">Pengaturan rak penyimpanan untuk
                        {{ $activeUnit?->nama ?? 'Unit Bisnis' }}.</div>
                </div>
                <button class="stock-edit-close" type="button" aria-label="Tutup form lokasi"
                    @click="closeRackModal()">
                    <svg aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                        stroke-width="2">
                        <path d="m18 6-12 12M6 6l12 12" />
                    </svg>
                </button>
            </header>
            <div class="stock-card-modal-body">
                <form method="POST" :action="rackForm.action">
                    @csrf
                    <template x-if="rackForm.mode === 'edit'">
                        <input type="hidden" name="_method" value="PUT">
                    </template>
                    <div class="stock-edit-grid">
                        <div class="stock-edit-field is-full">
                            <label for="unit-rack-nama">Nama Lokasi / Rak</label>
                            <input id="unit-rack-nama" type="text" name="nama" maxlength="120"
                                x-model="rackForm.nama" placeholder="Contoh: Rak Bumbu / Cold Storage" required>
                        </div>
                        <div class="stock-edit-field is-full">
                            <label for="unit-rack-keterangan">Keterangan</label>
                            <input id="unit-rack-keterangan" type="text" name="keterangan" maxlength="255"
                                x-model="rackForm.keterangan" placeholder="Zona atau area penyimpanan (opsional)">
                        </div>
                        <div class="stock-edit-field is-full">
                            <label class="physical-checkbox-label">
                                <input type="checkbox" name="is_aktif" value="1" x-model="rackForm.is_aktif">
                                <span>Lokasi aktif digunakan untuk penempatan stok</span>
                            </label>
                        </div>
                    </div>
                    <div class="stock-edit-actions">
                        <button type="button" class="stock-edit-button" @click="closeRackModal()">Batal</button>
                        <button type="submit" class="stock-edit-button is-primary"
                            x-text="rackForm.mode === 'edit' ? 'Simpan Perubahan' : 'Simpan Lokasi'"></button>
                    </div>
                </form>
            </div>
        </section>
    </div>
@endif
