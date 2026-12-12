{{-- MODAL RAK/LOKASI (shared) --}}
@php($ui = $ui ?? 'store')
@if($ui === 'unit')
{{-- ═══════════════════════════════════════════ MODAL 5: CRUD LOKASI / RAK UNIT ═══ --}}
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
@else
{{-- ═══════════════════════════════════════════ MODAL 4: CRUD RAK PENYIMPANAN ═══ --}}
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
