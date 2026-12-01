<?php

declare(strict_types=1);

namespace App\Services\SuperAdmin;

use App\Models\AuditLog;
use App\Models\Gudang;
use App\Models\User;
use App\Services\SemanticVectorSearch;

/**
 * Live suggestions for the Super Admin index pages. The same vector search
 * used by the listings is reused here, so both paths stay in sync.
 */
final readonly class AdminSearchService
{
    private const LIMIT = 8;

    public function __construct(private SemanticVectorSearch $semanticSearch) {}

    /**
     * @return list<array{id: int, primary: string, secondary: string}>
     */
    public function users(string $query): array
    {
        $users = $this->semanticSearch->apply(
            User::query()
                ->select(['id', 'name', 'username'])
                ->with('roles:id,name'),
            'users',
            $query,
        )
            ->orderBy('name')
            ->limit(self::LIMIT)
            ->get();

        return $users
            ->map(static fn (User $user): array => [
                'id' => (int) $user->id,
                'primary' => $user->name,
                'secondary' => trim($user->username.' · '.$user->roles->pluck('name')->join(', '), ' ·'),
            ])
            ->all();
    }

    /**
     * @return list<array{id: int, primary: string, secondary: string}>
     */
    public function gudangs(string $query): array
    {
        $gudangs = $this->semanticSearch->apply(
            Gudang::query()->select(['id', 'kode', 'nama', 'jenis']),
            'gudangs',
            $query,
        )
            ->orderBy('nama')
            ->limit(self::LIMIT)
            ->get();

        return $gudangs
            ->map(static fn (Gudang $gudang): array => [
                'id' => (int) $gudang->id,
                'primary' => $gudang->nama,
                'secondary' => $gudang->kode.' · '.$gudang->jenis_label,
            ])
            ->all();
    }

    /**
     * @return list<array{id: int, primary: string, secondary: string}>
     */
    public function activityLogs(string $query): array
    {
        $logs = $this->semanticSearch->apply(
            AuditLog::query()
                ->select(['id', 'causer_type', 'causer_id', 'action', 'subject_type', 'description', 'created_at'])
                ->with('causer:id,name,username'),
            'audit_logs',
            $query,
        )
            ->orderByDesc('created_at')
            ->limit(self::LIMIT)
            ->get();

        return $logs
            ->map(static fn (AuditLog $log): array => [
                'id' => (int) $log->id,
                'primary' => $log->description ?: $log->action,
                'secondary' => trim(
                    implode(' · ', array_filter([
                        $log->action,
                        $log->causer?->name,
                        $log->created_at?->format('Y-m-d H:i'),
                    ])),
                ),
            ])
            ->all();
    }
}
