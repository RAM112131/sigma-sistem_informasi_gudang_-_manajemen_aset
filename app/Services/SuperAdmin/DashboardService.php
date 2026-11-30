<?php

declare(strict_types=1);

namespace App\Services\SuperAdmin;

use App\Models\AuditLog;
use App\Models\User;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

final readonly class DashboardService
{
    /**
     * @return array{total_users: int, active_users: int, total_roles: int, total_permissions: int, activity_today: int}
     */
    public function summary(): array
    {
        return [
            'total_users' => User::query()->count(),
            'active_users' => User::query()->where('is_aktif', true)->count(),
            'total_roles' => Role::query()->where('guard_name', 'web')->count(),
            'total_permissions' => Permission::query()->where('guard_name', 'web')->count(),
            'activity_today' => AuditLog::query()
                ->where('created_at', '>=', now()->startOfDay())
                ->count(),
        ];
    }
}
