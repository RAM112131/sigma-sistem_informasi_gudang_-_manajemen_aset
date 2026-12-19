<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

return new class extends Migration
{
    private const string INDEX_NAME = 'barangs_scope_active_deleted_name_idx';

    public function up(): void
    {
        if (! Schema::hasColumn('barangs', 'scope')) {
            return;
        }

        $this->ensureNoBlockingAnomalies();

        if (Schema::hasIndex('barangs', self::INDEX_NAME)) {
            Schema::table('barangs', function (Blueprint $table): void {
                $table->dropIndex(self::INDEX_NAME);
            });
        }

        Schema::table('barangs', function (Blueprint $table): void {
            $table->dropColumn('scope');
        });
    }

    public function down(): void
    {
        if (! Schema::hasColumn('barangs', 'scope')) {
            Schema::table('barangs', function (Blueprint $table): void {
                $table->string('scope', 32)->default('store')->after('id');
            });
        }

        if (! Schema::hasIndex('barangs', self::INDEX_NAME)) {
            Schema::table('barangs', function (Blueprint $table): void {
                $table->index(['scope', 'is_aktif', 'deleted_at', 'nama'], self::INDEX_NAME);
            });
        }
    }

    private function ensureNoBlockingAnomalies(): void
    {
        $units = DB::table('unit_bisnis')
            ->whereNull('deleted_at')
            ->get(['id', 'nama', 'is_aktif']);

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

        $barangs = DB::table('barangs')
            ->whereNull('deleted_at')
            ->get(['id', 'scope', 'kode', 'nama']);

        $stoks = DB::table('stoks')
            ->get(['id', 'unit_bisnis_id', 'barang_id', 'qty', 'is_aktif']);

        $activeUnitAccessByBarang = $stoks
            ->filter(static fn (object $stok): bool => (bool) $stok->is_aktif
                && in_array((int) $stok->unit_bisnis_id, $activeUnitIds, true))
            ->groupBy('barang_id');

        $legacyScopeWithoutAccess = 0;
        foreach ($barangs as $barang) {
            $unitIds = $activeUnitAccessByBarang->get($barang->id, collect())
                ->pluck('unit_bisnis_id')
                ->map(static fn (mixed $id): int => (int) $id)
                ->all();

            if ($barang->scope === 'store' && array_intersect($unitIds, $storeUnitIds) === []) {
                $legacyScopeWithoutAccess++;
            }

            if ($barang->scope === 'unit_bisnis' && array_intersect($unitIds, $nonStoreUnitIds) === []) {
                $legacyScopeWithoutAccess++;
            }
        }

        $inactiveStokWithBalance = $stoks
            ->filter(static fn (object $stok): bool => ! (bool) $stok->is_aktif
                && (float) $stok->qty !== 0.0)
            ->count();

        $duplicateCodes = $barangs
            ->groupBy(static fn (object $barang): string => mb_strtoupper(trim((string) $barang->kode)))
            ->filter(static fn ($group): bool => $group->count() > 1 && trim((string) $group->first()->kode) !== '')
            ->count();

        $duplicateNames = $barangs
            ->groupBy(static fn (object $barang): string => mb_strtolower(trim((string) $barang->nama)))
            ->filter(static fn ($group): bool => $group->count() > 1 && trim((string) $group->first()->nama) !== '')
            ->count();

        $anomalies = [
            'legacy_scope_without_active_unit_access' => $legacyScopeWithoutAccess,
            'inactive_stok_with_balance' => $inactiveStokWithBalance,
            'duplicate_codes' => $duplicateCodes,
            'duplicate_names' => $duplicateNames,
        ];

        if (array_sum($anomalies) === 0) {
            return;
        }

        $details = collect($anomalies)
            ->filter(static fn (int $count): bool => $count > 0)
            ->map(static fn (int $count, string $key): string => "{$key}={$count}")
            ->implode(', ');

        throw new RuntimeException(
            "Drop kolom barangs.scope dibatalkan karena masih ada anomali data ({$details}). "
            .'Jalankan `php artisan master-data:audit-global-barang --json`, bersihkan data, lalu jalankan migrasi ulang.',
        );
    }
};
