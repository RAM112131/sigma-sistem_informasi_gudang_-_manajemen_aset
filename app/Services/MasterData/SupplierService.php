<?php

declare(strict_types=1);

namespace App\Services\MasterData;

use App\Models\Supplier;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

final readonly class SupplierService
{
    public function getListingData(
        string $search = '',
        string|int|null $status = null,
        int $perPage = 20,
    ): LengthAwarePaginator {
        return Supplier::query()
            ->select(['id', 'kode', 'nama', 'kontak', 'telepon', 'email', 'alamat', 'is_aktif'])
            ->when($search !== '', static function (Builder $query) use ($search): void {
                $pattern = '%'.mb_strtolower($search).'%';
                $query->where(static function (Builder $subQuery) use ($pattern): void {
                    $subQuery->whereRaw('LOWER(nama) LIKE ?', [$pattern])
                        ->orWhereRaw('LOWER(COALESCE(kode, \'\')) LIKE ?', [$pattern])
                        ->orWhereRaw('LOWER(COALESCE(kontak, \'\')) LIKE ?', [$pattern])
                        ->orWhereRaw('LOWER(COALESCE(telepon, \'\')) LIKE ?', [$pattern]);
                });
            })
            ->when($status !== null && $status !== '', static fn (Builder $query): Builder => $query->where('is_aktif', (bool) $status))
            ->orderBy('nama')
            ->paginate($perPage)
            ->withQueryString();
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function create(array $attributes): Supplier
    {
        return DB::transaction(static fn (): Supplier => Supplier::query()->create([
            'kode' => $attributes['kode'] ?? null,
            'nama' => trim((string) $attributes['nama']),
            'kontak' => isset($attributes['kontak']) ? trim((string) $attributes['kontak']) : null,
            'telepon' => isset($attributes['telepon']) ? trim((string) $attributes['telepon']) : null,
            'email' => isset($attributes['email']) ? trim((string) $attributes['email']) : null,
            'alamat' => isset($attributes['alamat']) ? trim((string) $attributes['alamat']) : null,
            'is_aktif' => (bool) ($attributes['is_aktif'] ?? true),
        ]));
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function update(Supplier $supplier, array $attributes): Supplier
    {
        return DB::transaction(static function () use ($supplier, $attributes): Supplier {
            $supplier->update([
                'kode' => $attributes['kode'] ?? null,
                'nama' => trim((string) $attributes['nama']),
                'kontak' => isset($attributes['kontak']) ? trim((string) $attributes['kontak']) : null,
                'telepon' => isset($attributes['telepon']) ? trim((string) $attributes['telepon']) : null,
                'email' => isset($attributes['email']) ? trim((string) $attributes['email']) : null,
                'alamat' => isset($attributes['alamat']) ? trim((string) $attributes['alamat']) : null,
                'is_aktif' => array_key_exists('is_aktif', $attributes) ? (bool) $attributes['is_aktif'] : $supplier->is_aktif,
            ]);

            return $supplier->fresh();
        });
    }

    public function toggle(Supplier $supplier): Supplier
    {
        return DB::transaction(static function () use ($supplier): Supplier {
            $supplier->update(['is_aktif' => ! $supplier->is_aktif]);

            return $supplier->fresh();
        });
    }

    public function delete(Supplier $supplier): string
    {
        return DB::transaction(static function () use ($supplier): string {
            $name = $supplier->nama;
            $supplier->delete();

            return $name;
        });
    }
}
