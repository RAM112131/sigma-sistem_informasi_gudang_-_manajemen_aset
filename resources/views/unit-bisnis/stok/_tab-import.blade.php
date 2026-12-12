@php
    $importConfig = [
        'excelUrl' => route('unit-bisnis.stok.import-excel'),
        'analyzeUrl' => route('unit-bisnis.stok.import-analyze'),
        'processUrl' => route('unit-bisnis.stok.import-process'),
        'afterSaveUrl' => route('unit-bisnis.stok.index', ['tab' => 'stok_saat_ini']),
        'defaultDate' => now()->toDateString(),
        'initialRows' => [],
    ];
@endphp
@include('gudang.stok._form-import-stok-awal', [
    'importConfig' => $importConfig,
    'importPanelId' => 'unit-stock-panel-import',
    'importTabId' => 'unit-stock-tab-import',
    'importTemplateRoute' => 'unit-bisnis.stok.import-template',
    'importExcelAction' => route('unit-bisnis.stok.import-excel'),
    'importFileId' => 'unit-stock-excel',
    'importPageClass' => 'usi-page',
    'importPrefix' => 'usi',
    'importGridComponent' => 'unitStockPasteGrid',
])
