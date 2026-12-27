<?php

declare(strict_types=1);

namespace App\Services\SuperAdmin;

use App\Models\UnitBisnis;
use App\Models\User;
use App\Services\SemanticSearchService;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final readonly class UnitBisnisService
{
    public function __construct(
        private ActivityLogService $activityLogService,
        private ?SemanticSearchService $semanticSearch = null,
    ) {}

    public function paginate(array $filters): LengthAwarePaginator
    {
        $search = trim((string) ($filters['search'] ?? ''));
        $status = trim((string) ($filters['status'] ?? ''));

        $query = UnitBisnis::query()
            ->select(['id', 'kode', 'nama', 'keterangan', 'is_aktif', 'updated_at'])
            ->withCount([
                'users as users_count' => static fn (Builder $query): Builder => $query
                    ->select(DB::raw('COUNT(DISTINCT users.id)')),
            ])
            ->when($status === 'active', static fn (Builder $query): Builder => $query->where('is_aktif', true))
            ->when($status === 'inactive', static fn (Builder $query): Builder => $query->where('is_aktif', false));

        if ($search !== '') {
            ($this->semanticSearch ?? app(SemanticSearchService::class))->apply($query, 'unit_bisnis', $search);
        }

        return $query
            ->orderBy('nama')
            ->paginate(15)
            ->withQueryString();
    }

    public function formData(?UnitBisnis $unitBisnis = null): array
    {
        return [
            'unitBisnis' => $unitBisnis,
        ];
    }

    public function create(
        array $attributes,
        User $actor,
        ?string $ipAddress = null,
        ?string $userAgent = null,
    ): UnitBisnis {
        return DB::transaction(function () use ($attributes, $actor, $ipAddress, $userAgent): UnitBisnis {
            $unitBisnis = UnitBisnis::query()->create([
                'kode' => strtoupper(trim((string) $attributes['kode'])),
                'nama' => trim((string) $attributes['nama']),
                'keterangan' => isset($attributes['keterangan']) ? trim((string) $attributes['keterangan']) : null,
                'is_aktif' => (bool) $attributes['is_aktif'],
            ]);

            $this->activityLogService->recordAccessChange(
                $actor,
                'CREATE_UNIT_BISNIS',
                $unitBisnis,
                [],
                [
                    'kode' => $unitBisnis->kode,
                    'nama' => $unitBisnis->nama,
                    'is_aktif' => $unitBisnis->is_aktif,
                ],
                $ipAddress,
                $userAgent,
                "Menambahkan unit bisnis {$unitBisnis->nama}.",
            );

            Cache::forget('ref:unit_bisnis:active');

            return $unitBisnis;
        });
    }

    public function update(
        UnitBisnis $unitBisnis,
        array $attributes,
        User $actor,
        ?string $ipAddress = null,
        ?string $userAgent = null,
    ): UnitBisnis {
        return DB::transaction(function () use ($unitBisnis, $attributes, $actor, $ipAddress, $userAgent): UnitBisnis {
            $before = [
                'kode' => $unitBisnis->kode,
                'nama' => $unitBisnis->nama,
                'is_aktif' => $unitBisnis->is_aktif,
            ];

            $unitBisnis->update([
                'kode' => strtoupper(trim((string) $attributes['kode'])),
                'nama' => trim((string) $attributes['nama']),
                'keterangan' => isset($attributes['keterangan']) ? trim((string) $attributes['keterangan']) : null,
                'is_aktif' => (bool) $attributes['is_aktif'],
            ]);

            $this->activityLogService->recordAccessChange(
                $actor,
                'UPDATE_UNIT_BISNIS',
                $unitBisnis,
                $before,
                [
                    'kode' => $unitBisnis->kode,
                    'nama' => $unitBisnis->nama,
                    'is_aktif' => $unitBisnis->is_aktif,
                ],
                $ipAddress,
                $userAgent,
                "Memperbarui unit bisnis {$unitBisnis->nama}.",
            );

            Cache::forget('ref:unit_bisnis:active');

            return $unitBisnis;
        });
    }

    public function delete(
        UnitBisnis $unitBisnis,
        User $actor,
        ?string $ipAddress = null,
        ?string $userAgent = null,
    ): string {
        return DB::transaction(function () use ($unitBisnis, $actor, $ipAddress, $userAgent): string {
            $hasAssignedUsers = DB::table('model_has_roles')
                ->where('model_type', User::class)
                ->where('unit_bisnis_id', $unitBisnis->id)
                ->exists();

            if ($hasAssignedUsers) {
                throw ValidationException::withMessages([
                    'unit_bisnis' => 'Unit bisnis masih memiliki pengguna yang ditempatkan. Pindahkan pengguna melalui menu Pengguna terlebih dahulu atau nonaktifkan unit bisnis.',
                ]);
            }

            $name = $unitBisnis->nama;
            $before = [
                'kode' => $unitBisnis->kode,
                'nama' => $unitBisnis->nama,
                'is_aktif' => $unitBisnis->is_aktif,
            ];

            $unitBisnis->delete();

            $this->activityLogService->recordAccessChange(
                $actor,
                'DELETE_UNIT_BISNIS',
                $unitBisnis,
                $before,
                [],
                $ipAddress,
                $userAgent,
                "Menghapus unit bisnis {$name}.",
            );

            Cache::forget('ref:unit_bisnis:active');

            return $name;
        });
    }
}
