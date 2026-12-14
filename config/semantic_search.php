<?php

declare(strict_types=1);

use App\Models\AuditLog;
use App\Models\Barang;
use App\Models\DivisiPeminta;
use App\Models\KategoriBarang;
use App\Models\Penerimaan;
use App\Models\Pengeluaran;
use App\Models\PermintaanBarang;
use App\Models\Satuan;
use App\Models\Supplier;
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
    | Single source of truth for semantic vector search, unified text search,
    | live suggestions, and artisan reindexing across all modules.
    */
    'targets' => [
        'users' => [
            'mode' => 'vector',
            'model' => User::class,
            'columns' => ['name', 'username'],
            'relations' => [
                'roles' => ['name'],
            ],
            'eager' => ['roles'],
        ],
        'unit_bisnis' => [
            'mode' => 'vector',
            'model' => UnitBisnis::class,
            'columns' => ['nama', 'alamat'],
            'relations' => [],
            'eager' => [],
        ],
        'barangs' => [
            'mode' => 'vector',
            'model' => Barang::class,
            'columns' => ['kode', 'nama', 'deskripsi'],
            'relations' => [
                'kategori' => ['nama'],
                'satuan' => ['nama'],
            ],
            'eager' => ['kategori', 'satuan'],
        ],
        'penerimaans' => [
            'mode' => 'vector',
            'model' => Penerimaan::class,
            'columns' => ['nomor_penerimaan', 'sumber_penerimaan', 'catatan'],
            'relations' => [
                'supplier' => ['nama'],
                'details.barang' => ['nama', 'kode'],
            ],
            'eager' => ['supplier', 'details.barang.kategori'],
        ],
        'audit_logs' => [
            'mode' => 'vector',
            'model' => AuditLog::class,
            'columns' => ['action', 'description', 'ip_address'],
            'relations' => [],
            'eager' => ['causer'],
        ],
        'kategori_barangs' => [
            'mode' => 'text',
            'model' => KategoriBarang::class,
            'columns' => ['nama', 'deskripsi'],
            'relations' => [],
            'eager' => [],
        ],
        'satuans' => [
            'mode' => 'text',
            'model' => Satuan::class,
            'columns' => ['kode', 'nama'],
            'relations' => [],
            'eager' => [],
        ],
        'suppliers' => [
            'mode' => 'text',
            'model' => Supplier::class,
            'columns' => ['kode', 'nama', 'kontak', 'telepon'],
            'relations' => [],
            'eager' => [],
        ],
        'divisi_pemintas' => [
            'mode' => 'text',
            'model' => DivisiPeminta::class,
            'columns' => ['nama', 'kode'],
            'relations' => [],
            'eager' => [],
        ],
        'permintaan_barangs' => [
            'mode' => 'text',
            'model' => PermintaanBarang::class,
            'columns' => ['nomor_permintaan'],
            'relations' => [
                'peminta' => ['name'],
                'details.barang' => ['nama', 'kode'],
            ],
            'eager' => [],
        ],
        'pengeluarans' => [
            'mode' => 'text',
            'model' => Pengeluaran::class,
            'columns' => ['nomor_pengeluaran', 'nomor_bukti_asal', 'catatan'],
            'relations' => [],
            'eager' => [],
        ],
    ],
];
