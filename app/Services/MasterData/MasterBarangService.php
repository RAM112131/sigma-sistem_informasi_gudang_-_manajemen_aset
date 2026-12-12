<?php

declare(strict_types=1);

namespace App\Services\MasterData;

use App\Models\Barang;
use App\Models\KategoriBarang;
use App\Models\LokasiPenyimpanan;
use App\Models\MasterBarang;
use App\Models\Satuan;
use App\Models\Stok;
use App\Models\UnitBisnis;
use App\Models\User;
use App\Services\SemanticSearchService;
use App\Support\Authorization\PermissionAccess;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\File\UploadedFile;

final class MasterBarangService
{
    public function __construct(
        private readonly SemanticSearchService $semanticSearch,
        private readonly KategoriService $kategoriService,
        private readonly SatuanService $satuanService,
        private readonly DivisiPemintaService $divisiPemintaService,
        private readonly ?MasterBarangImportService $masterBarangImportService = null,
        private readonly ?SupplierService $supplierService = null,
    ) {}

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function getPageData(array $filters, ?User $user): array
    {
        $canImportMasterBarang = $user !== null && PermissionAccess::allows($user, 'barang.import');
        $canCreateMasterBarang = $user !== null && PermissionAccess::allows($user, 'barang.create');
        $canReadMasterBarang = ! $user || PermissionAccess::allows($user, 'barang.read');

        $userCanBarang = ! $user
            || PermissionAccess::allows($user, ['barang.read', 'barang.create', 'barang.update', 'barang.delete', 'barang.import']);
        $userCanKategori = ! $user
            || PermissionAccess::allows($user, ['kategori.read', 'kategori.create', 'kategori.update', 'kategori.delete']);
        $userCanSatuan = ! $user
            || PermissionAccess::allows($user, ['satuan.read', 'satuan.create', 'satuan.update', 'satuan.delete']);
        $userCanArea = ! $user
            || PermissionAccess::allows($user, ['area.read', 'area.create', 'area.update', 'area.delete']);
        $userCanSupplier = ! $user
            || PermissionAccess::allows($user, ['supplier.read', 'supplier.create', 'supplier.update', 'supplier.delete']);
        $canCreateArea = $user !== null && PermissionAccess::allows($user, 'area.create');
        $canUpdateArea = $user !== null && PermissionAccess::allows($user, 'area.update');
        $canDeleteArea = $user !== null && PermissionAccess::allows($user, 'area.delete');
        $canCreateSupplier = $user !== null && PermissionAccess::allows($user, 'supplier.create');
        $canUpdateSupplier = $user !== null && PermissionAccess::allows($user, 'supplier.update');
        $canDeleteSupplier = $user !== null && PermissionAccess::allows($user, 'supplier.delete');
        $isSuperAdminMasterActor = $user instanceof User && $user->hasAnyRole(['Super Admin', 'super_admin']);
        $assignedUnitBisnisNames = ($user instanceof User && ! $isSuperAdminMasterActor)
            ? $user->unitBisnis()
                ->where('is_aktif', true)
                ->orderBy('nama')
                ->pluck('nama')
                ->values()
                ->all()
            : [];

        $activeTab = $filters['tab'] ?? null;
        if ($activeTab === 'barang' && ! $userCanBarang) {
            $activeTab = null;
        } elseif ($activeTab === 'kategori' && ! $userCanKategori) {
            $activeTab = null;
        } elseif ($activeTab === 'satuan' && ! $userCanSatuan) {
            $activeTab = null;
        } elseif ($activeTab === 'area' && ! $userCanArea) {
            $activeTab = null;
        } elseif ($activeTab === 'supplier' && ! $userCanSupplier) {
            $activeTab = null;
        }

        if (empty($activeTab)) {
            if ($userCanBarang) {
                $activeTab = 'barang';
            } elseif ($userCanKategori) {
                $activeTab = 'kategori';
            } elseif ($userCanSatuan) {
                $activeTab = 'satuan';
            } elseif ($userCanArea) {
                $activeTab = 'area';
            } elseif ($userCanSupplier) {
                $activeTab = 'supplier';
            } else {
                $activeTab = 'barang';
            }
        }

        $requestedBarangView = $filters['barang_view'] ?? 'catalog';
        $activeBarangView = 'catalog';

        if ($activeTab === 'barang') {
            if (in_array($requestedBarangView, ['add', 'import'], true) && $canImportMasterBarang) {
                $activeBarangView = 'import';
            } elseif ($requestedBarangView === 'add' && ($canImportMasterBarang || $canCreateMasterBarang)) {
                $activeBarangView = 'add';
            } elseif (! $canReadMasterBarang && ($canImportMasterBarang || $canCreateMasterBarang)) {
                $activeBarangView = $canImportMasterBarang ? 'import' : 'add';
            }
        }
        $filters['per_page'] = $activeTab === 'satuan'
            ? 20
            : (int) ($filters['per_page'] ?? 8);

        $categorySuggestions = collect();
        $unitSuggestions = collect();

        if ($activeBarangView === 'import' && $user instanceof User) {
            $categorySuggestions = KategoriBarang::query()
                ->where('is_aktif', true)
                ->orderBy('nama')
                ->pluck('nama')
                ->unique()
                ->values();
            $unitSuggestions = Satuan::query()
                ->where('is_aktif', true)
                ->orderBy('nama')
                ->get(['kode', 'nama'])
                ->flatMap(static fn (Satuan $unit): array => [$unit->nama, $unit->kode])
                ->filter()
                ->unique()
                ->values();
        }

        $listingData = match ($activeTab) {
            'barang' => $this->getListingData(
                search: trim($filters['search'] ?? ''),
                kategoriId: $filters['kategori_id'] ?? null,
                status: $filters['status'] ?? null,
                perPage: $filters['per_page'],
                satuanId: $filters['satuan_id'] ?? null,
                registrasi: $filters['registrasi'] ?? 'semua',
            ),
            'kategori' => $this->kategoriService->getListingData(
                search: trim($filters['search'] ?? ''),
                status: $filters['status'] ?? null,
                perPage: 20,
                drawerCategoryId: isset($filters['kategori_drawer']) ? (int) $filters['kategori_drawer'] : null,
                drawerSearch: trim($filters['drawer_search'] ?? ''),
            ),
            'satuan' => [
                'satuans' => $this->satuanService->getListingData(
                    search: trim($filters['search'] ?? ''),
                    status: $filters['status'] ?? null,
                    perPage: $filters['per_page'],
                ),
            ],
            'area' => $this->divisiPemintaService->getPageData(
                trim($filters['search'] ?? ''),
                $filters['area_periode'] ?? null,
                $filters['status'] ?? null,
            ),
            'supplier' => [
                'suppliers' => ($this->supplierService ?? new SupplierService)->getListingData(
                    search: trim($filters['search'] ?? ''),
                    status: $filters['status'] ?? null,
                    perPage: 20,
                ),
            ],
        };

        return [
            ...$listingData,
            ...($activeTab === 'barang' ? $this->getSummaryData() : []),
            'filters' => $filters,
            'activeTab' => $activeTab,
            'activeBarangView' => $activeBarangView,
            'canImportMasterBarang' => $canImportMasterBarang,
            'canCreateMasterBarang' => $canCreateMasterBarang,
            'canViewBarang' => $userCanBarang,
            'canViewKategori' => $userCanKategori,
            'canViewSatuan' => $userCanSatuan,
            'canViewArea' => $userCanArea,
            'canViewSupplier' => $userCanSupplier,
            'canCreateArea' => $canCreateArea,
            'canUpdateArea' => $canUpdateArea,
            'canDeleteArea' => $canDeleteArea,
            'canCreateSupplier' => $canCreateSupplier,
            'canUpdateSupplier' => $canUpdateSupplier,
            'canDeleteSupplier' => $canDeleteSupplier,
            'categorySuggestions' => $categorySuggestions,
            'unitSuggestions' => $unitSuggestions,
            'unitAliases' => SatuanService::aliases(),
            'isSuperAdminMasterActor' => $isSuperAdminMasterActor,
            'assignedUnitBisnisNames' => $assignedUnitBisnisNames,
            'importPreview' => ($activeBarangView === 'import' && $user instanceof User && is_string($filters['import_token'] ?? null))
                ? $this->getImportPreview($filters['import_token'], (int) $user->getKey())
                : null,
        ];
    }

    /**
     * @return array{
     *     masterBarangs: LengthAwarePaginator,
     *     kategoriList: Collection<int, KategoriBarang>,
     *     satuanList: Collection<int, Satuan>
     * }
     */
    public function getListingData(
        string $search = '',
        string|int|null $kategoriId = null,
        string|int|null $status = null,
        int $perPage = 8,
        string|int|null $satuanId = null,
        ?string $registrasi = null,
    ): array {
        $query = MasterBarang::query()
            ->select([
                'id',
                'kode',
                'nama',
                'kategori_id',
                'satuan_id',
                'harga_satuan',
                'deskripsi',
                'is_aktif',
            ])
            ->with([
                'kategori:id,nama',
                'satuan:id,nama,kode',
                'barangs:id,master_barang_id,scope',
                'barangs.stoks:id,unit_bisnis_id,barang_id,lokasi_id,qty,is_aktif',
                'barangs.stoks.unitBisnis:id,nama',
            ])
            ->withCount('barangs');

        if ($search !== '') {
            $this->semanticSearch->apply($query, 'master_barangs', $search, 'search');
        }

        if ($kategoriId !== null && $kategoriId !== '') {
            $query->where('kategori_id', $kategoriId);
        }

        if ($satuanId !== null && $satuanId !== '') {
            $query->where('satuan_id', $satuanId);
        }

        if ($registrasi === 'terdaftar') {
            $query->whereHas('barangs');
        } elseif ($registrasi === 'belum') {
            $query->whereDoesntHave('barangs');
        }

        if ($status !== null && $status !== '') {
            $query->where('is_aktif', (bool) $status);
        }

        $kategoris = Cache::remember('ref:kategoris:active', 300, static fn (): array => KategoriBarang::query()
            ->where('is_aktif', true)
            ->orderBy('nama')
            ->get(['id', 'nama'])
            ->map(static fn (KategoriBarang $item): array => $item->getAttributes())
            ->all());
        $satuans = Cache::remember('ref:satuans:active', 300, static fn (): array => Satuan::query()
            ->where('is_aktif', true)
            ->orderBy('nama')
            ->get(['id', 'kode', 'nama'])
            ->map(static fn (Satuan $item): array => $item->getAttributes())
            ->all());

        return [
            'masterBarangs' => $query->orderBy('nama')->paginate($perPage)->withQueryString(),
            'kategoriList' => KategoriBarang::hydrate($kategoris),
            'satuanList' => Satuan::hydrate($satuans),
            'unitBisnisList' => UnitBisnis::query()->aktif()->orderBy('nama')->get(['id', 'nama']),
        ];
    }

    /**
     * @return array{totalMasterBarang: int, unregisteredMasterBarang: int}
     */
    public function getSummaryData(): array
    {
        return Cache::remember('master_barang:summary', 60, static function (): array {
            $summary = MasterBarang::query()
                ->toBase()
                ->selectRaw('COUNT(*) AS total_master_barang')
                ->selectRaw(
                    'COUNT(CASE WHEN NOT EXISTS (
                        SELECT 1 FROM barangs
                        WHERE barangs.master_barang_id = master_barangs.id
                          AND barangs.deleted_at IS NULL
                    ) THEN 1 END) AS unregistered_master_barang',
                )
                ->first();

            return [
                'totalMasterBarang' => (int) $summary->total_master_barang,
                'unregisteredMasterBarang' => (int) $summary->unregistered_master_barang,
            ];
        });
    }

    public static function clearReferenceCache(): void
    {
        Cache::forget('ref:kategoris:active');
        Cache::forget('ref:satuans:active');
        Cache::forget('master_barang:summary');
    }

    public static function purgeTrashedByCode(string $code, ?string $scope = null): void
    {
        $normalizedCode = strtoupper(trim($code));

        Barang::onlyTrashed()
            ->when($scope !== null, static fn (Builder $query): Builder => $query->where('scope', $scope))
            ->whereRaw('UPPER(TRIM(kode)) = ?', [$normalizedCode])
            ->forceDelete();

        if ($scope === null) {
            MasterBarang::onlyTrashed()
                ->whereRaw('UPPER(TRIM(kode)) = ?', [$normalizedCode])
                ->forceDelete();
        }
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function create(array $attributes, ?UploadedFile $photo = null): MasterBarang
    {
        $attributes['foto_path'] = $photo?->store('barang_foto', 'public')
            ?? $attributes['foto_path']
            ?? null;

        $created = DB::transaction(function () use ($attributes): MasterBarang {
            $normalizedCode = strtoupper(trim((string) $attributes['kode']));
            self::purgeTrashedByCode($normalizedCode);

            $masterBarang = MasterBarang::create([
                'kode' => $normalizedCode,
                'nama' => trim((string) $attributes['nama']),
                'kategori_id' => $attributes['kategori_id'],
                'satuan_id' => $attributes['satuan_id'],
                'harga_satuan' => $attributes['harga_satuan'] ?? 0,
                'deskripsi' => $attributes['deskripsi'] ?? null,
                'foto_path' => $attributes['foto_path'] ?? null,
                'is_aktif' => true,
            ]);

            if (! empty($attributes['unit_bisnis_ids'])) {
                $this->syncUnitBisnisAccess($masterBarang, (array) $attributes['unit_bisnis_ids']);
            }

            return $masterBarang;
        });

        self::clearReferenceCache();

        return $created;
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function update(MasterBarang $masterBarang, array $attributes): MasterBarang
    {
        $updated = DB::transaction(function () use ($masterBarang, $attributes): MasterBarang {
            $masterBarang->update([
                'kode' => strtoupper(trim((string) $attributes['kode'])),
                'nama' => trim((string) $attributes['nama']),
                'kategori_id' => $attributes['kategori_id'],
                'satuan_id' => $attributes['satuan_id'],
                'harga_satuan' => $attributes['harga_satuan'] ?? 0,
                'deskripsi' => $attributes['deskripsi'] ?? null,
                'is_aktif' => $attributes['is_aktif'],
            ]);

            $masterBarang->barangs()->update([
                'nama' => $masterBarang->nama,
                'kategori_id' => $masterBarang->kategori_id,
                'satuan_id' => $masterBarang->satuan_id,
                'harga_satuan' => $masterBarang->harga_satuan,
                'deskripsi' => $masterBarang->deskripsi,
                'foto_path' => $masterBarang->foto_path,
            ]);

            if (array_key_exists('unit_bisnis_ids', $attributes)) {
                $this->syncUnitBisnisAccess($masterBarang, (array) ($attributes['unit_bisnis_ids'] ?? []));
            }

            return $masterBarang->fresh();
        });

        self::clearReferenceCache();

        return $updated;
    }

    /**
     * @param  list<int|string>  $unitBisnisIds
     */
    private function syncUnitBisnisAccess(MasterBarang $masterBarang, array $unitBisnisIds): void
    {
        $targetUnitIds = array_values(array_unique(array_map('intval', $unitBisnisIds)));

        $barang = $masterBarang->barangs()->first();
        if (! $barang instanceof Barang) {
            if ($targetUnitIds === []) {
                return;
            }

            $barang = $this->registerInScope($masterBarang, 'unit_bisnis', null, 0);
        }

        $barangIds = $masterBarang->barangs()->pluck('id');

        Stok::query()
            ->whereIn('barang_id', $barangIds)
            ->whereNotIn('unit_bisnis_id', $targetUnitIds)
            ->update(['is_aktif' => false]);

        foreach ($targetUnitIds as $unitBisnisId) {
            $existingStok = Stok::query()
                ->where('unit_bisnis_id', $unitBisnisId)
                ->whereIn('barang_id', $barangIds)
                ->first();

            if ($existingStok instanceof Stok) {
                $existingStok->update(['is_aktif' => true]);
            } else {
                Stok::query()->create([
                    'unit_bisnis_id' => $unitBisnisId,
                    'barang_id' => $barang->getKey(),
                    'lokasi_id' => LokasiPenyimpanan::defaultForUnit($unitBisnisId)->id,
                    'qty' => 0,
                    'minimum_stok' => 0,
                    'hpp_terakhir' => 0,
                    'is_aktif' => true,
                ]);
            }
        }
    }

    public function registerInScope(
        MasterBarang $masterBarang,
        string $scope,
        ?string $localCode,
        int $minimumStock = 0,
        ?int $kategoriId = null,
        ?int $satuanId = null,
        bool $returnExisting = false,
    ): Barang {
        return DB::transaction(function () use ($masterBarang, $scope, $localCode, $minimumStock, $kategoriId, $satuanId, $returnExisting): Barang {
            if (! $masterBarang->is_aktif) {
                throw ValidationException::withMessages([
                    'scope' => 'Master barang harus berstatus aktif untuk didaftarkan.',
                ]);
            }

            $existingBarang = $masterBarang->barangs()
                ->withTrashed()
                ->where('scope', $scope)
                ->first();

            if ($existingBarang && ! $existingBarang->trashed()) {
                if ($returnExisting && $existingBarang->is_aktif) {
                    return $existingBarang;
                }

                if ($returnExisting) {
                    throw ValidationException::withMessages([
                        'kode' => "Barang '{$existingBarang->nama}' telah terdaftar tetapi dinonaktifkan.",
                    ]);
                }

                throw ValidationException::withMessages([
                    'scope' => 'Barang ini sudah terdaftar.',
                ]);
            }

            $code = strtoupper(trim($localCode ?? $existingBarang?->kode ?? $masterBarang->kode));
            $codeExists = Barang::withTrashed()
                ->where('scope', $scope)
                ->where('kode', $code)
                ->when($existingBarang, fn (Builder $query): Builder => $query->where('id', '!=', $existingBarang->id))
                ->exists();

            if ($codeExists) {
                throw ValidationException::withMessages([
                    'kode_lokal' => 'Kode barang tersebut sudah digunakan.',
                ]);
            }

            $attributes = [
                'scope' => $scope,
                'master_barang_id' => $masterBarang->id,
                'kategori_id' => $kategoriId ?? $masterBarang->kategori_id,
                'satuan_id' => $satuanId ?? $masterBarang->satuan_id,
                'kode' => $code,
                'nama' => $masterBarang->nama,
                'minimum_stok' => $minimumStock,
                'harga_satuan' => $masterBarang->harga_satuan,
                'deskripsi' => $masterBarang->deskripsi,
                'foto_path' => $masterBarang->foto_path,
                'is_aktif' => true,
            ];

            if ($existingBarang) {
                $existingBarang->restore();
                $existingBarang->update($attributes);

                return $existingBarang;
            }

            return Barang::create($attributes);
        });
    }

    public function findOrCreateForLocalCode(
        string $companyCode,
        string $name,
        int $categoryId,
        int $unitId,
        ?string $description = null,
        ?string $categoryName = null,
        ?string $unitCode = null,
    ): MasterBarang {
        $masterBarang = MasterBarang::query()->where('kode', strtoupper(trim($companyCode)))->first();

        if ($masterBarang) {
            if (mb_strtolower(trim($masterBarang->nama)) !== mb_strtolower(trim($name))) {
                throw ValidationException::withMessages([
                    'kode_barang' => "Kode perusahaan '{$companyCode}' sudah digunakan oleh barang '{$masterBarang->nama}'.",
                ]);
            }

            $masterBarang->loadMissing(['kategori:id,nama', 'satuan:id,kode']);
            $categoryName ??= KategoriBarang::query()->whereKey($categoryId)->value('nama');
            $unitCode ??= Satuan::query()->whereKey($unitId)->value('kode');

            if (
                ($masterBarang->kategori && mb_strtolower($masterBarang->kategori->nama) !== mb_strtolower((string) $categoryName))
                || ($masterBarang->satuan && strtoupper($masterBarang->satuan->kode) !== strtoupper((string) $unitCode))
            ) {
                throw ValidationException::withMessages([
                    'kode_barang' => "Kategori atau satuan tidak cocok dengan Master Barang '{$masterBarang->nama}'.",
                ]);
            }

            if (! $masterBarang->is_aktif) {
                throw ValidationException::withMessages([
                    'kode_barang' => "Master barang '{$masterBarang->nama}' sedang nonaktif.",
                ]);
            }

            return $masterBarang;
        }

        return $this->create([
            'kode' => $companyCode,
            'nama' => $name,
            'kategori_id' => $categoryId,
            'satuan_id' => $unitId,
            'deskripsi' => $description,
        ]);
    }

    public function toggle(MasterBarang $masterBarang): MasterBarang
    {
        return DB::transaction(function () use ($masterBarang): MasterBarang {
            $masterBarang->update(['is_aktif' => ! $masterBarang->is_aktif]);

            return $masterBarang;
        });
    }

    public function delete(MasterBarang $masterBarang): string
    {
        return DB::transaction(function () use ($masterBarang): string {
            $barangIds = $masterBarang->barangs()->withTrashed()->pluck('id');

            if ($barangIds->isNotEmpty() && $this->hasOperationalTransactions($barangIds->all())) {
                throw ValidationException::withMessages([
                    'master_barang' => 'Master barang sudah digunakan dalam transaksi sehingga tidak dapat dihapus. Nonaktifkan master barang tersebut.',
                ]);
            }

            if ($barangIds->isNotEmpty()) {
                Stok::query()->whereIn('barang_id', $barangIds)->delete();
                $masterBarang->barangs()->withTrashed()->forceDelete();
            }

            $name = $masterBarang->nama;
            $masterBarang->forceDelete();
            self::clearReferenceCache();

            return $name;
        });
    }

    /**
     * @param  list<int>  $barangIds
     */
    private function hasOperationalTransactions(array $barangIds): bool
    {
        if (Stok::query()->whereIn('barang_id', $barangIds)->where('qty', '!=', 0)->exists()) {
            return true;
        }

        $tables = [
            'mutasi_stoks',
            'transfer_barangs',
            'stok_opname_details',
            'permintaan_barang_details',
            'penerimaan_barang_store_details',
            'penerimaan_unit_details',
            'pengeluaran_unit_details',
            'pengembalian_units',
        ];

        foreach ($tables as $table) {
            if (DB::table($table)->whereIn('barang_id', $barangIds)->exists()) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return array{stream: resource, total: int}
     */
    public function readExcel(UploadedFile $file): array
    {
        return $this->importService()->readExcel($file);
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return array{rows: list<array<string, mixed>>, summary: array<string, int>}
     */
    public function analyzeRows(array $rows): array
    {
        return $this->importService()->analyzeRows($rows);
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @param  list<int|string>  $unitBisnisIds
     * @return array{rows: list<array<string, mixed>>, success_count: int, skipped_count: int, registered_warehouse_count: int}
     */
    public function confirmRows(array $rows, array $unitBisnisIds = []): array
    {
        return $this->importService()->confirmRows($rows, $unitBisnisIds, $this);
    }

    /**
     * @param  list<int|string>  $unitBisnisIds
     * @return array{
     *     token: string,
     *     file_name: string,
     *     unit_bisnis_ids: list<int>,
     *     rows: list<array<string, mixed>>,
     *     summary: array<string, int>
     * }
     */
    public function previewImportExcel(UploadedFile $file, int $userId, array $unitBisnisIds = []): array
    {
        return $this->importService()->previewExcel($file, $userId, $unitBisnisIds);
    }

    /**
     * @return array{
     *     token: string,
     *     file_name: string,
     *     unit_bisnis_ids: list<int>,
     *     rows: list<array<string, mixed>>,
     *     summary: array<string, int>
     * }|null
     */
    public function getImportPreview(string $token, int $userId): ?array
    {
        return $this->importService()->getPreview($token, $userId);
    }

    /**
     * @param  list<int|string>|null  $unitBisnisIds
     * @return array{
     *     rows: list<array<string, mixed>>,
     *     success_count: int,
     *     skipped_count: int,
     *     skipped_problem_count: int,
     *     registered_warehouse_count: int
     * }
     */
    public function confirmImportPreview(string $token, int $userId, ?array $unitBisnisIds = null): array
    {
        return $this->importService()->confirmPreview($token, $userId, $unitBisnisIds, $this);
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @param  list<int|string>  $unitBisnisIds
     * @return array{
     *     blocked: bool,
     *     message?: string,
     *     preview_token?: string,
     *     result?: array{rows: list<array<string, mixed>>, success_count: int, skipped_count: int, skipped_registered_count: int, registered_warehouse_count: int}
     * }
     */
    public function submitImportGridRows(
        array $rows,
        int $userId,
        array $unitBisnisIds,
        ?string $previewToken = null,
    ): array {
        return $this->importService()->confirmGridRows($rows, $userId, $unitBisnisIds, $previewToken, $this);
    }

    private function importService(): MasterBarangImportService
    {
        return $this->masterBarangImportService ?? new MasterBarangImportService;
    }
}
