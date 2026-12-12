@php
    $importConfig = [
        'excelUrl' => route('store.stok.import-excel'),
        'analyzeUrl' => route('store.stok.import-analyze'),
        'processUrl' => route('store.stok.import-process'),
        'afterSaveUrl' => route('store.stok.index', ['tab' => 'stok_saat_ini']),
        'defaultDate' => now()->toDateString(),
        'initialRows' => [],
    ];
@endphp
@include('gudang.stok._form-import-stok-awal', [
    'importConfig' => $importConfig,
    'importPanelId' => 'store-stock-panel-import',
    'importTabId' => 'store-stock-tab-import',
    'importTemplateRoute' => 'store.stok.import-template',
    'importExcelAction' => route('store.stok.import-excel'),
    'importFileId' => 'store-stock-excel',
    'importPageClass' => 'ssi-page',
    'importPrefix' => 'ssi',
    'importGridComponent' => 'storeStockPasteGrid',
])
