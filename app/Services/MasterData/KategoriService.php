<?php

declare(strict_types=1);

namespace App\Services\MasterData;

use App\Models\KategoriBarang;
use App\Models\MasterBarang;
use App\Services\SemanticSearchService;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class KategoriService
{
    public function __construct(
        private readonly ?SemanticSearchService $semanticSearch = null,
    ) {}

    /**
     * @return array{
     *     kategoris: LengthAwarePaginator,
     *     categoryDrawer: ?KategoriBarang,
     *     categoryBarang: ?LengthAwarePaginator
     * }
     */
    public function getListingData(
        string $search = '',
        ?string $status = null,
        int $perPage = 20,
        ?int $drawerCategoryId = null,
        string $drawerSearch = '',
    ): array {
        $query = KategoriBarang::query()
            ->withCount([
                'masterBarangs',
                'masterBarangs as active_master_barangs_count' => fn (Builder $query): Builder => $query
                    ->where('is_aktif', true),
            ])
            ->when($status !== null && $status !== '', fn (Builder $query): Builder => $query->where('is_aktif', (bool) $status));

        if ($search !== '') {
            ($this->semanticSearch ?? app(SemanticSearchService::class))->apply($query, 'kategori_barangs', $search);
        }

        $categories = $query
            ->orderBy('nama')
            ->paginate($perPage, ['*'], 'kategori_page')
            ->withQueryString();

        $categoryDrawer = $drawerCategoryId === null
            ? null
            : KategoriBarang::query()->findOrFail($drawerCategoryId);
        $categoryBarang = null;

        if ($categoryDrawer !== null) {
            $categoryBarangQuery = MasterBarang::query()
                ->with('satuan:id,nama')
                ->where('kategori_id', $categoryDrawer->id);

            if ($drawerSearch !== '') {
                ($this->semanticSearch ?? app(SemanticSearchService::class))
                    ->applyTextSearchColumns($categoryBarangQuery, $drawerSearch, ['kode', 'nama']);
            }

            $categoryBarang = $categoryBarangQuery
                ->orderBy('nama')
                ->paginate(8, ['*'], 'drawer_page')
                ->withQueryString();
        }

        return [
            'kategoris' => $categories,
            'categoryDrawer' => $categoryDrawer,
            'categoryBarang' => $categoryBarang,
        ];
    }

    /** @param array<string, mixed> $attributes */
    public function create(array $attributes): KategoriBarang
    {
        return DB::transaction(static fn (): KategoriBarang => KategoriBarang::create([
            'nama' => trim($attributes['nama']),
            'deskripsi' => $attributes['deskripsi'] ?? null,
            'is_aktif' => (bool) ($attributes['is_aktif'] ?? true),
        ]));
    }

    /** @param array<string, mixed> $attributes */
    public function update(KategoriBarang $kategori, array $attributes): KategoriBarang
    {
        return DB::transaction(static function () use ($kategori, $attributes): KategoriBarang {
            $kategori->update([
                'nama' => trim($attributes['nama']),
                'deskripsi' => $attributes['deskripsi'] ?? null,
                'is_aktif' => (bool) ($attributes['is_aktif'] ?? $kategori->is_aktif),
            ]);

            return $kategori;
        });
    }

    public function toggle(KategoriBarang $kategori): KategoriBarang
    {
        return DB::transaction(static function () use ($kategori): KategoriBarang {
            $kategori->update(['is_aktif' => ! $kategori->is_aktif]);

            return $kategori;
        });
    }

    public function delete(KategoriBarang $kategori): void
    {
        DB::transaction(static function () use ($kategori): void {
            if ($kategori->masterBarangs()->exists() || $kategori->barangs()->exists()) {
                throw ValidationException::withMessages([
                    'kategori' => "Kategori {$kategori->nama} masih digunakan oleh data barang sehingga tidak dapat dihapus. Nonaktifkan kategori tersebut.",
                ]);
            }

            $kategori->delete();
        });
    }
}
