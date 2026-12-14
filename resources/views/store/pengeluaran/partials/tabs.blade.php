@php
    $activeTab = $tab ?? request()->query('tab', 'permintaan');
    $isCreateTab = in_array($activeTab, ['pemindahan', 'langsung'], true);
    $menungguCount = (int) ($countMenunggu ?? 0);
    $siapProsesCount = (int) ($countSiapProses ?? 0);
@endphp

<div class="expense-tabs expense-history-tabs" role="tablist" aria-label="Menu pengeluaran dan transfer Store">
    <a href="{{ route('store.pengeluaran.index', ['tab' => 'permintaan']) }}"
        class="btn {{ $activeTab === 'permintaan' ? 'btn-primary' : 'btn-outline' }}" role="tab"
        aria-selected="{{ $activeTab === 'permintaan' ? 'true' : 'false' }}">
        <span aria-hidden="true">▤</span> PO GU Masuk (SVP)
        @if ($menungguCount > 0)
            <span class="badge badge-warning"
                style="font-size:.7rem;padding:2px 6px;margin-left:4px;">{{ $menungguCount }}</span>
        @endif
    </a>

    @if ($canCreatePengeluaran ?? false)
        <a href="{{ route('store.pengeluaran.index', ['tab' => 'pemindahan']) }}"
            class="btn {{ $isCreateTab ? 'btn-primary' : 'btn-outline' }}" role="tab"
            aria-selected="{{ $isCreateTab ? 'true' : 'false' }}">
            <span aria-hidden="true">➜</span> Buat Transfer / Pengeluaran
            @if ($siapProsesCount > 0)
                <span class="badge badge-primary"
                    style="font-size:.7rem;padding:2px 6px;margin-left:4px;">{{ $siapProsesCount }}</span>
            @endif
        </a>
    @endif

    <a href="{{ route('store.pengeluaran.index', ['tab' => 'histori']) }}"
        class="btn {{ $activeTab === 'histori' ? 'btn-primary' : 'btn-outline' }}" role="tab"
        aria-selected="{{ $activeTab === 'histori' ? 'true' : 'false' }}">
        <span aria-hidden="true">🕒</span> Histori &amp; Surat Jalan
    </a>
</div>
