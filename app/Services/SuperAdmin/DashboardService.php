<?php

declare(strict_types=1);

namespace App\Services\SuperAdmin;

use App\Models\AuditLog;
use App\Models\UnitBisnis;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

final readonly class DashboardService
{
    public function dashboard(User $user): array
    {
        $today = now()->startOfDay();
        $activityByDay = $this->activityByDay($today);
        $activityTotal = array_sum(array_column($activityByDay, 'total'));

        $canReadActivity = $user->can('admin.activity-log.read');
        $canReadRoles = $user->can('admin.roles.read');
        $canReadUsers = $user->can('admin.users.read');

        $actionDistribution = $canReadActivity ? $this->actionDistribution($today) : [];
        $topActiveUsers = $canReadActivity ? $this->topActiveUsers($today) : [];
        $roleDistribution = $canReadRoles ? $this->roleDistribution() : collect();

        return [
            'summary' => [
                'active_users' => User::query()->where('is_aktif', true)->count(),
                'total_users' => User::query()->count(),
                'active_units' => UnitBisnis::query()->where('is_aktif', true)->count(),
                'total_units' => UnitBisnis::query()->count(),
                'total_roles' => Role::query()->where('guard_name', 'web')->count(),
                'total_permissions' => Permission::query()->where('guard_name', 'web')->count(),
                'activity_today' => (int) (collect($activityByDay)->last()['total'] ?? 0),
                'activity_7_days' => $activityTotal,
            ],
            'charts' => [
                'activity' => [
                    'labels' => $canReadActivity ? array_column($activityByDay, 'label') : [],
                    'values' => $canReadActivity ? array_column($activityByDay, 'total') : [],
                    'has_data' => $canReadActivity && $activityTotal > 0,
                ],
                'actions' => [
                    'labels' => array_column($actionDistribution, 'label'),
                    'values' => array_column($actionDistribution, 'total'),
                    'has_data' => $actionDistribution !== [],
                ],
                'roles' => [
                    'labels' => $roleDistribution->pluck('name')->values()->all(),
                    'values' => $roleDistribution
                        ->pluck('users_count')
                        ->map(static fn ($count): int => (int) $count)
                        ->values()
                        ->all(),
                    'has_data' => $roleDistribution->sum('users_count') > 0,
                ],
                'top_users' => [
                    'labels' => array_column($topActiveUsers, 'name'),
                    'values' => array_column($topActiveUsers, 'total'),
                    'has_data' => $topActiveUsers !== [],
                ],
            ],
            'recent_activity' => $canReadActivity
                ? AuditLog::query()
                    ->with('causer:id,name,username')
                    ->orderByDesc('created_at')
                    ->orderByDesc('id')
                    ->limit(8)
                    ->get(['id', 'causer_type', 'causer_id', 'action', 'description', 'created_at'])
                : collect(),
            'recent_users' => $canReadUsers
                ? User::query()
                    ->with('roles:id,name')
                    ->orderByDesc('created_at')
                    ->orderByDesc('id')
                    ->limit(5)
                    ->get(['id', 'name', 'username', 'is_aktif', 'created_at'])
                : collect(),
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

    private function actionDistribution(Carbon $today): array
    {
        $start = $today->copy()->subDays(6);

        return AuditLog::query()
            ->toBase()
            ->whereBetween('created_at', [$start, $today->copy()->endOfDay()])
            ->selectRaw('action, COUNT(*) as total')
            ->groupBy('action')
            ->orderByDesc('total')
            ->orderBy('action')
            ->limit(6)
            ->get()
            ->map(static fn (object $row): array => [
                'label' => Str::headline(Str::lower(str_replace('_', ' ', (string) $row->action))),
                'total' => (int) $row->total,
            ])
            ->all();
    }

    private function topActiveUsers(Carbon $today): array
    {
        $start = $today->copy()->subDays(6);
        $counts = AuditLog::query()
            ->toBase()
            ->whereBetween('created_at', [$start, $today->copy()->endOfDay()])
            ->where('causer_type', User::class)
            ->whereNotNull('causer_id')
            ->selectRaw('causer_id, COUNT(*) as total')
            ->groupBy('causer_id')
            ->orderByDesc('total')
            ->orderBy('causer_id')
            ->limit(5)
            ->pluck('total', 'causer_id');

        if ($counts->isEmpty()) {
            return [];
        }

        /** @var Collection<int, string> $names */
        $names = User::withTrashed()
            ->whereIn('id', $counts->keys()->all())
            ->pluck('name', 'id');

        return $counts
            ->map(static fn ($total, $causerId): array => [
                'name' => (string) ($names->get($causerId) ?? 'Pengguna #'.$causerId),
                'total' => (int) $total,
            ])
            ->values()
            ->all();
    }

    private function roleDistribution(): Collection
    {
        return Role::query()
            ->where('guard_name', 'web')
            ->withCount('users')
            ->orderByDesc('users_count')
            ->orderBy('name')
            ->limit(6)
            ->get(['id', 'name']);
    }
}
