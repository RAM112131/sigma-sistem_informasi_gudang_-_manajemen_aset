<div x-cloak x-show="stockHistoryOpen" x-transition.opacity class="store-stock-modal-backdrop" role="presentation"
    @click.self="closeStockHistory()" @keydown.escape.window="if (stockHistoryOpen) closeStockHistory()">
    <section x-show="stockHistoryOpen" x-transition class="store-stock-modal" role="dialog" aria-modal="true"
        aria-labelledby="store-stock-modal-title" x-ref="stockHistoryDialog" tabindex="-1"
        @keydown.tab="trapStockHistoryFocus($event)">
        <header class="store-stock-modal-header">
            <div>
                <p class="store-stock-eyebrow">KARTU STOK · AUDIT MUTASI</p>
                <h2 id="store-stock-modal-title"
                    x-text="stockHistoryBarang ? stockHistoryBarang.nama : 'Riwayat Mutasi Barang'"></h2>
                <p class="store-stock-description" x-show="stockHistoryBarang">
                    <span x-text="stockHistoryBarang?.kode"></span>
                    <span aria-hidden="true">·</span>
                    <span x-text="stockHistoryBarang?.kategori"></span>
                    <span aria-hidden="true">·</span>
                    Satuan: <span x-text="stockHistoryBarang?.satuan"></span>
                    <span aria-hidden="true">·</span>
                    Minimum: <span x-text="stockHistoryBarang?.minimum_stok"></span>
                    <span aria-hidden="true">·</span>
                    Harga per unit: <span
                        x-text="`Rp ${Number(stockHistoryBarang?.harga_satuan || 0).toLocaleString('id-ID')}`"></span>
                    <span aria-hidden="true">·</span>
                    Total harga: <span
                        x-text="`Rp ${Number(stockHistoryBarang?.nilai_persediaan || 0).toLocaleString('id-ID')}`"></span>
                </p>
            </div>
            <button type="button" class="btn btn-outline store-stock-modal-close" x-ref="stockHistoryClose"
                aria-label="Tutup kartu stok" @click="closeStockHistory()">
                <span aria-hidden="true">&times;</span>
            </button>
        </header>

        <div class="store-stock-modal-content">
            <div x-show="stockHistoryLoading" class="store-stock-modal-feedback" role="status">
                Memuat riwayat mutasi stok...
            </div>
            <div x-show="stockHistoryError" class="store-stock-modal-feedback store-stock-modal-error" role="alert"
                x-text="stockHistoryError"></div>
            <template
                x-if="!stockHistoryLoading && !stockHistoryError && stockHistoryBarang && stockHistoryMutations.length === 0">
                <div class="store-stock-modal-feedback">Belum ada mutasi stok yang tercatat untuk barang ini.</div>
            </template>

            <div class="table-responsive"
                x-show="!stockHistoryLoading && !stockHistoryError && stockHistoryMutations.length > 0">
                <table class="data-table store-stock-modal-table">
                    <thead>
                        <tr>
                            <th>Waktu Mutasi</th>
                            <th>Jenis Transaksi</th>
                            <th>No. Dokumen</th>
                            <th>Pihak Terkait</th>
                            <th>Lokasi</th>
                            <th>Qty Masuk</th>
                            <th>Qty Keluar</th>
                            <th>Saldo</th>
                            <th class="text-right">Harga per unit</th>
                            <th class="text-right">Total harga</th>
                            <th>Petugas</th>
                        </tr>
                    </thead>
                    <tbody>
                        <template x-for="(mutation, index) in stockHistoryMutations" :key="`${mutation.ref}-${index}`">
                            <tr>
                                <td class="tabular" x-text="formatStockDate(mutation.tanggal)"></td>
                                <td><span class="badge" :class="mutation.badge" x-text="mutation.jenis"></span></td>
                                <td><strong class="store-stock-ref" x-text="mutation.ref"></strong></td>
                                <td x-text="mutation.pihak"></td>
                                <td x-text="mutation.lokasi || '—'"></td>
                                <td class="store-stock-in" x-text="mutation.masuk > 0 ? `+${mutation.masuk}` : '—'">
                                </td>
                                <td class="store-stock-out" x-text="mutation.keluar > 0 ? `-${mutation.keluar}` : '—'">
                                </td>
                                <td class="store-stock-balance"><span x-text="mutation.saldo"></span> <span
                                        x-text="stockHistoryBarang?.satuan"></span></td>
                                <td class="tabular text-right">
                                    <span
                                        x-text="Number(mutation.harga_satuan || 0) > 0 ? `Rp ${Number(mutation.harga_satuan).toLocaleString('id-ID')}` : '—'"></span>
                                </td>
                                <td class="tabular text-right">
                                    <span
                                        x-text="Number(mutation.nilai_mutasi || 0) > 0 ? `Rp ${Number(mutation.nilai_mutasi).toLocaleString('id-ID')}` : '—'"></span>
                                </td>
                                <td x-text="mutation.petugas"></td>
                            </tr>
                        </template>
                    </tbody>
                </table>
            </div>
        </div>

        <footer class="store-stock-modal-footer">
            <span>Riwayat ini untuk penelusuran dan audit; perubahan stok tercatat otomatis di buku mutasi.</span>
            <div class="store-stock-actions">
                <button type="button" class="btn btn-outline" @click="window.print()">Cetak</button>
                <button type="button" class="btn btn-primary" @click="closeStockHistory()">Selesai</button>
            </div>
        </footer>
    </section>
</div>

@if ($canCreateStoreStok)

    <div x-cloak x-show="initialStockModalOpen" x-transition.opacity class="store-stock-modal-backdrop"
        role="presentation" @click.self="closeInitialStockModal()"
        @keydown.escape.window="if (initialStockModalOpen) closeInitialStockModal()">
        <section x-show="initialStockModalOpen" x-transition class="store-stock-modal store-stock-modal-sm"
            role="dialog" aria-modal="true" aria-labelledby="store-initial-stock-title">
            <header class="store-stock-modal-header">
                <div>
                    <p class="store-stock-eyebrow">SALDO AWAL · TABEL STOKS</p>
                    <h2 id="store-initial-stock-title">Tambah Stok Awal Gudang Store</h2>
                    <p class="store-stock-description">Saldo awal dicatat langsung ke tabel stok dan riwayat mutasi
                        gudang.</p>
                </div>
                <button type="button" class="btn btn-outline store-stock-modal-close" aria-label="Tutup form stok awal"
                    @click="closeInitialStockModal()">
                    <span aria-hidden="true">&times;</span>
                </button>
            </header>

            <form method="POST" action="{{ route('store.stok.awal.store') }}" class="store-stock-form">
                @csrf
                <div class="store-stock-form-grid">
                    <div x-show="quickAddNotice" x-cloak class="store-stock-field is-full">
                        <div class="store-stock-alert is-success quick-add-return-notice" role="status"
                            x-text="quickAddNotice"></div>
                    </div>
                    <div class="store-stock-field is-full">
                        <div style="display:flex; align-items:center; justify-content:space-between; gap:12px;">
                            <label for="store-initial-barang">Pilih Barang Katalog <span
                                    class="stock-paste-required">*</span></label>
                            @if ($canQuickAddBarang ?? false)
                                <button type="button" class="btn btn-outline btn-sm"
                                    @click="openQuickAddFromInitialStock()">
                                    + Quick-Add Barang Baru
                                </button>
                            @endif
                        </div>
                        <select id="store-initial-barang" name="barang_id" x-model="initialStockForm.barang_id"
                            @change="onInitialBarangChange('store-initial-barang')" required>
                            <option value="">— Pilih Barang —</option>
                            @foreach ($initialStockBarangs as $brgOption)
                                @php
                                    $existingStok = $brgOption->stoks->first();
                                @endphp
                                <option value="{{ $brgOption->id }}"
                                    data-lokasi="{{ $existingStok?->lokasi_id ?? '' }}"
                                    data-minimum="{{ (float) ($existingStok?->minimum_stok ?? ($brgOption->minimum_stok ?? 0)) }}"
                                    data-current="{{ (float) ($existingStok?->qty ?? 0) }}">
                                    {{ $brgOption->kode }} — {{ $brgOption->nama }}
                                    ({{ $brgOption->satuan?->nama ?? '-' }})
                                    {{ $existingStok ? ' · Stok: ' . number_format((float) $existingStok->qty, 0, ',', '.') : '' }}
                                </option>
                            @endforeach
                        </select>
                    </div>

                    <div class="store-stock-field">
                        <label for="store-initial-qty">Jumlah Stok Awal <span
                                class="stock-paste-required">*</span></label>
                        <input id="store-initial-qty" type="number" name="qty" min="0.01" step="0.01"
                            x-model="initialStockForm.qty" placeholder="Contoh: 25" required>
                    </div>

                    <div class="store-stock-field">
                        <label for="store-initial-tanggal">Tanggal Acuan <span
                                class="stock-paste-required">*</span></label>
                        <input id="store-initial-tanggal" type="date" name="tanggal_acuan"
                            x-model="initialStockForm.tanggal_acuan" required>
                    </div>

                    <div class="store-stock-field">
                        <label for="store-initial-harga">Harga per unit (opsional)</label>
                        <input id="store-initial-harga" type="number" name="harga_awal" min="0"
                            step="0.01" x-model="initialStockForm.harga_awal" placeholder="0">
                        @error('harga_awal')
                            <p class="form-error" role="alert">{{ $message }}</p>
                        @enderror
                    </div>

                    <div class="store-stock-field">
                        <label for="store-initial-lokasi">Lokasi Penyimpanan (Rak)</label>
                        <select id="store-initial-lokasi" name="lokasi_id" x-model="initialStockForm.lokasi_id">
                            <option value="">Belum Ditentukan</option>
                            @foreach ($lokasiList as $loc)
                                <option value="{{ $loc->id }}">{{ $loc->nama }}
                                </option>
                            @endforeach
                        </select>
                    </div>

                    <div class="store-stock-field">
                        <label for="store-initial-min">Minimum Stok (Alert Menipis)</label>
                        <input id="store-initial-min" type="number" name="minimum_stok" min="0"
                            step="1" x-model="initialStockForm.minimum_stok" placeholder="0">
                    </div>

                    <div class="store-stock-field is-full">
                        <label for="store-initial-catatan">Catatan</label>
                        <input id="store-initial-catatan" type="text" name="catatan" maxlength="255"
                            x-model="initialStockForm.catatan"
                            placeholder="Opsional: saldo awal sistem / rak penempatan">
                    </div>
                </div>

                <footer class="store-stock-modal-footer">
                    <span>Jika barang sudah memiliki stok awal, penyesuaian selanjutnya gunakan Stok Opname atau
                        Penerimaan.</span>
                    <div class="store-stock-actions">
                        <button type="button" class="btn btn-outline"
                            @click="closeInitialStockModal()">Batal</button>
                        <button type="submit" class="btn btn-primary">Simpan Stok Awal</button>
                    </div>
                </footer>
            </form>
        </section>
    </div>


    <div x-cloak x-show="stockEditOpen" x-transition.opacity class="store-stock-modal-backdrop" role="presentation"
        @click.self="closeStockEdit()" @keydown.escape.window="if (stockEditOpen) closeStockEdit()">
        <section x-show="stockEditOpen" x-transition class="store-stock-modal store-stock-modal-sm" role="dialog"
            aria-modal="true" aria-labelledby="store-assign-rack-title">
            <header class="store-stock-modal-header">
                <div>
                    <p class="store-stock-eyebrow">EDIT PARAMETER STOK STORE</p>
                    <h2 id="store-assign-rack-title" x-text="stockEditForm.nama || 'Edit Stok Barang'">
                    </h2>
                    <p class="store-stock-description">
                        <span x-text="stockEditForm.kode"></span>
                        <span aria-hidden="true">·</span>
                        <span x-text="stockEditForm.kategori"></span>
                        <span aria-hidden="true">·</span>
                        Saldo: <strong x-text="`${stockEditForm.saldo} ${stockEditForm.satuan}`"></strong>
                    </p>
                </div>
                <button type="button" class="btn btn-outline store-stock-modal-close"
                    aria-label="Tutup form edit stok" @click="closeStockEdit()">
                    <span aria-hidden="true">&times;</span>
                </button>
            </header>

            <form method="POST" :action="stockEditForm.action" class="store-stock-form">
                @csrf
                @method('PATCH')
                <div class="store-stock-form-grid">
                    <div class="store-stock-field">
                        <label for="store-assign-lokasi">Lokasi / Rak Penyimpanan</label>
                        <select id="store-assign-lokasi" name="lokasi_id" x-model="stockEditForm.lokasi_id">
                            <option value="">Belum Ditentukan</option>
                            @foreach ($lokasiList as $loc)
                                <option value="{{ $loc->id }}">{{ $loc->nama }}
                                </option>
                            @endforeach
                        </select>
                    </div>
                    <div class="store-stock-field">
                        <label for="store-assign-min">Minimum Stok (Alert Menipis) <span
                                class="stock-paste-required">*</span></label>
                        <input id="store-assign-min" x-ref="stockEditMinimum" type="number" name="minimum_stok"
                            min="0" step="1" x-model="stockEditForm.minimum_stok" required>
                    </div>
                    <div class="store-stock-field">
                        <label for="store-assign-harga">Harga per unit (opsional)</label>
                        <input id="store-assign-harga" type="number" name="harga_satuan" min="0"
                            step="0.01" x-model="stockEditForm.harga_satuan" placeholder="0">
                        @error('harga_satuan')
                            <p class="form-error" role="alert">{{ $message }}</p>
                        @enderror
                    </div>
                </div>

                <footer class="store-stock-modal-footer">
                    <span>Saldo fisik hanya diubah melalui transaksi/opname, sedangkan identitas barang dikelola di
                        Master Data. Perubahan rak tercatat otomatis di Kartu Stok.</span>
                    <div class="store-stock-actions">
                        <button type="button" class="btn btn-outline" @click="closeStockEdit()">Batal</button>
                        <button type="submit" class="btn btn-primary">Simpan Perubahan</button>
                    </div>
                </footer>
            </form>
        </section>
    </div>


    <div x-cloak x-show="rackModalOpen" x-transition.opacity class="store-stock-modal-backdrop" role="presentation"
        @click.self="closeRackModal()" @keydown.escape.window="if (rackModalOpen) closeRackModal()">
        <section x-show="rackModalOpen" x-transition class="store-stock-modal store-stock-modal-sm" role="dialog"
            aria-modal="true" aria-labelledby="store-rack-modal-title">
            <header class="store-stock-modal-header">
                <div>
                    <p class="store-stock-eyebrow">MASTER RAK GUDANG STORE</p>
                    <h2 id="store-rack-modal-title"
                        x-text="rackForm.mode === 'edit' ? 'Edit Lokasi / Rak' : 'Tambah Lokasi / Rak Baru'"></h2>
                </div>
                <button type="button" class="btn btn-outline store-stock-modal-close" aria-label="Tutup form rak"
                    @click="closeRackModal()">
                    <span aria-hidden="true">&times;</span>
                </button>
            </header>

            <form method="POST" :action="rackForm.action" class="store-stock-form">
                @csrf
                <template x-if="rackForm.mode === 'edit'">
                    <input type="hidden" name="_method" value="PUT">
                </template>
                <div class="store-stock-form-grid">
                    <div class="store-stock-field is-full">
                        <label for="rack-nama">Nama Lokasi / Rak <span class="stock-paste-required">*</span></label>
                        <input id="rack-nama" type="text" name="nama" maxlength="100" x-model="rackForm.nama"
                            placeholder="Contoh: Rak A" required>
                    </div>
                    <div class="store-stock-field is-full">
                        <label for="rack-keterangan">Keterangan</label>
                        <input id="rack-keterangan" type="text" name="keterangan" maxlength="255"
                            x-model="rackForm.keterangan" placeholder="Zona atau lantai penyimpanan (opsional)">
                    </div>
                    <div class="store-stock-field is-full">
                        <label class="store-checkbox-label">
                            <input type="checkbox" name="is_aktif" value="1" x-model="rackForm.is_aktif">
                            <span>Rak aktif digunakan untuk penempatan stok</span>
                        </label>
                    </div>
                </div>

                <footer class="store-stock-modal-footer">
                    <span>Setiap unit Store dapat memiliki banyak rak penyimpanan (Rak A, Rak B, dst.).</span>
                    <div class="store-stock-actions">
                        <button type="button" class="btn btn-outline" @click="closeRackModal()">Batal</button>
                        <button type="submit" class="btn btn-primary"
                            x-text="rackForm.mode === 'edit' ? 'Simpan Perubahan' : 'Simpan Rak'"></button>
                    </div>
                </footer>
            </form>
        </section>
    </div>
@endif
