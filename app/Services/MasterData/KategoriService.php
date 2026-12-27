<?php

declare(strict_types=1);

namespace App\Services\MasterData;

use App\Models\Barang;
use App\Models\KategoriBarang;
use App\Services\SemanticSearchService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class KategoriService
{
    public function __construct(
        private readonly ?SemanticSearchService $semanticSearch = null,
    ) {}

    /**
     * @return array<string, mixed>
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
                'barangs as master_barangs_count',
                'barangs as active_master_barangs_count' => fn (Builder $query): Builder => $query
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
            $categoryBarangQuery = Barang::query()
                ->with('satuan:id_satuan,nama')
                ->where('kategori_id', $categoryDrawer->getKey());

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

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function create(array $attributes): KategoriBarang
    {
        $name = $this->normalizeName((string) ($attributes['nama'] ?? ''));
        $this->ensureUniqueName($name);

        return DB::transaction(static fn (): KategoriBarang => KategoriBarang::create([
            'nama' => $name,
            'deskripsi' => $attributes['deskripsi'] ?? null,
            'is_aktif' => (bool) ($attributes['is_aktif'] ?? true),
        ]));
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function update(KategoriBarang $kategori, array $attributes): KategoriBarang
    {
        if ($kategori->isPlaceholder()) {
            throw ValidationException::withMessages([
                'kategori' => 'Kategori bawaan sistem "Belum Dikategorikan" tidak dapat diubah.',
            ]);
        }

        $name = $this->normalizeName((string) ($attributes['nama'] ?? ''));
        $this->ensureUniqueName($name, (int) $kategori->getKey());

        return DB::transaction(static function () use ($kategori, $attributes, $name): KategoriBarang {
            $kategori->update([
                'nama' => $name,
                'deskripsi' => $attributes['deskripsi'] ?? null,
                'is_aktif' => (bool) ($attributes['is_aktif'] ?? $kategori->is_aktif),
            ]);

            return $kategori;
        });
    }

    public function findOrCreateActive(string $name): KategoriBarang
    {
        $normalizedName = $this->normalizeName($name);

        if ($normalizedName === '') {
            throw ValidationException::withMessages([
                'nama' => 'Nama kategori wajib diisi.',
            ]);
        }

        return DB::transaction(function () use ($normalizedName): KategoriBarang {
            $existing = KategoriBarang::withTrashed()
                ->whereRaw('LOWER(TRIM(nama)) = ?', [mb_strtolower($normalizedName)])
                ->lockForUpdate()
                ->first();

            if ($existing instanceof KategoriBarang) {
                if ($existing->trashed() || ! $existing->is_aktif) {
                    throw ValidationException::withMessages([
                        'nama' => "Kategori “{$existing->nama}” sedang nonaktif.",
                    ]);
                }

                return $existing;
            }

            return $this->create(['nama' => $normalizedName, 'is_aktif' => true]);
        });
    }

    public function toggle(KategoriBarang $kategori): KategoriBarang
    {
        if ($kategori->isPlaceholder() && $kategori->is_aktif) {
            throw ValidationException::withMessages([
                'kategori' => 'Kategori bawaan sistem "Belum Dikategorikan" tidak dapat dinonaktifkan.',
            ]);
        }

        return DB::transaction(static function () use ($kategori): KategoriBarang {
            $kategori->update(['is_aktif' => ! $kategori->is_aktif]);

            return $kategori;
        });
    }

    public function delete(KategoriBarang $kategori): void
    {
        if ($kategori->isPlaceholder()) {
            throw ValidationException::withMessages([
                'kategori' => 'Kategori bawaan sistem "Belum Dikategorikan" tidak dapat dihapus.',
            ]);
        }

        DB::transaction(static function () use ($kategori): void {
            if ($kategori->barangs()->exists()) {
                throw ValidationException::withMessages([
                    'kategori' => "Kategori {$kategori->nama} masih digunakan oleh data barang sehingga tidak dapat dihapus. Nonaktifkan kategori tersebut.",
                ]);
            }

            $kategori->delete();
        });
    }

    private function normalizeName(string $name): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', $name));
    }

    private function ensureUniqueName(string $name, ?int $ignoreId = null): void
    {
        if ($name === '') {
            throw ValidationException::withMessages([
                'nama' => 'Nama kategori wajib diisi.',
            ]);
        }

        $query = KategoriBarang::withTrashed()
            ->whereRaw('LOWER(TRIM(nama)) = ?', [mb_strtolower($name)]);

        if ($ignoreId !== null) {
            $query->whereKeyNot($ignoreId);
        }

        if ($query->exists()) {
            throw ValidationException::withMessages([
                'nama' => 'Nama kategori sudah ada.',
            ]);
        }
    }
}
