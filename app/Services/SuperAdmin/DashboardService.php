<?php

declare(strict_types=1);

namespace App\Services\SuperAdmin;

use App\Models\AuditLog;
use App\Models\Gudang;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Carbon;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

final readonly class DashboardService
{
    /**
     * @return array{
     *     summary: array{total_users: int, active_users: int, total_roles: int, total_permissions: int, activity_today: int, total_warehouses: int, active_warehouses: int},
     *     activity_by_day: list<array{label: string, date: string, total: int}>,
     *     role_distribution: EloquentCollection<int, Role>,
     *     recent_activity: EloquentCollection<int, AuditLog>,
     *     recent_users: EloquentCollection<int, User>,
     *     warehouses: EloquentCollection<int, Gudang>
     * }
     */
    public function dashboard(): array
    {
        $today = now()->startOfDay();
        $activityByDay = $this->activityByDay($today);

        return [
            'summary' => [
                'total_users' => User::query()->count(),
                'active_users' => User::query()->where('is_aktif', true)->count(),
                'total_roles' => Role::query()->where('guard_name', 'web')->count(),
                'total_permissions' => Permission::query()->where('guard_name', 'web')->count(),
                'activity_today' => AuditLog::query()
                    ->where('created_at', '>=', $today)
                    ->count(),
                'total_warehouses' => Gudang::query()->count(),
                'active_warehouses' => Gudang::query()->where('is_aktif', true)->count(),
            ],
            'activity_by_day' => $activityByDay,
            'role_distribution' => Role::query()
                ->where('guard_name', 'web')
                ->withCount('users')
                ->orderByDesc('users_count')
                ->orderBy('name')
                ->limit(6)
                ->get(['id', 'name']),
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
            'warehouses' => Gudang::query()
                ->orderByDesc('is_aktif')
                ->orderBy('nama')
                ->limit(6)
                ->get(['id', 'kode', 'nama', 'jenis', 'is_aktif']),
        ];
    }

    /**
     * @return list<array{label: string, date: string, total: int}>
     */
    private function activityByDay(Carbon $today): array
    {
        $start = $today->copy()->subDays(6);
        $counts = AuditLog::query()
            ->whereBetween('created_at', [$start, $today->copy()->endOfDay()])
            ->selectRaw('DATE(created_at) as activity_date, COUNT(*) as total')
            ->groupByRaw('DATE(created_at)')
            ->pluck('total', 'activity_date');

        return collect(range(0, 6))
            ->map(static function (int $daysAgo) use ($today, $counts): array {
                $date = $today->copy()->subDays(6 - $daysAgo);

                return [
                    'label' => $date->isToday() ? 'Hari ini' : $date->format('d M'),
                    'date' => $date->toDateString(),
                    'total' => (int) $counts->get($date->toDateString(), 0),
                ];
            })
            ->all();
    }
}
