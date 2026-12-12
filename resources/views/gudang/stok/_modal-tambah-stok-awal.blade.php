{{-- MODAL TAMBAH STOK AWAL (shared) --}}
@php($ui = $ui ?? 'store')
@if($ui === 'unit')
{{-- ═══════════════════════════════════════════ MODAL 4: TAMBAH STOK AWAL UNIT ═══ --}}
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
                            <label for="unit-initial-barang">Pilih Barang Katalog</label>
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
@else
{{-- ═══════════════════════════════════════════ MODAL 2: TAMBAH STOK AWAL ═══ --}}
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
                    <div class="store-stock-field is-full">
                        <label for="store-initial-barang">Pilih Barang Katalog <span
                                class="stock-paste-required">*</span></label>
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
                                    data-harga="{{ (float) ($existingStok?->hpp_terakhir ?? ($brgOption->harga_satuan ?? 0)) }}"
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
@endif
