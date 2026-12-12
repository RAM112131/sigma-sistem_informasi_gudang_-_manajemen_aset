{{-- MODAL 1: KARTU STOK (shared) --}}
@include('gudang.stok._modal-kartu-stok', ['ui' => 'unit'])

@if ($canDeleteStok)
    {{-- ═══════════════════════════════════════════ MODAL 2: HAPUS BARANG ═══ --}}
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
    @include('gudang.stok._modal-edit-stok', ['ui' => 'unit'])
@endif

@if ($canImportStok)
    @include('gudang.stok._modal-tambah-stok-awal', ['ui' => 'unit'])

@include('gudang.stok._modal-lokasi-rak', ['ui' => 'unit'])
@endif
