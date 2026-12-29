@php($activeTab = $activeTab ?? 'input')

<nav class="stocktake-tabs" aria-label="Navigasi stok opname">
    <a class="btn {{ $activeTab === 'input' ? 'btn-primary' : 'btn-outline' }}"
        href="{{ route('unit-bisnis.admin-gu.stok-opname.index') }}"
        @if ($activeTab === 'input') aria-current="page" @endif>Input Fisik</a>
    <a class="btn {{ $activeTab === 'drafts' ? 'btn-primary' : 'btn-outline' }}"
        href="{{ route('unit-bisnis.admin-gu.stok-opname.drafts') }}"
        @if ($activeTab === 'drafts') aria-current="page" @endif>Draf</a>
    <a class="btn {{ $activeTab === 'review' ? 'btn-primary' : 'btn-outline' }}"
        href="{{ route('unit-bisnis.admin-gu.stok-opname.review') }}"
        @if ($activeTab === 'review') aria-current="page" @endif>Pengajuan</a>
</nav>
