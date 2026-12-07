<?php

declare(strict_types=1);

namespace App\Services\MasterData;

use App\Imports\MasterBarangRowsImport;
use App\Models\Barang;
use App\Models\KategoriBarang;
use App\Models\MasterBarang;
use App\Models\Satuan;
use App\Models\Stok;
use Illuminate\Contracts\Cache\Repository as CacheRepository;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Maatwebsite\Excel\Exceptions\SheetNotFoundException;
use Maatwebsite\Excel\Facades\Excel;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Symfony\Component\HttpFoundation\File\UploadedFile;

final class MasterBarangImportService
{
    /** @return array{stream: resource, total: int} */
    public function readExcel(UploadedFile $file): array
    {
        $filePath = $file->getPathname();
        $worksheetNames = IOFactory::createReaderForFile($filePath)->listWorksheetNames($filePath);
        $worksheetName = collect($worksheetNames)->first(
            static fn (string $name): bool => Str::lower(Str::squish($name))
                === Str::lower(MasterBarangRowsImport::SHEET_NAME),
        );

        if (! is_string($worksheetName)) {
            throw ValidationException::withMessages([
                'file' => 'File tidak memiliki sheet bernama “Master Barang”. Gunakan template resmi.',
            ]);
        }

        $stream = tmpfile();

        if ($stream === false) {
            throw new \RuntimeException('Penyimpanan sementara untuk membaca file Excel tidak tersedia.');
        }

        $import = new MasterBarangRowsImport($stream, $worksheetName);
        $successful = false;

        try {
            Excel::import($import, $file);

            if ($import->rowCount() === 0) {
                throw ValidationException::withMessages([
                    'file' => 'Belum ada baris barang pada sheet Master Barang.',
                ]);
            }

            rewind($stream);
            $successful = true;

            return ['stream' => $stream, 'total' => $import->rowCount()];
        } catch (SheetNotFoundException) {
            throw ValidationException::withMessages([
                'file' => 'File tidak memiliki sheet bernama “Master Barang”. Gunakan template resmi.',
            ]);
        } finally {
            if (! $successful && is_resource($stream)) {
                fclose($stream);
            }
        }
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function readExcelRows(UploadedFile $file): array
    {
        $parsed = $this->readExcel($file);
        $stream = $parsed['stream'];
        $rows = [];

        try {
            while (($line = fgets($stream)) !== false) {
                $decoded = json_decode($line, true);

                if (is_array($decoded)) {
                    $rows[] = $decoded;
                }
            }
        } finally {
            if (is_resource($stream)) {
                fclose($stream);
            }
        }

        if ($rows === []) {
            throw ValidationException::withMessages([
                'file' => 'Belum ada baris barang pada sheet Master Barang.',
            ]);
        }

        return $rows;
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
    public function previewExcel(UploadedFile $file, int $userId, array $unitBisnisIds = []): array
    {
        $rows = $this->readExcelRows($file);
        $analysis = $this->analyzeRows($rows);
        $token = (string) Str::uuid();
        $resolvedUnitIds = array_values(array_unique(array_filter(array_map('intval', $unitBisnisIds), static fn (int $id): bool => $id > 0)));

        $payload = [
            'token' => $token,
            'file_name' => $file->getClientOriginalName(),
            'unit_bisnis_ids' => $resolvedUnitIds,
            'rows' => $analysis['rows'],
            'summary' => $analysis['summary'],
        ];

        $this->previewCacheStore()->put(
            $this->previewCacheKey($userId, $token),
            $payload,
            now()->addMinutes(30),
        );

        return $payload;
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
    public function getPreview(string $token, int $userId): ?array
    {
        $cached = $this->previewCacheStore()->get($this->previewCacheKey($userId, $token));

        return is_array($cached) ? $cached : null;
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
    public function confirmPreview(
        string $token,
        int $userId,
        ?array $unitBisnisIds = null,
        ?MasterBarangService $masterBarangService = null,
    ): array {
        $preview = $this->getPreview($token, $userId);

        if ($preview === null) {
            throw ValidationException::withMessages([
                'preview_token' => 'Sesi pratinjau impor sudah berakhir. Silakan unggah ulang file Excel Anda.',
            ]);
        }

        $allRows = $preview['rows'] ?? [];
        $validRows = array_values(array_filter(
            $allRows,
            static fn (array $row): bool => in_array($row['status'] ?? '', ['new', 'reused'], true),
        ));

        if ($validRows === []) {
            throw ValidationException::withMessages([
                'preview_token' => 'Tidak ada baris valid yang siap disimpan. Perbaiki data pada file Excel lalu unggah kembali.',
            ]);
        }

        $resolvedUnitIds = $unitBisnisIds ?? ($preview['unit_bisnis_ids'] ?? []);
        $result = $this->confirmRows($validRows, $resolvedUnitIds, $masterBarangService);

        if ($result['success_count'] > 0) {
            $this->previewCacheStore()->forget($this->previewCacheKey($userId, $token));
        }

        return [
            ...$result,
            'skipped_problem_count' => count($allRows) - count($validRows),
        ];
    }

    /**
     * @param  list<int|string>  $unitBisnisIds
     * @param  array{rows: list<array<string, mixed>>, summary: array<string, int>}  $analysis
     * @return array{
     *     token: string,
     *     file_name: string,
     *     unit_bisnis_ids: list<int>,
     *     rows: list<array<string, mixed>>,
     *     summary: array<string, int>
     * }
     */
    public function storeAnalyzedPreview(
        array $analysis,
        int $userId,
        array $unitBisnisIds = [],
        string $fileName = 'Data Tabel',
        ?string $existingToken = null,
    ): array {
        $token = is_string($existingToken) && Str::isUuid($existingToken)
            ? $existingToken
            : (string) Str::uuid();
        $resolvedUnitIds = array_values(array_unique(array_filter(array_map('intval', $unitBisnisIds), static fn (int $id): bool => $id > 0)));

        $payload = [
            'token' => $token,
            'file_name' => $fileName,
            'unit_bisnis_ids' => $resolvedUnitIds,
            'rows' => $analysis['rows'],
            'summary' => $analysis['summary'],
        ];

        $this->previewCacheStore()->put(
            $this->previewCacheKey($userId, $token),
            $payload,
            now()->addMinutes(30),
        );

        return $payload;
    }

    public function forgetPreview(string $token, int $userId): void
    {
        $this->previewCacheStore()->forget($this->previewCacheKey($userId, $token));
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
    public function confirmGridRows(
        array $rows,
        int $userId,
        array $unitBisnisIds,
        ?string $previewToken = null,
        ?MasterBarangService $masterBarangService = null,
    ): array {
        $analysis = $this->analyzeRows($rows);
        $analyzedRows = $analysis['rows'];

        $nonBlankRows = array_values(array_filter(
            $analyzedRows,
            static fn (array $row): bool => ($row['status'] ?? '') !== 'ignored',
        ));

        if ($nonBlankRows === []) {
            throw ValidationException::withMessages([
                'rows' => 'Isi setidaknya satu baris barang pada tabel sebelum menyimpan.',
            ]);
        }

        $hasProblems = collect($nonBlankRows)->contains(
            static fn (array $row): bool => in_array($row['status'] ?? '', ['duplicate', 'conflict', 'invalid'], true),
        );
        $validRows = array_values(array_filter(
            $nonBlankRows,
            static fn (array $row): bool => in_array($row['status'] ?? '', ['new', 'reused'], true),
        ));

        if ($hasProblems || $validRows === []) {
            $stored = $this->storeAnalyzedPreview(
                ['rows' => $nonBlankRows, 'summary' => $analysis['summary']],
                $userId,
                $unitBisnisIds,
                'Tempel / Impor Excel',
                $previewToken,
            );

            return [
                'blocked' => true,
                'preview_token' => $stored['token'],
                'message' => $hasProblems
                    ? 'Masih ada baris bermasalah (duplikat, konflik, atau data belum lengkap). Perbaiki atau klik Hapus pada baris tersebut sebelum menyimpan.'
                    : 'Semua baris pada tabel sudah terdaftar di Master Barang / Unit Bisnis.',
            ];
        }

        $result = $this->confirmRows($validRows, $unitBisnisIds, $masterBarangService);

        if ($result['success_count'] > 0 && is_string($previewToken) && $previewToken !== '') {
            $this->forgetPreview($previewToken, $userId);
        }

        return [
            'blocked' => false,
            'result' => [
                ...$result,
                'skipped_registered_count' => count($nonBlankRows) - count($validRows),
            ],
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @param  list<string>  $scopes
     * @return array{rows: list<array<string, mixed>>, summary: array<string, int>}
     */
    public function analyzeRows(array $rows, array $scopes = ['unit_bisnis']): array
    {
        $analysisByScope = collect($scopes)
            ->map(fn (string $scope): array => $this->analyzeRowsForScope($rows, $scope)['rows'])
            ->values();
        $firstRows = $analysisByScope->first() ?? [];
        $summary = [
            'total' => count($firstRows),
            'new' => 0,
            'reused' => 0,
            'registered' => 0,
            'duplicate' => 0,
            'conflict' => 0,
            'invalid' => 0,
            'ignored' => 0,
        ];
        $results = [];

        foreach ($firstRows as $index => $firstRow) {
            $targetRows = $analysisByScope
                ->map(static fn (array $scopeRows): array => $scopeRows[$index])
                ->all();
            $statuses = array_column($targetRows, 'status');
            $identityBlockedRows = array_values(array_filter(
                $targetRows,
                static fn (array $row): bool => $row['_identity_blocked'],
            ));
            $rowsForNotes = $identityBlockedRows !== [] ? $identityBlockedRows : $targetRows;
            $issues = array_values(array_unique(array_merge(...array_column($rowsForNotes, 'issues'))));
            $preparationNotes = $identityBlockedRows === []
                ? array_values(array_unique(array_merge(...array_column($targetRows, 'preparation_notes'))))
                : [];
            $targetReferences = [];

            foreach (array_values($scopes) as $targetIndex => $scope) {
                $targetReferences[] = [
                    'scope' => $scope,
                    'kategori_id' => $targetRows[$targetIndex]['kategori_id'],
                    'satuan_id' => $targetRows[$targetIndex]['satuan_id'],
                ];
            }

            $status = match (true) {
                in_array('conflict', $statuses, true) => 'conflict',
                in_array('invalid', $statuses, true) => 'invalid',
                in_array('duplicate', $statuses, true) => 'duplicate',
                in_array('ignored', $statuses, true) => 'ignored',
                count(array_filter($statuses, static fn (string $itemStatus): bool => $itemStatus !== 'registered')) === 0 => 'registered',
                in_array('new', $statuses, true) => 'new',
                default => 'reused',
            };

            $summary[$status]++;
            unset($firstRow['_identity_blocked']);
            $results[] = [
                ...$firstRow,
                'target_references' => $targetReferences,
                'status' => $status,
                'status_label' => $this->statusLabel($status),
                'issues' => array_values(array_unique($issues)),
                'preparation_notes' => $preparationNotes,
            ];
        }

        return ['rows' => $results, 'summary' => $summary];
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @param  list<int|string>  $unitBisnisIds
     * @return array{rows: list<array<string, mixed>>, success_count: int, skipped_count: int, registered_warehouse_count: int}
     */
    public function confirmRows(
        array $rows,
        array $unitBisnisIds = [],
        ?MasterBarangService $masterBarangService = null,
    ): array {
        $scopes = ['unit_bisnis'];
        $targetUnitBisnisIds = array_values(array_unique(array_filter(array_map('intval', $unitBisnisIds), static fn (int $id): bool => $id > 0)));
        $analysis = $this->analyzeRows($rows, $scopes);
        $resultRows = $analysis['rows'];
        $successCount = 0;
        $registeredWarehouseCount = 0;

        if (collect($resultRows)->contains(
            static fn (array $row): bool => ! in_array($row['status'], ['new', 'reused'], true),
        )) {
            return [
                'rows' => $resultRows,
                'success_count' => 0,
                'skipped_count' => count($resultRows),
                'registered_warehouse_count' => 0,
            ];
        }

        DB::transaction(function () use ($scopes, $targetUnitBisnisIds, &$resultRows, &$successCount, &$registeredWarehouseCount): void {
            $createdCategories = [];
            $createdUnits = [];

            $activeRows = array_filter(
                $resultRows,
                static fn (array $row): bool => in_array($row['status'], ['new', 'reused'], true),
            );
            $categoryIds = collect($activeRows)
                ->flatMap(static fn (array $row): array => array_column($row['target_references'] ?? [], 'kategori_id'))
                ->filter()
                ->unique()
                ->values();
            $unitIds = collect($activeRows)
                ->flatMap(static fn (array $row): array => array_column($row['target_references'] ?? [], 'satuan_id'))
                ->filter()
                ->unique()
                ->values();
            $codes = collect($activeRows)->pluck('kode_barang')->filter()->unique()->values();

            $categoriesById = $categoryIds->isEmpty()
                ? collect()
                : KategoriBarang::query()->whereIn('id', $categoryIds)->get()->keyBy('id');
            $unitsById = $unitIds->isEmpty()
                ? collect()
                : Satuan::query()->whereIn('id', $unitIds)->get()->keyBy('id');
            $mastersByCode = $codes->isEmpty()
                ? collect()
                : MasterBarang::withTrashed()
                    ->with(['kategori:id,nama', 'satuan:id,nama'])
                    ->whereIn(DB::raw('UPPER(TRIM(kode))'), $codes)
                    ->lockForUpdate()
                    ->get()
                    ->keyBy(static fn (MasterBarang $master): string => strtoupper(trim((string) $master->kode)));
            $masterIds = $mastersByCode->pluck('id')->filter()->values();

            $existingBarangs = ($scopes === [] || ($codes->isEmpty() && $masterIds->isEmpty()))
                ? collect()
                : Barang::withTrashed()
                    ->whereIn('scope', $scopes)
                    ->where(static function (Builder $query) use ($codes, $masterIds): void {
                        if ($codes->isNotEmpty()) {
                            $query->whereIn(DB::raw('UPPER(TRIM(kode))'), $codes);
                        }
                        if ($masterIds->isNotEmpty()) {
                            $method = $codes->isNotEmpty() ? 'orWhereIn' : 'whereIn';
                            $query->{$method}('master_barang_id', $masterIds);
                        }
                    })
                    ->get(['id', 'scope', 'master_barang_id', 'kode', 'deleted_at']);

            $barangsByScopeCode = [];
            $barangsByScopeMaster = [];
            foreach ($existingBarangs as $existingBarang) {
                $normalizedBarangCode = strtoupper(trim((string) $existingBarang->kode));
                $barangsByScopeCode[$existingBarang->scope][$normalizedBarangCode] ??= [];
                $barangsByScopeCode[$existingBarang->scope][$normalizedBarangCode][] = $existingBarang;
                if ($existingBarang->master_barang_id !== null) {
                    $barangsByScopeMaster[$existingBarang->scope][(int) $existingBarang->master_barang_id] = $existingBarang;
                }
            }

            $stokUpserts = [];
            $now = now();

            foreach ($resultRows as &$row) {
                if (! in_array($row['status'], ['new', 'reused'], true)) {
                    continue;
                }

                $firstResolvedUnit = null;
                foreach ($row['target_references'] as &$targetReference) {
                    $category = $targetReference['kategori_id'] !== null
                        ? ($categoriesById->get($targetReference['kategori_id']) ?? KategoriBarang::query()->findOrFail($targetReference['kategori_id']))
                        : $this->resolveImportCategory($row['kategori'], $createdCategories);
                    $unit = $targetReference['satuan_id'] !== null
                        ? ($unitsById->get($targetReference['satuan_id']) ?? Satuan::query()->findOrFail($targetReference['satuan_id']))
                        : $this->resolveImportUnit($row['satuan'], $row['satuan_kode'], $createdUnits);
                    $firstResolvedUnit ??= $unit;
                    $targetReference['kategori_id'] = $category->id;
                    $targetReference['satuan_id'] = $unit->id;
                }
                unset($targetReference);

                $firstTargetReference = $row['target_references'][0];
                $row['kategori_id'] = $firstTargetReference['kategori_id'];
                $row['satuan_id'] = $firstTargetReference['satuan_id'];
                $row['satuan'] = $firstResolvedUnit?->nama ?? $row['satuan'];
                $row['satuan_kode'] = $firstResolvedUnit?->kode ?? $row['satuan_kode'];
                $row['preparation_notes'] = [];

                $master = $mastersByCode->get($row['kode_barang']);

                if ($master instanceof MasterBarang && ($master->trashed() || ! $master->is_aktif)) {
                    throw ValidationException::withMessages([
                        'rows' => "Barang pada baris {$row['line']} berubah setelah diperiksa. Tidak ada data yang disimpan; periksa ulang seluruh data.",
                    ]);
                }

                if ($master instanceof MasterBarang) {
                    $sameDetails = $this->normalizeName($master->nama) === $this->normalizeName($row['nama_barang'])
                        && $this->normalizeName((string) $master->kategori?->nama) === $this->normalizeName($row['kategori'])
                        && $this->normalizeName((string) $master->satuan?->nama) === $this->normalizeName($row['satuan']);

                    if (! $sameDetails) {
                        throw ValidationException::withMessages([
                            'rows' => "Data barang pada baris {$row['line']} berubah setelah diperiksa. Tidak ada data yang disimpan; periksa ulang seluruh data.",
                        ]);
                    }
                }

                $codeUsedByAnotherItem = collect($scopes)->contains(
                    static function (string $scope) use ($barangsByScopeCode, $row, $master): bool {
                        $matches = $barangsByScopeCode[$scope][$row['kode_barang']] ?? [];
                        foreach ($matches as $candidate) {
                            if (! $master instanceof MasterBarang || (int) $candidate->master_barang_id !== (int) $master->id) {
                                return true;
                            }
                        }

                        return false;
                    },
                );

                if ($codeUsedByAnotherItem) {
                    throw ValidationException::withMessages([
                        'rows' => "Kode barang pada baris {$row['line']} sudah digunakan oleh barang lain. Tidak ada data yang disimpan; periksa ulang seluruh data.",
                    ]);
                }

                if (! $master instanceof MasterBarang) {
                    $master = MasterBarang::query()->create([
                        'kode' => strtoupper(trim((string) $row['kode_barang'])),
                        'nama' => trim((string) $row['nama_barang']),
                        'kategori_id' => $row['kategori_id'],
                        'satuan_id' => $row['satuan_id'],
                        'harga_satuan' => 0,
                        'deskripsi' => $row['deskripsi'] !== '' ? $row['deskripsi'] : null,
                        'foto_path' => null,
                        'is_aktif' => true,
                    ]);
                    $mastersByCode->put($master->kode, $master);
                }

                $existingBarang = $barangsByScopeMaster['unit_bisnis'][(int) $master->id] ?? null;

                if ($existingBarang instanceof Barang) {
                    if ($existingBarang->trashed()) {
                        $existingBarang->restore();
                        $existingBarang->update([
                            'kategori_id' => $row['kategori_id'],
                            'satuan_id' => $row['satuan_id'],
                            'kode' => $master->kode,
                            'nama' => $master->nama,
                            'deskripsi' => $master->deskripsi,
                            'is_aktif' => true,
                        ]);
                    }
                    $registeredBarang = $existingBarang;
                } else {
                    $registeredBarang = Barang::query()->create([
                        'scope' => 'unit_bisnis',
                        'master_barang_id' => $master->id,
                        'kategori_id' => $row['kategori_id'],
                        'satuan_id' => $row['satuan_id'],
                        'kode' => $master->kode,
                        'nama' => $master->nama,
                        'minimum_stok' => 0,
                        'harga_satuan' => 0,
                        'deskripsi' => $master->deskripsi,
                        'foto_path' => null,
                        'is_aktif' => true,
                    ]);
                    $barangsByScopeMaster['unit_bisnis'][(int) $master->id] = $registeredBarang;
                }

                foreach ($targetUnitBisnisIds as $unitBisnisId) {
                    $stokUpserts[] = [
                        'unit_bisnis_id' => $unitBisnisId,
                        'barang_id' => $registeredBarang->getKey(),
                        'qty' => 0,
                        'minimum_stok' => 0,
                        'hpp_terakhir' => 0,
                        'is_aktif' => true,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ];
                }

                $row['status'] = 'imported';
                $row['status_label'] = 'Berhasil diimpor';
                $row['issues'] = [];
                $successCount++;
                $registeredWarehouseCount += count($targetUnitBisnisIds);
            }
            unset($row);

            if ($stokUpserts !== []) {
                Stok::query()->upsert(
                    $stokUpserts,
                    ['unit_bisnis_id', 'barang_id'],
                    ['is_aktif', 'updated_at'],
                );
            }
        });

        MasterBarangService::clearReferenceCache();

        return [
            'rows' => $resultRows,
            'success_count' => $successCount,
            'skipped_count' => count($resultRows) - $successCount,
            'registered_warehouse_count' => $registeredWarehouseCount,
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return array{rows: list<array<string, mixed>>, summary: array<string, int>}
     */
    private function analyzeRowsForScope(array $rows, string $scope): array
    {
        $normalizedRows = $this->normalizeRows($rows);
        $codesByName = [];

        foreach ($normalizedRows as $candidateRow) {
            if ($this->isBlank($candidateRow) || $this->validateIdentityRow($candidateRow) !== []) {
                continue;
            }

            $normalizedName = $this->normalizeName($candidateRow['nama_barang']);
            $normalizedCode = strtoupper(trim($candidateRow['kode_barang']));
            $codesByName[$normalizedName][$normalizedCode] = true;
        }

        $codes = collect($normalizedRows)
            ->pluck('kode_barang')
            ->filter()
            ->unique()
            ->values();
        $names = collect(array_keys($codesByName));

        $categories = KategoriBarang::withTrashed()
            ->get(['id', 'nama', 'is_aktif', 'deleted_at'])
            ->groupBy(fn (KategoriBarang $category): string => $this->normalizeName($category->nama));

        $units = Satuan::withTrashed()
            ->get(['id', 'kode', 'nama', 'is_aktif', 'deleted_at']);

        $masters = $codes->isEmpty()
            ? collect()
            : MasterBarang::withTrashed()
                ->with(['kategori:id,nama', 'satuan:id,nama'])
                ->whereIn(DB::raw('UPPER(TRIM(kode))'), $codes)
                ->get()
                ->keyBy(static fn (MasterBarang $master): string => strtoupper(trim((string) $master->kode)));
        $mastersByName = $names->isEmpty()
            ? collect()
            : MasterBarang::withTrashed()
                ->whereIn(DB::raw('LOWER(TRIM(nama))'), $names)
                ->get(['id', 'kode', 'nama'])
                ->groupBy(fn (MasterBarang $master): string => $this->normalizeName($master->nama));
        $masterIds = $masters->pluck('id');

        $registeredBarangs = $masterIds->isEmpty()
            ? collect()
            : Barang::withTrashed()
                ->where('scope', $scope)
                ->whereIn('master_barang_id', $masterIds)
                ->get(['id', 'master_barang_id', 'kode', 'deleted_at'])
                ->keyBy('master_barang_id');

        $localCodes = $codes->isEmpty()
            ? collect()
            : Barang::withTrashed()
                ->where('scope', $scope)
                ->whereIn(DB::raw('UPPER(TRIM(kode))'), $codes)
                ->get(['kode', 'master_barang_id'])
                ->keyBy(static fn (Barang $barang): string => strtoupper(trim((string) $barang->kode)));

        $seenCodes = [];
        $results = [];
        $summary = [
            'total' => count($normalizedRows),
            'new' => 0,
            'reused' => 0,
            'registered' => 0,
            'duplicate' => 0,
            'conflict' => 0,
            'invalid' => 0,
            'ignored' => 0,
        ];

        foreach ($normalizedRows as $row) {
            $code = $row['kode_barang'];
            $issues = $this->validateIdentityRow($row);
            $identityBlocked = false;
            $master = null;
            $category = null;
            $unit = null;
            $unitCandidate = ['kode' => '', 'nama' => $row['satuan']];
            if ($this->isBlank($row)) {
                $status = 'ignored';
            } elseif ($issues !== []) {
                $issues = [...$issues, ...$this->validateDetailsRow($row)];
                $status = 'invalid';
                $identityBlocked = true;
            } elseif (isset($seenCodes[$code])) {
                $status = 'duplicate';
                $issues[] = "Kode barang ini sudah muncul di baris {$seenCodes[$code]}.";
                $identityBlocked = true;
            } else {
                $seenCodes[$code] = $row['line'];
                $master = $masters->get($code);
                $localCode = $localCodes->get($code);

                if ($localCode instanceof Barang && (! $master || (int) $localCode->master_barang_id !== (int) $master->id)) {
                    $status = 'conflict';
                    $issues[] = "Kode '{$code}' sudah dipakai barang lain di gudang.";
                    $identityBlocked = true;
                } else {
                    $normalizedName = $this->normalizeName($row['nama_barang']);
                    $sameNameMasterExists = $mastersByName
                        ->get($normalizedName)
                        ?->contains(
                            fn (MasterBarang $candidate): bool => strtoupper(trim((string) $candidate->kode))
                                !== strtoupper(trim($code)),
                        ) ?? false;
                    $differentCodeInImport = count($codesByName[$normalizedName] ?? []) > 1;

                    if ($sameNameMasterExists) {
                        $status = 'conflict';
                        $issues[] = 'Nama barang yang sama ditemukan dengan kode barang berbeda. Periksa data barang sebelum mengimpor.';
                        $identityBlocked = true;
                    } elseif ($differentCodeInImport) {
                        $status = 'conflict';
                        $issues[] = "Nama '{$row['nama_barang']}' duplikat di tabel dengan kode lain (huruf besar/kecil dianggap sama).";
                        $identityBlocked = true;
                    } elseif ($master instanceof MasterBarang && ($master->trashed() || ! $master->is_aktif)) {
                        $status = 'conflict';
                        $issues[] = "Kode '{$code}' milik master nonaktif/dihapus ({$master->nama}).";
                        $identityBlocked = true;
                    } elseif (
                        $master instanceof MasterBarang
                        && $this->normalizeName($master->nama) !== $this->normalizeName($row['nama_barang'])
                    ) {
                        $status = 'conflict';
                        $issues[] = "Kode '{$code}' di master bernama '{$master->nama}'.";
                        $identityBlocked = true;
                    } else {
                        $status = 'new';
                    }
                }
            }

            $preparationNotes = [];
            if (! $this->isBlank($row) && ! $identityBlocked && $status === 'new') {
                $issues = [...$issues, ...$this->validateDetailsRow($row)];
                $category = $categories->get($this->normalizeName($row['kategori']))
                    ?->first(fn (KategoriBarang $candidate): bool => $candidate->is_aktif && ! $candidate->trashed());
                $inactiveCategory = $categories->get($this->normalizeName($row['kategori']))
                    ?->first(fn (KategoriBarang $candidate): bool => ! $candidate->is_aktif || $candidate->trashed());
                $unitCandidate = $this->normalizeImportUnit($row['satuan']);
                $unit = $units->first(fn (Satuan $candidate): bool => $candidate->is_aktif
                    && ! $candidate->trashed()
                    && (
                        $this->normalizeName($candidate->nama) === $this->normalizeName($row['satuan'])
                        || mb_strtoupper(trim($candidate->kode)) === mb_strtoupper(trim($row['satuan']))
                    )) ?? $units->first(fn (Satuan $candidate): bool => $candidate->is_aktif
                        && ! $candidate->trashed()
                        && mb_strtoupper(trim($candidate->kode)) === mb_strtoupper($unitCandidate['kode'])
                        && $this->normalizeName($candidate->nama) === $this->normalizeName($unitCandidate['nama']));
                $inactiveUnit = $units->first(fn (Satuan $candidate): bool => (
                    ! $candidate->is_aktif
                    || $candidate->trashed()
                ) && (
                    $this->normalizeName($candidate->nama) === $this->normalizeName($row['satuan'])
                    || mb_strtoupper(trim($candidate->kode)) === mb_strtoupper(trim($row['satuan']))
                    || (
                        mb_strtoupper(trim($candidate->kode)) === mb_strtoupper($unitCandidate['kode'])
                        && $this->normalizeName($candidate->nama) === $this->normalizeName($unitCandidate['nama'])
                    )
                ));
                $unitCodeConflict = $units->first(fn (Satuan $candidate): bool => $candidate->is_aktif
                    && ! $candidate->trashed()
                    && mb_strtoupper(trim($candidate->kode)) === mb_strtoupper($unitCandidate['kode'])
                    && $this->normalizeName($candidate->nama) !== $this->normalizeName($unitCandidate['nama'])
                    && $this->normalizeName($candidate->nama) !== $this->normalizeName($row['satuan'])
                    && mb_strtoupper(trim($candidate->kode)) !== mb_strtoupper(trim($row['satuan'])));

                if ($issues === [] && $inactiveCategory instanceof KategoriBarang && ! $category instanceof KategoriBarang) {
                    $issues[] = "Kategori “{$row['kategori']}” sedang nonaktif.";
                }

                if ($issues === [] && $inactiveUnit instanceof Satuan && ! $unit instanceof Satuan) {
                    $issues[] = "Satuan “{$row['satuan']}” sedang nonaktif.";
                }

                if ($issues === [] && $unitCodeConflict instanceof Satuan && ! $unit instanceof Satuan) {
                    $issues[] = "Kode satuan “{$unitCandidate['kode']}” sudah dipakai “{$unitCodeConflict->nama}”.";
                }

                if ($issues === [] && $unitCandidate['kode'] === '') {
                    $issues[] = 'Satuan tidak valid; gunakan nama atau singkatan satuan.';
                }

                if ($issues === [] && ! $unit instanceof Satuan && mb_strlen($unitCandidate['kode']) > 20) {
                    $issues[] = 'Kode satuan otomatis melebihi 20 karakter; persingkat nama satuan.';
                }

                if ($issues !== []) {
                    $status = 'invalid';
                } elseif ($master instanceof MasterBarang) {
                    $unitName = $unit instanceof Satuan ? $unit->nama : $unitCandidate['nama'];
                    $mismatchParts = [];
                    if ($this->normalizeName((string) $master->kategori?->nama) !== $this->normalizeName($row['kategori'])) {
                        $mismatchParts[] = "Kategori master: '{$master->kategori?->nama}'";
                    }
                    if ($this->normalizeName((string) $master->satuan?->nama) !== $this->normalizeName($unitName)) {
                        $mismatchParts[] = "Satuan master: '{$master->satuan?->nama}'";
                    }

                    if ($mismatchParts !== []) {
                        $status = 'conflict';
                        $issues[] = "Kode '{$code}' beda dengan master (".implode(', ', $mismatchParts).').';
                    } else {
                        $registered = $registeredBarangs->get($master->id);
                        if ($registered instanceof Barang && ! $registered->trashed()) {
                            $status = 'registered';
                            $preparationNotes[] = 'Barang sudah terdaftar di katalog & unit bisnis; akan dilewati saat simpan.';
                        } else {
                            $status = 'reused';
                        }
                    }
                }
            }

            if ($category instanceof KategoriBarang) {
                $categoryId = $category->id;
                $categoryName = $category->nama;
            } else {
                $categoryId = null;
                $categoryName = null;
                if ($issues === [] && ! $this->isBlank($row)) {
                    $preparationNotes[] = "Kategori “{$row['kategori']}” akan dibuat saat data disimpan.";
                }
            }
            if ($unit instanceof Satuan) {
                $unitId = $unit->id;
                $unitName = $unit->nama;
                $unitCode = $unit->kode;
            } else {
                $unitId = null;
                $unitName = $unitCandidate['nama'];
                $unitCode = $unitCandidate['kode'];
                if ($issues === [] && ! $this->isBlank($row)) {
                    $preparationNotes[] = "Satuan baru akan dibuat: {$unitName} ({$unitCode}).";
                }
            }
            $summary[$status]++;
            $results[] = [
                ...$row,
                'satuan' => $unitName,
                'kategori_id' => $categoryId,
                'satuan_id' => $unitId,
                'satuan_kode' => $unitCode,
                'kategori_nama' => $categoryName,
                'satuan_nama' => $unitName,
                'preparation_notes' => $preparationNotes,
                'status' => $status,
                'status_label' => $this->statusLabel($status),
                'issues' => $issues,
                '_identity_blocked' => $identityBlocked,
            ];
        }

        return ['rows' => $results, 'summary' => $summary];
    }

    /**
     * @param  array<string, KategoriBarang>  $createdCategories
     */
    private function resolveImportCategory(string $name, array &$createdCategories): KategoriBarang
    {
        $normalizedName = $this->normalizeName($name);
        if (isset($createdCategories[$normalizedName])) {
            return $createdCategories[$normalizedName];
        }

        $category = KategoriBarang::withTrashed()
            ->whereRaw('LOWER(nama) = ?', [$normalizedName])
            ->first();

        if ($category instanceof KategoriBarang) {
            if (! $category->is_aktif || $category->trashed()) {
                throw ValidationException::withMessages([
                    'rows' => "Kategori “{$name}” sudah tidak aktif. Tidak ada data yang disimpan; aktifkan kategori lalu periksa ulang.",
                ]);
            }

            return $createdCategories[$normalizedName] = $category;
        }

        return $createdCategories[$normalizedName] = KategoriBarang::create([
            'nama' => trim($name),
            'is_aktif' => true,
        ]);
    }

    /**
     * @param  array<string, Satuan>  $createdUnits
     */
    private function resolveImportUnit(string $name, string $code, array &$createdUnits): Satuan
    {
        $normalizedCode = mb_strtolower(trim($code));
        if (isset($createdUnits[$normalizedCode])) {
            return $createdUnits[$normalizedCode];
        }

        $unit = Satuan::withTrashed()
            ->whereRaw('UPPER(kode) = ?', [mb_strtoupper($normalizedCode)])
            ->first();

        if ($unit instanceof Satuan) {
            if (
                ! $unit->is_aktif
                || $unit->trashed()
                || $this->normalizeName($unit->nama) !== $this->normalizeName($name)
            ) {
                throw ValidationException::withMessages([
                    'rows' => "Kode satuan “{$code}” sudah digunakan atau tidak aktif. Tidak ada data yang disimpan; periksa ulang satuan.",
                ]);
            }

            return $createdUnits[$normalizedCode] = $unit;
        }

        $sameName = Satuan::withTrashed()
            ->whereRaw('LOWER(nama) = ?', [$this->normalizeName($name)])
            ->first();

        if ($sameName instanceof Satuan) {
            if (! $sameName->is_aktif || $sameName->trashed()) {
                throw ValidationException::withMessages([
                    'rows' => "Satuan “{$name}” sudah tidak aktif. Tidak ada data yang disimpan; aktifkan satuan lalu periksa ulang.",
                ]);
            }

            return $createdUnits[$normalizedCode] = $sameName;
        }

        return $createdUnits[$normalizedCode] = Satuan::create([
            'kode' => $normalizedCode,
            'nama' => trim($name),
            'is_aktif' => true,
        ]);
    }

    /**
     * @return array{kode: string, nama: string}
     */
    private function normalizeImportUnit(string $value): array
    {
        return SatuanService::normalizeInput($value);
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return list<array{line: int, kode_barang: string, nama_barang: string, kategori: string, satuan: string, deskripsi: string}>
     */
    private function normalizeRows(array $rows): array
    {
        return array_map(static fn (array $row, int $index): array => [
            'line' => (int) ($row['line'] ?? $index + 1),
            'kode_barang' => strtoupper(trim((string) ($row['kode_barang'] ?? ''))),
            'nama_barang' => trim((string) ($row['nama_barang'] ?? '')),
            'kategori' => trim((string) ($row['kategori'] ?? '')),
            'satuan' => trim((string) ($row['satuan'] ?? '')),
            'deskripsi' => trim((string) ($row['deskripsi'] ?? '')),
        ], array_values($rows), array_keys($rows));
    }

    /**
     * @param  array{line: int, kode_barang: string, nama_barang: string, kategori: string, satuan: string, deskripsi: string}  $row
     * @return list<string>
     */
    private function validateIdentityRow(array $row): array
    {
        if ($this->isBlank($row)) {
            return [];
        }

        $messages = [
            'kode_barang.required' => 'Kode barang wajib diisi.',
            'kode_barang.max' => 'Kode barang maksimal 50 karakter.',
            'nama_barang.required' => 'Nama barang wajib diisi.',
            'nama_barang.max' => 'Nama barang maksimal 255 karakter.',
        ];

        $validator = Validator::make($row, [
            'kode_barang' => ['required', 'string', 'max:50'],
            'nama_barang' => ['required', 'string', 'max:255'],
        ], $messages);

        return array_values($validator->errors()->all());
    }

    /**
     * @param  array{line: int, kode_barang: string, nama_barang: string, kategori: string, satuan: string, deskripsi: string}  $row
     * @return list<string>
     */
    private function validateDetailsRow(array $row): array
    {
        $messages = [
            'kategori.required' => 'Kategori wajib diisi.',
            'kategori.max' => 'Nama kategori maksimal 100 karakter.',
            'satuan.required' => 'Satuan wajib diisi.',
            'satuan.max' => 'Nama satuan maksimal 100 karakter.',
            'deskripsi.max' => 'Deskripsi maksimal 10.000 karakter.',
        ];

        $validator = Validator::make($row, [
            'kategori' => ['required', 'string', 'max:100'],
            'satuan' => ['required', 'string', 'max:100'],
            'deskripsi' => ['nullable', 'string', 'max:10000'],
        ], $messages);

        return array_values($validator->errors()->all());
    }

    /** @param array<string, mixed> $row */
    private function isBlank(array $row): bool
    {
        return collect($row)
            ->except('line')
            ->every(static fn (mixed $value): bool => trim((string) $value) === '');
    }

    private function normalizeName(string $name): string
    {
        return Str::lower(Str::squish($name));
    }

    private function statusLabel(string $status): string
    {
        return match ($status) {
            'new' => 'Siap (Baru)',
            'reused' => 'Siap (Master ada)',
            'registered' => 'Barang sudah ada',
            'duplicate' => 'Barang duplikat',
            'conflict' => 'Bentrok / duplikat',
            'invalid' => 'Belum lengkap',
            'ignored' => 'Baris kosong',
            default => 'Status tidak diketahui',
        };
    }

    private function previewCacheStore(): CacheRepository
    {
        $defaultStore = config('cache.default');

        if ($defaultStore === 'array' && ! app()->environment('testing')) {
            return Cache::store('database');
        }

        return Cache::store();
    }

    private function previewCacheKey(int $userId, string $token): string
    {
        return "master_barang_import_preview:{$userId}:{$token}";
    }
}
