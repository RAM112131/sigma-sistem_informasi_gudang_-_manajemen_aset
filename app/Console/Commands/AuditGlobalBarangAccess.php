<?php

declare(strict_types=1);

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

final class AuditGlobalBarangAccess extends Command
{
    protected $signature = 'master-data:audit-global-barang {--json : Tampilkan hasil dalam format JSON}';

    protected $description = 'Periksa anomali migrasi master barang global: scope lama (jika masih ada) tanpa akses stok aktif, stok nonaktif bersaldo, dan duplikasi identitas.';

    public function handle(): int
    {
        $units = DB::table('unit_bisnis')
            ->whereNull('deleted_at')
            ->get(['id', 'nama', 'is_aktif']);

        $unitById = $units->keyBy('id');
        $activeUnitIds = $units
            ->where('is_aktif', true)
            ->pluck('id')
            ->map(static fn (mixed $id): int => (int) $id)
            ->all();

        $storeUnitIds = $units
            ->filter(static fn (object $unit): bool => $unit->is_aktif
                && str_contains(mb_strtolower((string) $unit->nama), 'store'))
            ->pluck('id')
            ->map(static fn (mixed $id): int => (int) $id)
            ->all();
        $nonStoreUnitIds = array_values(array_diff($activeUnitIds, $storeUnitIds));

        $hasLegacyScope = Schema::hasColumn('barangs', 'scope');
        $barangColumns = ['id', 'kode', 'nama', 'is_aktif'];
        if ($hasLegacyScope) {
            $barangColumns[] = 'scope';
        }

        $barangs = DB::table('barangs')
            ->whereNull('deleted_at')
            ->get($barangColumns);

        $stoks = DB::table('stoks')
            ->get(['id', 'unit_bisnis_id', 'barang_id', 'qty', 'is_aktif']);

        $activeUnitAccessByBarang = $stoks
            ->filter(static fn (object $stok): bool => (bool) $stok->is_aktif
                && in_array((int) $stok->unit_bisnis_id, $activeUnitIds, true))
            ->groupBy('barang_id');

        $legacyStoreWithoutAccess = [];
        $legacyUnitWithoutAccess = [];
        $unregisteredBarangs = [];

        foreach ($barangs as $barang) {
            $unitIds = $activeUnitAccessByBarang->get($barang->id, collect())
                ->pluck('unit_bisnis_id')
                ->map(static fn (mixed $id): int => (int) $id)
                ->unique()
                ->values()
                ->all();

            if ($unitIds === []) {
                $unregisteredBarangs[] = [
                    'id' => (int) $barang->id,
                    'kode' => $barang->kode,
                    'nama' => $barang->nama,
                    'scope' => $hasLegacyScope ? ($barang->scope ?? null) : null,
                    'is_aktif' => (bool) $barang->is_aktif,
                ];
            }

            if ($hasLegacyScope && ($barang->scope ?? null) === 'store' && array_intersect($unitIds, $storeUnitIds) === []) {
                $legacyStoreWithoutAccess[] = [
                    'id' => (int) $barang->id,
                    'kode' => $barang->kode,
                    'nama' => $barang->nama,
                ];
            }

            if ($hasLegacyScope && ($barang->scope ?? null) === 'unit_bisnis' && array_intersect($unitIds, $nonStoreUnitIds) === []) {
                $legacyUnitWithoutAccess[] = [
                    'id' => (int) $barang->id,
                    'kode' => $barang->kode,
                    'nama' => $barang->nama,
                ];
            }
        }

        $inactiveStokWithBalance = $stoks
            ->filter(static fn (object $stok): bool => ! (bool) $stok->is_aktif
                && (float) $stok->qty !== 0.0)
            ->map(static function (object $stok) use ($unitById): array {
                $unit = $unitById->get($stok->unit_bisnis_id);

                return [
                    'id' => (int) $stok->id,
                    'unit_bisnis_id' => (int) $stok->unit_bisnis_id,
                    'unit_nama' => $unit?->nama,
                    'barang_id' => (int) $stok->barang_id,
                    'qty' => (string) $stok->qty,
                ];
            })
            ->values()
            ->all();

        $duplicateCodes = $barangs
            ->groupBy(static fn (object $barang): string => mb_strtoupper(trim((string) $barang->kode)))
            ->filter(static fn ($group): bool => $group->count() > 1 && $group->first()->kode !== '')
            ->map(static fn ($group): array => $group
                ->map(static fn (object $barang): array => [
                    'id' => (int) $barang->id,
                    'kode' => $barang->kode,
                    'nama' => $barang->nama,
                ])
                ->values()
                ->all())
            ->values()
            ->all();

        $duplicateNames = $barangs
            ->groupBy(static fn (object $barang): string => mb_strtolower(trim((string) $barang->nama)))
            ->filter(static fn ($group): bool => $group->count() > 1)
            ->map(static fn ($group): array => $group
                ->map(static fn (object $barang): array => [
                    'id' => (int) $barang->id,
                    'kode' => $barang->kode,
                    'nama' => $barang->nama,
                ])
                ->values()
                ->all())
            ->values()
            ->all();

        $report = [
            'summary' => [
                'barangs_checked' => $barangs->count(),
                'stoks_checked' => $stoks->count(),
                'legacy_store_scope_without_store_access' => count($legacyStoreWithoutAccess),
                'legacy_unit_scope_without_unit_access' => count($legacyUnitWithoutAccess),
                'inactive_stok_with_balance' => count($inactiveStokWithBalance),
                'duplicate_codes' => count($duplicateCodes),
                'duplicate_names' => count($duplicateNames),
                'unregistered_barangs' => count($unregisteredBarangs),
            ],
            'anomalies' => [
                'legacy_store_scope_without_store_access' => $legacyStoreWithoutAccess,
                'legacy_unit_scope_without_unit_access' => $legacyUnitWithoutAccess,
                'inactive_stok_with_balance' => $inactiveStokWithBalance,
                'duplicate_codes' => $duplicateCodes,
                'duplicate_names' => $duplicateNames,
            ],
            'informational' => [
                'unregistered_barangs' => $unregisteredBarangs,
            ],
        ];

        if ($this->option('json')) {
            $this->line((string) json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));

            return $this->hasAnomalies($report['summary']) ? self::FAILURE : self::SUCCESS;
        }

        $this->info('Audit master barang global selesai.');
        $this->table(['Pemeriksaan', 'Jumlah'], [
            ['Master barang diperiksa', $report['summary']['barangs_checked']],
            ['Baris stok diperiksa', $report['summary']['stoks_checked']],
            ['Scope store tanpa akses stok Store aktif', $report['summary']['legacy_store_scope_without_store_access']],
            ['Scope unit_bisnis tanpa akses stok unit aktif', $report['summary']['legacy_unit_scope_without_unit_access']],
            ['Stok nonaktif dengan qty != 0', $report['summary']['inactive_stok_with_balance']],
            ['Duplikat kode (case-insensitive)', $report['summary']['duplicate_codes']],
            ['Duplikat nama (case-insensitive)', $report['summary']['duplicate_names']],
            ['Barang tanpa akses unit aktif (info)', $report['summary']['unregistered_barangs']],
        ]);

        foreach ([
            'legacy_store_scope_without_store_access' => 'Scope store tanpa akses stok Store aktif',
            'legacy_unit_scope_without_unit_access' => 'Scope unit_bisnis tanpa akses stok unit aktif',
            'inactive_stok_with_balance' => 'Stok nonaktif dengan qty != 0',
            'duplicate_codes' => 'Duplikat kode',
            'duplicate_names' => 'Duplikat nama',
        ] as $key => $label) {
            $items = $report['anomalies'][$key];
            if ($items === []) {
                continue;
            }

            $this->warn("{$label}:");
            foreach ($items as $item) {
                if (isset($item['unit_bisnis_id'])) {
                    $this->line("  - stok #{$item['id']} unit {$item['unit_nama']} barang #{$item['barang_id']} qty {$item['qty']}");
                } elseif (isset($item[0])) {
                    $this->line('  - '.collect($item)
                        ->map(static fn (array $row): string => "#{$row['id']} {$row['kode']} ({$row['nama']})")
                        ->implode('; '));
                } else {
                    $this->line("  - #{$item['id']} {$item['kode']} ({$item['nama']})");
                }
            }
        }

        return $this->hasAnomalies($report['summary']) ? self::FAILURE : self::SUCCESS;
    }

    private function hasAnomalies(array $summary): bool
    {
        foreach ([
            'legacy_store_scope_without_store_access',
            'legacy_unit_scope_without_unit_access',
            'inactive_stok_with_balance',
            'duplicate_codes',
            'duplicate_names',
        ] as $key) {
            if (($summary[$key] ?? 0) > 0) {
                return true;
            }
        }

        return false;
    }
}
