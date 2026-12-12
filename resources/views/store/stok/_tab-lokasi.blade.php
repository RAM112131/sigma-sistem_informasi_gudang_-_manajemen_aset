@include('gudang.stok._panel-lokasi-rak', [
    'panelId' => 'store-stock-panel-lokasi',
    'tabId' => 'store-stock-tab-lokasi',
    'titleId' => 'store-rack-title',
    'unitLabel' => $activeUnit?->nama ?? 'Gudang Store',
    'canManage' => $canCreateStoreStok,
    'ui' => 'store',
    'routes' => [
        'update' => 'store.lokasi.update',
        'toggle' => 'store.lokasi.toggle',
        'destroy' => 'store.lokasi.destroy',
    ],
])
