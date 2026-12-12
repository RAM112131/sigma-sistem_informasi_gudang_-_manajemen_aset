{{-- MODAL KARTU STOK (shared) --}}
@php($ui = $ui ?? 'store')
@if($ui === 'unit')
{{-- ═══════════════════════════════════════════ MODAL 1: KARTU STOK ═══ --}}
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


@else
{{-- ═══════════════════════════════════════════ MODAL 1: KARTU STOK ═══ --}}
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


@endif
