@php
    $activeTab = ($tab ?? request()->query('tab', 'langsung')) === 'histori' ? 'histori' : 'langsung';
@endphp

<div class="expense-tabs expense-history-tabs" role="tablist" aria-label="Menu pengeluaran Store">
    @if ($canCreatePengeluaran ?? false)
        <a href="{{ route('store.pengeluaran.index', ['tab' => 'langsung']) }}"
            class="btn {{ $activeTab === 'langsung' ? 'btn-primary' : 'btn-outline' }}" role="tab"
            aria-selected="{{ $activeTab === 'langsung' ? 'true' : 'false' }}">
            <span aria-hidden="true">➜</span> Buat Pengeluaran
        </a>
    @endif

    <a href="{{ route('store.pengeluaran.index', ['tab' => 'histori']) }}"
        class="btn {{ $activeTab === 'histori' ? 'btn-primary' : 'btn-outline' }}" role="tab"
        aria-selected="{{ $activeTab === 'histori' ? 'true' : 'false' }}">
        <span aria-hidden="true">🕒</span> Histori
    </a>
</div>
