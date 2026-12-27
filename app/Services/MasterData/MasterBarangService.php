<?php

declare(strict_types=1);

namespace App\Services\MasterData;

use App\Models\Barang;
use App\Models\KategoriBarang;
use App\Models\Satuan;
use App\Models\Stok;
use App\Models\UnitBisnis;
use App\Models\User;
use App\Services\SemanticSearchService;
use App\Support\Authorization\PermissionAccess;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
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
            ? UnitBisnis::query()
                ->whereIn('id', is_array($user->unit_bisnis_ids) ? $user->unit_bisnis_ids : [])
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
                ->get(['nama', 'nama_panjang'])
                ->flatMap(static fn (Satuan $unit): array => [$unit->nama, $unit->nama_panjang])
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
                kelengkapan: $filters['kelengkapan'] ?? 'semua',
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
                $user,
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

    public function getListingData(
        string $search = '',
        string|int|null $kategoriId = null,
        string|int|null $status = null,
        int $perPage = 8,
        string|int|null $satuanId = null,
        ?string $registrasi = null,
        ?string $kelengkapan = null,
    ): array {
        $query = Barang::query()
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
                'kategori:id_kategori,nama',
                'satuan:id_satuan,nama,nama_panjang',
                'stoks:id,unit_bisnis_id,barang_id,lokasi_id,qty,is_aktif',
                'stoks.unitBisnis:id,nama',
            ])
            ->withCount(['stoks as barangs_count' => static fn (Builder $query): Builder => $query->where('is_aktif', true)]);

        if ($search !== '') {
            $this->semanticSearch->apply($query, 'barangs', $search, 'search');
        }

        if ($kategoriId !== null && $kategoriId !== '') {
            $query->where('kategori_id', $kategoriId);
        }

        if ($satuanId !== null && $satuanId !== '') {
            $query->where('satuan_id', $satuanId);
        }

        if ($registrasi === 'terdaftar') {
            $query->whereHas('stoks', static fn (Builder $query): Builder => $query->where('is_aktif', true));
        } elseif ($registrasi === 'belum') {
            $query->whereDoesntHave('stoks', static fn (Builder $query): Builder => $query->where('is_aktif', true));
        }

        if ($kelengkapan === 'belum_lengkap') {
            $kategoriPlaceholder = mb_strtolower(KategoriBarang::PLACEHOLDER_NAME);
            $satuanPlaceholder = mb_strtolower(Satuan::PLACEHOLDER_NAME);
            $query->where(static function (Builder $inner) use ($kategoriPlaceholder, $satuanPlaceholder): void {
                $inner->whereHas('kategori', static fn (Builder $kq): Builder => $kq
                    ->whereRaw('LOWER(TRIM(nama)) = ?', [$kategoriPlaceholder]))
                    ->orWhereHas('satuan', static fn (Builder $sq): Builder => $sq
                        ->whereRaw('LOWER(TRIM(nama)) = ?', [$satuanPlaceholder])
                        ->orWhereRaw('LOWER(TRIM(nama_panjang)) = ?', [$satuanPlaceholder]));
            });
        }

        if ($status !== null && $status !== '') {
            $query->where('is_aktif', (bool) $status);
        }

        $kategoris = Cache::remember('ref:kategoris:active', 300, static fn (): array => KategoriBarang::query()
            ->where('is_aktif', true)
            ->orderBy('nama')
            ->get(['id_kategori', 'nama'])
            ->map(static fn (KategoriBarang $item): array => $item->getAttributes())
            ->all());
        $satuans = Cache::remember('ref:satuans:active', 300, static fn (): array => Satuan::query()
            ->where('is_aktif', true)
            ->orderBy('nama')
            ->get(['id_satuan', 'nama', 'nama_panjang'])
            ->map(static fn (Satuan $item): array => $item->getAttributes())
            ->all());

        $unitBisnisRows = Cache::remember('ref:unit_bisnis:active', 300, static fn (): array => UnitBisnis::query()
            ->aktif()
            ->orderBy('nama')
            ->get(['id', 'nama'])
            ->map(static fn (UnitBisnis $item): array => $item->getAttributes())
            ->all());

        return [
            'masterBarangs' => $query->orderBy('nama')->paginate($perPage)->withQueryString(),
            'kategoriList' => KategoriBarang::hydrate($kategoris),
            'satuanList' => Satuan::hydrate($satuans),
            'unitBisnisList' => UnitBisnis::hydrate($unitBisnisRows),
        ];
    }

    public function getSummaryData(): array
    {
        return Cache::remember('master_barang:summary', 60, static function (): array {
            $kategoriPlaceholder = mb_strtolower(KategoriBarang::PLACEHOLDER_NAME);
            $satuanPlaceholder = mb_strtolower(Satuan::PLACEHOLDER_NAME);

            $summary = DB::table('barangs')
                ->leftJoin('kategori_barangs', static function ($join): void {
                    $join->on('kategori_barangs.id_kategori', '=', 'barangs.kategori_id')
                        ->whereNull('kategori_barangs.deleted_at');
                })
                ->leftJoin('satuans', static function ($join): void {
                    $join->on('satuans.id_satuan', '=', 'barangs.satuan_id')
                        ->whereNull('satuans.deleted_at');
                })
                ->whereNull('barangs.deleted_at')
                ->selectRaw('COUNT(*) AS total_master_barang')
                ->selectRaw(
                    'COUNT(CASE WHEN NOT EXISTS (
                        SELECT 1 FROM stoks
                        WHERE stoks.barang_id = barangs.id
                          AND stoks.is_aktif = ?
                    ) THEN 1 END) AS unregistered_master_barang',
                    [true],
                )
                ->selectRaw(
                    "COUNT(CASE WHEN LOWER(TRIM(COALESCE(kategori_barangs.nama, ''))) = ?
                        OR LOWER(TRIM(COALESCE(satuans.nama, ''))) = ?
                        OR LOWER(TRIM(COALESCE(satuans.nama_panjang, ''))) = ?
                    THEN 1 END) AS incomplete_master_barang",
                    [$kategoriPlaceholder, $satuanPlaceholder, $satuanPlaceholder],
                )
                ->first();

            return [
                'totalMasterBarang' => (int) ($summary->total_master_barang ?? 0),
                'unregisteredMasterBarang' => (int) ($summary->unregistered_master_barang ?? 0),
                'incompleteMasterBarang' => (int) ($summary->incomplete_master_barang ?? 0),
            ];
        });
    }

    public static function clearReferenceCache(): void
    {
        Cache::forget('ref:kategoris:active');
        Cache::forget('ref:satuans:active');
        Cache::forget('ref:unit_bisnis:active');
        Cache::forget('master_barang:summary');
    }

    public static function purgeTrashedByCode(string $code): void
    {
        $normalizedCode = strtoupper(trim($code));

        Barang::onlyTrashed()
            ->whereRaw('UPPER(TRIM(kode)) = ?', [$normalizedCode])
            ->forceDelete();
    }

    /**
     * Central master-barang gate for manual create, quick-add, master import,
     * and initial-stock/stock import flows.
     *
     * @param  array{nama:string,kode?:?string,kategori_id:int,satuan_id:int,deskripsi?:?string,harga_satuan?:int|float|string|null,foto_path?:?string}  $input
     */
    public function resolveOrCreateFromInput(
        array $input,
        array $unitBisnisIds = [],
        ?int $minimumStok = null,
        ?float $hppTerakhir = null,
        bool $generateCodeIfEmpty = false,
    ): Barang {
        $created = DB::transaction(function () use ($input, $unitBisnisIds, $minimumStok, $hppTerakhir, $generateCodeIfEmpty): Barang {
            $nama = trim((string) $input['nama']);
            $normalizedCode = strtoupper(trim((string) ($input['kode'] ?? '')));

            if ($normalizedCode === '' && $generateCodeIfEmpty) {
                $normalizedCode = 'BRG-'.strtoupper(Str::random(10));
            }

            if ($normalizedCode === '') {
                throw ValidationException::withMessages([
                    'kode' => 'Kode barang wajib diisi.',
                ]);
            }

            self::purgeTrashedByCode($normalizedCode);

            $existingByCode = Barang::query()
                ->whereRaw('UPPER(TRIM(kode)) = ?', [$normalizedCode])
                ->lockForUpdate()
                ->first();

            if ($existingByCode instanceof Barang) {
                if ($this->normalizeName($existingByCode->nama) !== $this->normalizeName($nama)) {
                    throw ValidationException::withMessages([
                        'kode' => "Kode barang sudah digunakan oleh barang lain ('{$existingByCode->nama}').",
                    ]);
                }

                if (! $existingByCode->is_aktif) {
                    throw ValidationException::withMessages([
                        'kode' => "Master barang '{$existingByCode->nama}' sedang nonaktif.",
                    ]);
                }
            } else {
                $sameNameExists = Barang::query()
                    ->whereRaw('LOWER(TRIM(nama)) = ?', [$this->normalizeName($nama)])
                    ->exists();

                if ($sameNameExists) {
                    throw ValidationException::withMessages([
                        'nama' => 'Nama barang sudah ada di Master Barang (huruf besar/kecil dianggap sama).',
                    ]);
                }
            }

            $kategori = KategoriBarang::query()
                ->whereKey((int) ($input['kategori_id'] ?? 0))
                ->where('is_aktif', true)
                ->first(['id_kategori', 'nama']);
            $satuan = Satuan::query()
                ->whereKey((int) ($input['satuan_id'] ?? 0))
                ->where('is_aktif', true)
                ->first(['id_satuan', 'nama', 'nama_panjang']);

            if (! $kategori instanceof KategoriBarang || ! $satuan instanceof Satuan) {
                $errors = [];
                if (! $kategori instanceof KategoriBarang) {
                    $errors['kategori_id'] = 'Kategori tidak ditemukan atau tidak aktif.';
                }
                if (! $satuan instanceof Satuan) {
                    $errors['satuan_id'] = 'Satuan tidak ditemukan atau tidak aktif.';
                }

                throw ValidationException::withMessages($errors);
            }

            $requestedUnitIds = array_values(array_unique(array_filter(
                array_map('intval', $unitBisnisIds),
                static fn (int $id): bool => $id > 0,
            )));
            $validUnitIds = $requestedUnitIds === []
                ? []
                : UnitBisnis::query()
                    ->whereIn('id', $requestedUnitIds)
                    ->where('is_aktif', true)
                    ->pluck('id')
                    ->map(static fn (mixed $id): int => (int) $id)
                    ->values()
                    ->all();

            if ($requestedUnitIds !== [] && $validUnitIds === []) {
                throw ValidationException::withMessages([
                    'unit_bisnis_ids' => 'Unit bisnis aktif untuk akses barang tidak ditemukan.',
                ]);
            }

            $barang = $existingByCode;

            if (! $barang instanceof Barang) {
                $barang = Barang::query()->create([
                    'kode' => $normalizedCode,
                    'nama' => $nama,
                    'kategori_id' => (int) $kategori->getKey(),
                    'satuan_id' => (int) $satuan->getKey(),
                    'minimum_stok' => 0,
                    'harga_satuan' => $input['harga_satuan'] ?? 0,
                    'deskripsi' => filled($input['deskripsi'] ?? null) ? trim((string) $input['deskripsi']) : null,
                    'foto_path' => $input['foto_path'] ?? null,
                    'is_aktif' => true,
                ]);
            }

            if ($validUnitIds !== []) {
                $this->ensureUnitBisnisAccess($barang, $validUnitIds, $minimumStok, $hppTerakhir);
            }

            return $barang->fresh(['kategori:id_kategori,nama', 'satuan:id_satuan,nama,nama_panjang']);
        });

        self::clearReferenceCache();

        return $created;
    }

    public function create(array $attributes, ?UploadedFile $photo = null): Barang
    {
        $photoPath = $photo?->store('barang_foto', 'public')
            ?? ($attributes['foto_path'] ?? null);

        return $this->resolveOrCreateFromInput(
            [
                'kode' => $attributes['kode'] ?? null,
                'nama' => $attributes['nama'],
                'kategori_id' => $attributes['kategori_id'],
                'satuan_id' => $attributes['satuan_id'],
                'harga_satuan' => $attributes['harga_satuan'] ?? 0,
                'deskripsi' => $attributes['deskripsi'] ?? null,
                'foto_path' => $photoPath,
            ],
            (array) ($attributes['unit_bisnis_ids'] ?? []),
        );
    }

    public function update(Barang $barang, array $attributes): Barang
    {
        $updated = DB::transaction(function () use ($barang, $attributes): Barang {
            $normalizedCode = strtoupper(trim((string) $attributes['kode']));
            $normalizedName = $this->normalizeName((string) $attributes['nama']);

            $codeExists = Barang::query()
                ->whereKeyNot($barang->getKey())
                ->whereRaw('UPPER(TRIM(kode)) = ?', [$normalizedCode])
                ->exists();
            if ($codeExists) {
                throw ValidationException::withMessages([
                    'kode' => 'Kode barang sudah digunakan oleh barang lain (huruf besar/kecil dianggap sama).',
                ]);
            }

            $nameExists = Barang::query()
                ->whereKeyNot($barang->getKey())
                ->whereRaw('LOWER(TRIM(nama)) = ?', [$normalizedName])
                ->exists();
            if ($nameExists) {
                throw ValidationException::withMessages([
                    'nama' => 'Nama barang sudah digunakan oleh Master Barang lain (huruf besar/kecil dianggap sama).',
                ]);
            }

            $barang->update([
                'kode' => $normalizedCode,
                'nama' => trim((string) $attributes['nama']),
                'kategori_id' => $attributes['kategori_id'],
                'satuan_id' => $attributes['satuan_id'],
                'harga_satuan' => $attributes['harga_satuan'] ?? $barang->harga_satuan ?? 0,
                'deskripsi' => $attributes['deskripsi'] ?? null,
                'is_aktif' => $attributes['is_aktif'],
            ]);

            if (array_key_exists('unit_bisnis_ids', $attributes)) {
                $this->syncUnitBisnisAccess($barang, (array) ($attributes['unit_bisnis_ids'] ?? []));
            }

            return $barang->fresh();
        });

        self::clearReferenceCache();

        return $updated;
    }

    private function syncUnitBisnisAccess(Barang $barang, array $unitBisnisIds): void
    {
        $targetUnitIds = array_values(array_unique(array_map('intval', $unitBisnisIds)));
        $stoks = Stok::query()
            ->where('barang_id', $barang->getKey())
            ->lockForUpdate()
            ->get();

        $unitNamesById = $stoks->isEmpty()
            ? collect()
            : UnitBisnis::query()
                ->whereIn('id', $stoks->pluck('unit_bisnis_id')->unique()->values())
                ->pluck('nama', 'id');

        foreach ($stoks as $stok) {
            $unitId = (int) $stok->unit_bisnis_id;
            if (in_array($unitId, $targetUnitIds, true) || ! $stok->is_aktif) {
                continue;
            }

            if ($this->hasOperationalTransactions([(int) $barang->getKey()], $unitId)) {
                $unitName = (string) ($unitNamesById->get($unitId) ?? "#{$unitId}");
                throw ValidationException::withMessages([
                    'unit_bisnis_ids' => "Akses unit bisnis '{$unitName}' tidak dapat dicabut karena barang masih memiliki stok atau riwayat transaksi.",
                ]);
            }

            $stok->update(['is_aktif' => false]);
        }

        foreach ($targetUnitIds as $unitBisnisId) {
            $existingStok = $stoks->first(
                static fn (Stok $item): bool => (int) $item->unit_bisnis_id === $unitBisnisId,
            );

            if ($existingStok instanceof Stok) {
                if (! $existingStok->is_aktif) {
                    $existingStok->update(['is_aktif' => true]);
                }
            } else {
                Stok::query()->create([
                    'unit_bisnis_id' => $unitBisnisId,
                    'barang_id' => $barang->getKey(),
                    'lokasi_id' => null,
                    'qty' => 0,
                    'minimum_stok' => 0,
                    'hpp_terakhir' => 0,
                    'is_aktif' => true,
                ]);
            }
        }
    }

    private function ensureUnitBisnisAccess(
        Barang $barang,
        array $unitBisnisIds,
        ?int $minimumStok = null,
        ?float $hppTerakhir = null,
    ): void {
        foreach ($unitBisnisIds as $unitBisnisId) {
            $existingStok = Stok::query()
                ->where('unit_bisnis_id', $unitBisnisId)
                ->where('barang_id', $barang->getKey())
                ->lockForUpdate()
                ->first();

            if ($existingStok instanceof Stok) {
                $updates = [];
                if (! $existingStok->is_aktif) {
                    $updates['is_aktif'] = true;
                }
                if ($minimumStok !== null) {
                    $updates['minimum_stok'] = $minimumStok;
                }
                if ($hppTerakhir !== null && $hppTerakhir > 0) {
                    $updates['hpp_terakhir'] = $hppTerakhir;
                }
                if ($updates !== []) {
                    $existingStok->update($updates);
                }

                continue;
            }

            Stok::query()->create([
                'unit_bisnis_id' => $unitBisnisId,
                'barang_id' => $barang->getKey(),
                'lokasi_id' => null,
                'qty' => 0,
                'minimum_stok' => $minimumStok ?? 0,
                'hpp_terakhir' => $hppTerakhir ?? 0,
                'is_aktif' => true,
            ]);
        }
    }

    public function toggle(Barang $barang): Barang
    {
        return DB::transaction(static function () use ($barang): Barang {
            $barang->update(['is_aktif' => ! $barang->is_aktif]);

            return $barang;
        });
    }

    public function delete(Barang $barang): string
    {
        return DB::transaction(function () use ($barang): string {
            $barangId = (int) $barang->getKey();

            if ($this->hasOperationalTransactions([$barangId])) {
                throw ValidationException::withMessages([
                    'master_barang' => 'Barang sudah digunakan dalam transaksi sehingga tidak dapat dihapus. Nonaktifkan barang tersebut.',
                ]);
            }

            Stok::query()->where('barang_id', $barangId)->delete();

            $name = $barang->nama;
            $barang->forceDelete();
            self::clearReferenceCache();

            return $name;
        });
    }

    public function hasOperationalTransactions(array $barangIds, ?int $unitBisnisId = null): bool
    {
        if (Stok::query()
            ->whereIn('barang_id', $barangIds)
            ->where('qty', '!=', 0)
            ->when($unitBisnisId !== null, static fn ($query) => $query->where('unit_bisnis_id', $unitBisnisId))
            ->exists()) {
            return true;
        }

        $directTable = [
            'mutasi_stoks' => 'unit_bisnis_id',
        ];
        foreach ($directTable as $table => $unitColumn) {
            if (DB::table($table)
                ->whereIn('barang_id', $barangIds)
                ->when($unitBisnisId !== null, static fn ($query) => $query->where($unitColumn, $unitBisnisId))
                ->exists()) {
                return true;
            }
        }

        $detailHeaders = [
            'detail_stok_opname' => ['stok_opname_id', 'stok_opnames', 'id', ['unit_bisnis_id']],
            'detail_penerimaans' => ['penerimaan_id', 'penerimaans', 'id', ['unit_bisnis_id']],
            'detail_pengeluarans' => ['pengeluaran_id', 'pengeluarans', 'id', ['unit_bisnis_id']],
            'detail_pengembalians' => ['pengembalian_id', 'pengembalians', 'id', ['unit_bisnis_id']],
        ];

        foreach ($detailHeaders as $detailTable => [$foreignKey, $headerTable, $headerKey, $unitColumns]) {
            $query = DB::table($detailTable.' as details')
                ->join($headerTable.' as headers', 'headers.'.$headerKey, '=', 'details.'.$foreignKey)
                ->whereIn('details.barang_id', $barangIds);

            if ($unitBisnisId !== null) {
                $query->where(static function ($subQuery) use ($unitColumns, $unitBisnisId): void {
                    foreach ($unitColumns as $index => $column) {
                        $method = $index === 0 ? 'where' : 'orWhere';
                        $subQuery->{$method}('headers.'.$column, $unitBisnisId);
                    }
                });
            }

            if ($query->exists()) {
                return true;
            }
        }

        return false;
    }

    public function readExcel(UploadedFile $file): array
    {
        return $this->importService()->readExcel($file);
    }

    public function analyzeRows(array $rows, array $unitBisnisIds = []): array
    {
        return $this->importService()->analyzeRows($rows, $unitBisnisIds);
    }

    public function confirmRows(array $rows, array $unitBisnisIds = []): array
    {
        return $this->importService()->confirmRows($rows, $unitBisnisIds, $this);
    }

    public function previewImportExcel(UploadedFile $file, int $userId, array $unitBisnisIds = []): array
    {
        return $this->importService()->previewExcel($file, $userId, $unitBisnisIds);
    }

    public function getImportPreview(string $token, int $userId): ?array
    {
        return $this->importService()->getPreview($token, $userId);
    }

    public function confirmImportPreview(string $token, int $userId, ?array $unitBisnisIds = null): array
    {
        return $this->importService()->confirmPreview($token, $userId, $unitBisnisIds, $this);
    }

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

    private function normalizeName(string $name): string
    {
        return Str::lower(Str::squish($name));
    }
}
