@php
    $activeTab = ($tab ?? request()->query('tab', 'langsung')) === 'histori' ? 'histori' : 'langsung';
@endphp

<nav class="expense-tabs {{ ($canCreatePengeluaran ?? false) ? '' : 'expense-tabs-single' }}" role="tablist"
    aria-label="Menu pengeluaran Store">
    @if ($canCreatePengeluaran ?? false)
        <a href="{{ route('store.pengeluaran.index', ['tab' => 'langsung']) }}"
            class="expense-tab {{ $activeTab === 'langsung' ? 'is-active' : '' }}" role="tab"
            aria-selected="{{ $activeTab === 'langsung' ? 'true' : 'false' }}">
            <svg viewBox="0 0 24 24" aria-hidden="true">
                <path d="M12 5v14M5 12h14" />
            </svg>
            <span>Form Pengeluaran Baru</span>
        </a>
    @endif

    <a href="{{ route('store.pengeluaran.index', ['tab' => 'histori']) }}"
        class="expense-tab {{ $activeTab === 'histori' ? 'is-active' : '' }}" role="tab"
        aria-selected="{{ $activeTab === 'histori' ? 'true' : 'false' }}">
        <svg viewBox="0 0 24 24" aria-hidden="true">
            <path d="M3 12a9 9 0 1 0 3-6.7M3 4v5h5M12 7v5l3 2" />
        </svg>
        <span>Riwayat Pengeluaran</span>
    </a>
</nav>
