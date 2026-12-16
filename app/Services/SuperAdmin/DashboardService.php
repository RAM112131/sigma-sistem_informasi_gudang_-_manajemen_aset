<?php

declare(strict_types=1);

namespace App\Services\SuperAdmin;

use App\Models\AuditLog;
use App\Models\Penerimaan;
use App\Models\Pengeluaran;
use App\Models\Stok;
use App\Models\UnitBisnis;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

final readonly class DashboardService
{
    private const int METRICS_CACHE_TTL_SECONDS = 60;

    public function dashboard(): array
    {
        $metrics = Cache::remember(
            'super_admin.dashboard.metrics.v1',
            self::METRICS_CACHE_TTL_SECONDS,
            fn (): array => $this->computeAggregatedMetrics()
        );

        return [
            ...$metrics,
            'recent_activity' => AuditLog::query()
                ->with('causer:id,name,username')
                ->orderByDesc('created_at')
                ->orderByDesc('id')
                ->limit(8)
                ->get(['id', 'causer_type', 'causer_id', 'action', 'description', 'created_at']),
            'recent_users' => User::query()
                ->with('roles:id,name')
                ->orderByDesc('created_at')
                ->orderByDesc('id')
                ->limit(5)
                ->get(['id', 'name', 'username', 'is_aktif', 'created_at']),
        ];
    }

    private function computeAggregatedMetrics(): array
    {
        $today = now()->startOfDay();
        $activityByDay = $this->activityByDay($today);
        $transactionsByDay = $this->transactionsByDay($today);
        $inventoryByUnit = $this->inventoryByUnit();

        $stockSummary = Stok::query()
            ->where('is_aktif', true)
            ->toBase()
            ->selectRaw('COUNT(*) as total_stock_items')
            ->selectRaw('COALESCE(SUM(nilai_persediaan), 0) as total_stock_value')
            ->selectRaw('COUNT(CASE WHEN minimum_stok > 0 AND qty <= minimum_stok THEN 1 END) as low_stock_items')
            ->first();

        $roleDistribution = Role::query()
            ->where('guard_name', 'web')
            ->withCount('users')
            ->orderByDesc('users_count')
            ->orderBy('name')
            ->limit(6)
            ->get(['id', 'name']);

        $totalTransactions7Days = array_sum($transactionsByDay['penerimaan'])
            + array_sum($transactionsByDay['pengeluaran']);

        $activityToday = (int) (collect($activityByDay)->last()['total'] ?? 0);

        return [
            'summary' => [
                'active_users' => User::query()->where('is_aktif', true)->count(),
                'active_units' => UnitBisnis::query()->where('is_aktif', true)->count(),
                'total_roles' => Role::query()->where('guard_name', 'web')->count(),
                'total_permissions' => Permission::query()->where('guard_name', 'web')->count(),
                'activity_today' => $activityToday,
                'total_stock_items' => (int) ($stockSummary->total_stock_items ?? 0),
                'total_stock_value' => (float) ($stockSummary->total_stock_value ?? 0),
                'low_stock_items' => (int) ($stockSummary->low_stock_items ?? 0),
                'transactions_7_days' => $totalTransactions7Days,
            ],
            'charts' => [
                'transactions' => $transactionsByDay,
                'inventory_by_unit' => [
                    'labels' => array_column($inventoryByUnit, 'nama'),
                    'values' => array_column($inventoryByUnit, 'total_nilai'),
                    'skus' => array_column($inventoryByUnit, 'total_sku'),
                    'has_data' => count($inventoryByUnit) > 0,
                ],
                'activity' => [
                    'labels' => array_column($activityByDay, 'label'),
                    'values' => array_column($activityByDay, 'total'),
                    'has_data' => array_sum(array_column($activityByDay, 'total')) > 0,
                ],
                'roles' => [
                    'labels' => $roleDistribution->pluck('name')->values()->all(),
                    'values' => $roleDistribution->pluck('users_count')->map(static fn ($count): int => (int) $count)->values()->all(),
                    'has_data' => $roleDistribution->sum('users_count') > 0,
                ],
            ],
        ];
    }

    private function activityByDay(Carbon $today): array
    {
        $start = $today->copy()->subDays(6);
        $counts = AuditLog::query()
            ->toBase()
            ->whereBetween('created_at', [$start, $today->copy()->endOfDay()])
            ->selectRaw('DATE(created_at) as activity_date, COUNT(*) as total')
            ->groupByRaw('DATE(created_at)')
            ->pluck('total', 'activity_date');

        return collect(range(0, 6))
            ->map(static function (int $daysAgo) use ($today, $counts): array {
                $date = $today->copy()->subDays(6 - $daysAgo);
                $key = $date->toDateString();

                return [
                    'label' => $date->isToday() ? 'Hari ini' : $date->format('d M'),
                    'date' => $key,
                    'total' => (int) $counts->get($key, 0),
                ];
            })
            ->all();
    }

    private function transactionsByDay(Carbon $today): array
    {
        $startDate = $today->copy()->subDays(6)->toDateString();
        $endDate = $today->toDateString();

        $penerimaanCounts = Penerimaan::query()
            ->toBase()
            ->whereBetween('tanggal_penerimaan', [$startDate, $endDate])
            ->selectRaw('DATE(tanggal_penerimaan) as trx_date, COUNT(*) as total')
            ->groupByRaw('DATE(tanggal_penerimaan)')
            ->pluck('total', 'trx_date');

        $pengeluaranCounts = Pengeluaran::query()
            ->toBase()
            ->whereBetween('tanggal_pengeluaran', [$startDate, $endDate])
            ->selectRaw('DATE(tanggal_pengeluaran) as trx_date, COUNT(*) as total')
            ->groupByRaw('DATE(tanggal_pengeluaran)')
            ->pluck('total', 'trx_date');

        $labels = [];
        $penerimaan = [];
        $pengeluaran = [];

        foreach (range(0, 6) as $daysAgo) {
            $date = $today->copy()->subDays(6 - $daysAgo);
            $key = $date->toDateString();
            $labels[] = $date->isToday() ? 'Hari ini' : $date->format('d M');
            $penerimaan[] = (int) $penerimaanCounts->get($key, 0);
            $pengeluaran[] = (int) $pengeluaranCounts->get($key, 0);
        }

        return [
            'labels' => $labels,
            'penerimaan' => $penerimaan,
            'pengeluaran' => $pengeluaran,
            'has_data' => (array_sum($penerimaan) + array_sum($pengeluaran)) > 0,
        ];
    }

    private function inventoryByUnit(): array
    {
        return UnitBisnis::query()
            ->toBase()
            ->leftJoin('stoks', static function ($join): void {
                $join->on('stoks.unit_bisnis_id', '=', 'unit_bisnis.id')
                    ->where('stoks.is_aktif', true);
            })
            ->whereNull('unit_bisnis.deleted_at')
            ->where('unit_bisnis.is_aktif', true)
            ->groupBy('unit_bisnis.id', 'unit_bisnis.kode', 'unit_bisnis.nama')
            ->orderBy('unit_bisnis.nama')
            ->select([
                'unit_bisnis.id',
                'unit_bisnis.kode',
                'unit_bisnis.nama',
            ])
            ->selectRaw('COUNT(stoks.id) as total_sku')
            ->selectRaw('COALESCE(SUM(stoks.nilai_persediaan), 0) as total_nilai')
            ->get()
            ->map(static fn (object $row): array => [
                'id' => (int) $row->id,
                'kode' => (string) $row->kode,
                'nama' => (string) $row->nama,
                'total_sku' => (int) $row->total_sku,
                'total_nilai' => round((float) $row->total_nilai, 2),
            ])
            ->all();
    }
}
