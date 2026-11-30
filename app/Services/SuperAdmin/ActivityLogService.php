<?php

declare(strict_types=1);

namespace App\Services\SuperAdmin;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

final readonly class ActivityLogService
{
    /**
     * @param  array<string, mixed>  $before
     * @param  array<string, mixed>  $after
     */
    public function recordAccessChange(
        User $actor,
        string $action,
        Model $subject,
        array $before,
        array $after,
        ?string $ipAddress,
        ?string $userAgent,
        string $description,
    ): void {
        AuditLog::query()->create([
            'causer_type' => User::class,
            'causer_id' => $actor->getKey(),
            'action' => $action,
            'subject_type' => $subject::class,
            'subject_id' => $subject->getKey(),
            'description' => $description,
            'ip_address' => $ipAddress,
            'user_agent' => $userAgent,
            'changes' => ['sebelum' => $before, 'sesudah' => $after],
        ]);
    }

    /**
     * @param  array{date_from?: string|null, date_to?: string|null, action?: string|null, search?: string|null}  $filters
     * @return array{logs: LengthAwarePaginator, actions: Collection<int, string>}
     */
    public function getListingData(array $filters): array
    {
        $actions = AuditLog::query()
            ->whereNotNull('action')
            ->select('action')
            ->distinct()
            ->orderBy('action')
            ->limit(100)
            ->pluck('action');

        return [
            'logs' => $this->filteredLogs($filters)
                ->with('causer')
                ->orderByDesc('created_at')
                ->orderByDesc('id')
                ->paginate(20)
                ->withQueryString(),
            'actions' => $actions,
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return Builder<AuditLog>
     */
    private function filteredLogs(array $filters): Builder
    {
        $query = AuditLog::query()->select([
            'id',
            'causer_type',
            'causer_id',
            'action',
            'subject_type',
            'subject_id',
            'description',
            'ip_address',
            'created_at',
            'changes',
        ]);

        if (($filters['date_from'] ?? null) !== null) {
            $query->where('created_at', '>=', $filters['date_from'].' 00:00:00');
        }

        if (($filters['date_to'] ?? null) !== null) {
            $query->where('created_at', '<', Carbon::parse($filters['date_to'])->addDay()->startOfDay());
        }

        if (($filters['action'] ?? '') !== '') {
            $query->where('action', $filters['action']);
        }

        $search = trim((string) ($filters['search'] ?? ''));
        if ($search !== '') {
            $pattern = '%'.$search.'%';
            $query->where(static function (Builder $matching) use ($pattern): void {
                $matching->where('description', 'like', $pattern)
                    ->orWhere('action', 'like', $pattern)
                    ->orWhere('subject_type', 'like', $pattern)
                    ->orWhereHasMorph('causer', [User::class], static function (Builder $causer) use ($pattern): void {
                        $causer->where('name', 'like', $pattern)
                            ->orWhere('username', 'like', $pattern);
                    });
            });
        }

        return $query;
    }
}
