{{-- MODAL 1: KARTU STOK (shared) --}}
@include('gudang.stok._modal-kartu-stok', ['ui' => 'store'])

@if ($canCreateStoreStok)
    @include('gudang.stok._modal-tambah-stok-awal', ['ui' => 'store'])

@include('gudang.stok._modal-edit-stok', ['ui' => 'store'])

    @include('gudang.stok._modal-lokasi-rak', ['ui' => 'store'])
@endif
