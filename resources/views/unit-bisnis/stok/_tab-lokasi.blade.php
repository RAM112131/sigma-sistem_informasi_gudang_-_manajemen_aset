@include('gudang.stok._panel-lokasi-rak', [
    'panelId' => 'unit-stock-panel-lokasi',
    'tabId' => 'unit-stock-tab-lokasi',
    'titleId' => 'unit-rack-title',
    'unitLabel' => $activeUnit?->nama ?? 'Gudang Unit',
    'canManage' => $canManageLokasi ?? false,
    'ui' => 'unit',
    'routes' => [
        'update' => 'unit-bisnis.lokasi.update',
        'toggle' => 'unit-bisnis.lokasi.toggle',
        'destroy' => 'unit-bisnis.lokasi.destroy',
    ],
])
