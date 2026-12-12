{{-- MODAL EDIT STOK (shared) --}}
@php($ui = $ui ?? 'store')
@if($ui === 'unit')
{{-- ═══════════════════════════════════════════ MODAL 3: EDIT PARAMETER STOK UNIT ═══ --}}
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
@else
{{-- ═══════════════════════════════════════════ MODAL 3: EDIT STOK & RAK STORE ═══ --}}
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
@endif
