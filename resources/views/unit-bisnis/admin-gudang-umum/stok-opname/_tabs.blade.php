<nav class="stocktake-tabs" aria-label="Navigasi stok opname">
    <a href="{{ route('unit-bisnis.admin-gu.stok-opname.index') }}"
        @if ($activeTab === 'index') aria-current="page" @endif
        class="stocktake-tab {{ $activeTab === 'index' ? 'is-active' : '' }}">
        Hitung Opname
    </a>
    <a href="{{ route('unit-bisnis.admin-gu.stok-opname.drafts') }}"
        @if ($activeTab === 'drafts') aria-current="page" @endif
        class="stocktake-tab {{ $activeTab === 'drafts' ? 'is-active' : '' }}">
        Draf tersimpan
    </a>
</nav>
