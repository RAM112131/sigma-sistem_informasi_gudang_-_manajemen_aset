@php($activeTab = $activeTab ?? 'input')

<nav class="sigma-tabs" aria-label="Navigasi stok opname">
    <a class="sigma-tab {{ $activeTab === 'input' ? 'is-active' : '' }}"
        href="{{ route('unit-bisnis.admin-gu.stok-opname.index') }}"
        @if ($activeTab === 'input') aria-current="page" @endif>Sesi & input fisik</a>
    <a class="sigma-tab {{ $activeTab === 'drafts' ? 'is-active' : '' }}"
        href="{{ route('unit-bisnis.admin-gu.stok-opname.drafts') }}"
        @if ($activeTab === 'drafts') aria-current="page" @endif>Draf</a>
    <a class="sigma-tab {{ $activeTab === 'review' ? 'is-active' : '' }}"
        href="{{ route('unit-bisnis.admin-gu.stok-opname.review') }}"
        @if ($activeTab === 'review') aria-current="page" @endif>Pengajuan & keputusan</a>
    @can('opname.adjust.approve')
        <a class="sigma-tab {{ $activeTab === 'adjustments' ? 'is-active' : '' }}"
            href="{{ route('unit-bisnis.admin-gu.stok-opname.adjustments') }}"
            @if ($activeTab === 'adjustments') aria-current="page" @endif>Riwayat penyesuaian</a>
    @endcan
</nav>
