<?php

declare(strict_types=1);

namespace App\Services\SuperAdmin;

use App\Models\Gudang;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final readonly class GudangService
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

        return Gudang::query()
            ->select(['id', 'kode', 'nama', 'jenis', 'is_aktif'])
            ->withCount(['users', 'barangs as items_count'])
            ->when($search !== '', static function (Builder $query) use ($search): void {
                $query->where(static function (Builder $matching) use ($search): void {
                    $matching->where('kode', 'like', '%'.mb_strtoupper($search).'%')
                        ->orWhereRaw('LOWER(nama) LIKE ?', ['%'.mb_strtolower($search).'%']);
                });
            })
            ->when(($filters['jenis'] ?? '') !== '', static fn (Builder $query): Builder => $query
                ->where('jenis', $filters['jenis']))
            ->when(($filters['status'] ?? '') !== '', static fn (Builder $query): Builder => $query
                ->where('is_aktif', $filters['status'] === 'active'))
            ->orderBy('nama')
            ->paginate(12)
            ->withQueryString();
    }

    /**
     * @param  array{kode: string, nama: string, jenis: string, is_aktif: bool}  $attributes
     */
    public function create(
        array $attributes,
        User $actor,
        ?string $ipAddress,
        ?string $userAgent,
    ): Gudang {
        return DB::transaction(function () use ($attributes, $actor, $ipAddress, $userAgent): Gudang {
            $gudang = Gudang::query()->create($attributes);

            $this->activityLogService->recordAccessChange(
                $actor,
                'CREATE_GUDANG',
                $gudang,
                [],
                $this->snapshot($gudang),
                $ipAddress,
                $userAgent,
                "Membuat master gudang {$gudang->kode}.",
            );

            return $gudang;
        });
    }

    /**
     * @param  array{kode: string, nama: string, jenis: string, is_aktif: bool}  $attributes
     */
    public function update(
        Gudang $gudang,
        array $attributes,
        User $actor,
        ?string $ipAddress,
        ?string $userAgent,
    ): Gudang {
        return DB::transaction(function () use ($gudang, $attributes, $actor, $ipAddress, $userAgent): Gudang {
            $before = $this->snapshot($gudang);
            $gudang->update($attributes);
            $gudang->refresh();

            $this->activityLogService->recordAccessChange(
                $actor,
                'UPDATE_GUDANG',
                $gudang,
                $before,
                $this->snapshot($gudang),
                $ipAddress,
                $userAgent,
                "Memperbarui master gudang {$gudang->kode}.",
            );

            return $gudang;
        });
    }

    public function delete(
        Gudang $gudang,
        User $actor,
        ?string $ipAddress,
        ?string $userAgent,
    ): void {
        DB::transaction(function () use ($gudang, $actor, $ipAddress, $userAgent): void {
            $gudang = Gudang::query()->whereKey($gudang->getKey())->lockForUpdate()->firstOrFail();

            if ($gudang->users()->exists()
                || $gudang->barangs()->exists()
                || $gudang->kategoriBarangs()->exists()
                || $gudang->satuans()->exists()) {
                throw ValidationException::withMessages([
                    'gudang' => 'Gudang yang masih memiliki pengguna atau data master tidak dapat dihapus.',
                ]);
            }

            $before = $this->snapshot($gudang);
            $this->activityLogService->recordAccessChange(
                $actor,
                'DELETE_GUDANG',
                $gudang,
                $before,
                [],
                $ipAddress,
                $userAgent,
                "Menghapus master gudang {$gudang->kode}.",
            );
            $gudang->delete();
        });
    }

    /**
     * @return array{kode: string, nama: string, jenis: string, is_aktif: bool}
     */
    private function snapshot(Gudang $gudang): array
    {
        return [
            'kode' => $gudang->kode,
            'nama' => $gudang->nama,
            'jenis' => $gudang->jenis,
            'is_aktif' => $gudang->is_aktif,
        ];
    }
}
