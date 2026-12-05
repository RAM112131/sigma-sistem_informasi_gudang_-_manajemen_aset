<?php

declare(strict_types=1);

namespace App\Services\SuperAdmin;

use App\Models\UnitBisnis;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final readonly class UnitBisnisService
{
    public function __construct(
        private ActivityLogService $activityLogService,
    ) {}

    /**
     * @param  array{search?: string|null, jenis?: string|null, status?: string|null}  $filters
     */
    public function paginate(array $filters): LengthAwarePaginator
    {
        $search = trim((string) ($filters['search'] ?? ''));
        $jenis = trim((string) ($filters['jenis'] ?? ''));
        $status = trim((string) ($filters['status'] ?? ''));

        return UnitBisnis::query()
            ->select(['id', 'kode', 'nama', 'jenis', 'alamat', 'keterangan', 'is_aktif', 'updated_at'])
            ->withCount('users')
            ->when($search !== '', static function (Builder $query) use ($search): void {
                $pattern = '%'.strtolower($search).'%';
                $query->where(static function (Builder $subQuery) use ($pattern): void {
                    $subQuery->whereRaw('LOWER(kode) LIKE ?', [$pattern])
                        ->orWhereRaw('LOWER(nama) LIKE ?', [$pattern])
                        ->orWhereRaw('LOWER(COALESCE(alamat, \'\')) LIKE ?', [$pattern]);
                });
            })
            ->when($jenis !== '', static fn (Builder $query): Builder => $query->where('jenis', $jenis))
            ->when($status === 'active', static fn (Builder $query): Builder => $query->where('is_aktif', true))
            ->when($status === 'inactive', static fn (Builder $query): Builder => $query->where('is_aktif', false))
            ->orderBy('nama')
            ->paginate(15)
            ->withQueryString();
    }

    /**
     * @return array{unitBisnis: ?UnitBisnis, users: Collection<int, User>, assignedUserIds: list<int>, jenisOptions: array<string, string>}
     */
    public function formData(?UnitBisnis $unitBisnis = null): array
    {
        $assignedUserIds = $unitBisnis !== null
            ? $unitBisnis->users()->pluck('users.id')->map(static fn ($id): int => (int) $id)->all()
            : [];

        $users = User::query()
            ->select(['id', 'name', 'username', 'is_aktif'])
            ->with('roles:id,name')
            ->where('is_aktif', true)
            ->orderBy('name')
            ->get();

        return [
            'unitBisnis' => $unitBisnis,
            'users' => $users,
            'assignedUserIds' => $assignedUserIds,
            'jenisOptions' => UnitBisnis::JENIS_LABELS,
        ];
    }

    /**
     * @param  array{kode: string, nama: string, jenis: string, alamat?: ?string, keterangan?: ?string, is_aktif: bool, user_ids?: list<int>}  $attributes
     */
    public function create(
        array $attributes,
        User $actor,
        ?string $ipAddress = null,
        ?string $userAgent = null,
    ): UnitBisnis {
        return DB::transaction(function () use ($attributes, $actor, $ipAddress, $userAgent): UnitBisnis {
            $unitBisnis = UnitBisnis::query()->create([
                'kode' => $attributes['kode'],
                'nama' => trim($attributes['nama']),
                'jenis' => $attributes['jenis'],
                'alamat' => isset($attributes['alamat']) ? trim((string) $attributes['alamat']) : null,
                'keterangan' => isset($attributes['keterangan']) ? trim((string) $attributes['keterangan']) : null,
                'is_aktif' => (bool) $attributes['is_aktif'],
            ]);

            $userIds = array_values(array_unique(array_map('intval', $attributes['user_ids'] ?? [])));
            $unitBisnis->users()->sync($userIds);

            $this->activityLogService->recordAccessChange(
                $actor,
                'CREATE_UNIT_BISNIS',
                $unitBisnis,
                [],
                [
                    'kode' => $unitBisnis->kode,
                    'nama' => $unitBisnis->nama,
                    'jenis' => $unitBisnis->jenis,
                    'is_aktif' => $unitBisnis->is_aktif,
                    'user_ids' => $userIds,
                ],
                $ipAddress,
                $userAgent,
                "Menambahkan unit bisnis {$unitBisnis->nama} ({$unitBisnis->kode}).",
            );

            return $unitBisnis;
        });
    }

    /**
     * @param  array{kode: string, nama: string, jenis: string, alamat?: ?string, keterangan?: ?string, is_aktif: bool, user_ids?: list<int>}  $attributes
     */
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
                'jenis' => $unitBisnis->jenis,
                'is_aktif' => $unitBisnis->is_aktif,
                'user_ids' => $unitBisnis->users()->pluck('users.id')->map(static fn ($id): int => (int) $id)->all(),
            ];

            $unitBisnis->update([
                'kode' => $attributes['kode'],
                'nama' => trim($attributes['nama']),
                'jenis' => $attributes['jenis'],
                'alamat' => isset($attributes['alamat']) ? trim((string) $attributes['alamat']) : null,
                'keterangan' => isset($attributes['keterangan']) ? trim((string) $attributes['keterangan']) : null,
                'is_aktif' => (bool) $attributes['is_aktif'],
            ]);

            $userIds = array_values(array_unique(array_map('intval', $attributes['user_ids'] ?? [])));
            $unitBisnis->users()->sync($userIds);

            $this->activityLogService->recordAccessChange(
                $actor,
                'UPDATE_UNIT_BISNIS',
                $unitBisnis,
                $before,
                [
                    'kode' => $unitBisnis->kode,
                    'nama' => $unitBisnis->nama,
                    'jenis' => $unitBisnis->jenis,
                    'is_aktif' => $unitBisnis->is_aktif,
                    'user_ids' => $userIds,
                ],
                $ipAddress,
                $userAgent,
                "Memperbarui unit bisnis {$unitBisnis->nama} ({$unitBisnis->kode}).",
            );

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
            if ($unitBisnis->users()->exists()) {
                throw ValidationException::withMessages([
                    'unit_bisnis' => 'Unit bisnis masih memiliki pengguna yang ditempatkan. Lepaskan penempatan pengguna terlebih dahulu atau nonaktifkan unit bisnis.',
                ]);
            }

            $name = $unitBisnis->nama;
            $before = [
                'kode' => $unitBisnis->kode,
                'nama' => $unitBisnis->nama,
                'jenis' => $unitBisnis->jenis,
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
                "Menghapus unit bisnis {$name} ({$before['kode']}).",
            );

            return $name;
        });
    }
}
