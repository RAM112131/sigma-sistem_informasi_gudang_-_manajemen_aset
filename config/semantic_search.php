<?php

declare(strict_types=1);

use App\Models\AuditLog;
use App\Models\Barang;
use App\Models\MasterBarang;
use App\Models\PenerimaanBarangStore;
use App\Models\UnitBisnis;
use App\Models\User;

return [
    'provider' => env('AI_EMBEDDINGS_PROVIDER', 'openai'),
    'model' => env('AI_EMBEDDINGS_MODEL', 'text-embedding-3-small'),
    'dimensions' => (int) env('AI_EMBEDDINGS_DIMENSIONS', 1536),
    'timeout' => (int) env('AI_EMBEDDINGS_TIMEOUT', 5),
    'cache_ttl' => (int) env('AI_EMBEDDINGS_CACHE_TTL', 86400),
    'distance_threshold' => (float) env('AI_EMBEDDINGS_DISTANCE_THRESHOLD', 0.65),

    /*
    |--------------------------------------------------------------------------
    | Registered Search Targets
    |--------------------------------------------------------------------------
    | Single source of truth for semantic vector search, text fallback,
    | live suggestions, and artisan reindexing across all modules.
    */
    'targets' => [
        'users' => [
            'model' => User::class,
            'columns' => ['name', 'username'],
            'relations' => [
                'roles' => ['name'],
            ],
            'eager' => ['roles'],
        ],
        'unit_bisnis' => [
            'model' => UnitBisnis::class,
            'columns' => ['nama', 'alamat'],
            'relations' => [],
            'eager' => [],
        ],
        'barangs' => [
            'model' => Barang::class,
            'columns' => ['kode', 'nama', 'deskripsi'],
            'relations' => [
                'kategori' => ['nama'],
                'satuan' => ['nama'],
            ],
            'eager' => ['kategori', 'satuan'],
        ],
        'master_barangs' => [
            'model' => MasterBarang::class,
            'columns' => ['kode', 'nama', 'deskripsi'],
            'relations' => [
                'kategori' => ['nama'],
                'satuan' => ['nama'],
            ],
            'eager' => ['kategori', 'satuan'],
        ],
        'penerimaan_barang_stores' => [
            'model' => PenerimaanBarangStore::class,
            'columns' => ['nomor_penerimaan', 'sumber_supplier', 'catatan', 'catatan_rekap'],
            'relations' => [
                'details.barang' => ['nama', 'kode'],
            ],
            'eager' => ['details.barang.kategori', 'details.satuan'],
        ],
        'audit_logs' => [
            'model' => AuditLog::class,
            'columns' => ['action', 'description', 'ip_address'],
            'relations' => [],
            'eager' => ['causer'],
        ],
    ],
];
