<?php

declare(strict_types=1);

namespace App\Services\MasterData;

use App\Imports\MasterBarangRowsImport;
use App\Models\Barang;
use App\Models\KategoriBarang;
use App\Models\Satuan;
use Illuminate\Contracts\Cache\Repository as CacheRepository;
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

    public function previewExcel(UploadedFile $file, int $userId, array $unitBisnisIds = []): array
    {
        $rows = $this->readExcelRows($file);
        $analysis = $this->analyzeRows($rows, $unitBisnisIds);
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

    public function getPreview(string $token, int $userId): ?array
    {
        $cached = $this->previewCacheStore()->get($this->previewCacheKey($userId, $token));

        return is_array($cached) ? $cached : null;
    }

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

    public function confirmGridRows(
        array $rows,
        int $userId,
        array $unitBisnisIds,
        ?string $previewToken = null,
        ?MasterBarangService $masterBarangService = null,
    ): array {
        $analysis = $this->analyzeRows($rows, $unitBisnisIds);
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

        $hasNotReadyRows = collect($nonBlankRows)->contains(
            static fn (array $row): bool => ! in_array($row['status'] ?? '', ['new', 'reused'], true),
        );
        $validRows = array_values(array_filter(
            $nonBlankRows,
            static fn (array $row): bool => in_array($row['status'] ?? '', ['new', 'reused'], true),
        ));

        if ($hasNotReadyRows || $validRows === []) {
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
                'message' => 'Masih ada baris yang belum siap disimpan (duplikat, barang sudah ada, bentrok, atau belum lengkap). Perbaiki atau klik Hapus pada baris tersebut terlebih dahulu.',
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

    public function analyzeRows(array $rows, array $unitBisnisIds = []): array
    {
        $scopeAnalysis = $this->analyzeRowsForScope($rows, $unitBisnisIds);
        $results = [];

        foreach ($scopeAnalysis['rows'] as $row) {
            unset($row['_identity_blocked']);
            $row['target_references'] = [[
                'kategori_id' => $row['kategori_id'],
                'satuan_id' => $row['satuan_id'],
            ]];
            $results[] = $row;
        }

        return [
            'rows' => $results,
            'summary' => $scopeAnalysis['summary'],
        ];
    }

    public function confirmRows(
        array $rows,
        array $unitBisnisIds = [],
        ?MasterBarangService $masterBarangService = null,
    ): array {
        $targetUnitBisnisIds = array_values(array_unique(array_filter(array_map('intval', $unitBisnisIds), static fn (int $id): bool => $id > 0)));
        if ($targetUnitBisnisIds === []) {
            throw ValidationException::withMessages([
                'unit_bisnis_ids' => 'Pilih minimal satu Unit Bisnis untuk akses barang.',
            ]);
        }

        $resolvedMasterBarangService = $masterBarangService ?? app(MasterBarangService::class);
        $analysis = $this->analyzeRows($rows, $targetUnitBisnisIds);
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

        DB::transaction(function () use ($targetUnitBisnisIds, $resolvedMasterBarangService, &$resultRows, &$successCount, &$registeredWarehouseCount): void {
            $createdCategories = [];
            $createdUnits = [];

            foreach ($resultRows as &$row) {
                if (! in_array($row['status'], ['new', 'reused'], true)) {
                    continue;
                }

                $targetReference = $row['target_references'][0] ?? [
                    'kategori_id' => $row['kategori_id'] ?? null,
                    'satuan_id' => $row['satuan_id'] ?? null,
                ];
                $category = $targetReference['kategori_id'] !== null
                    ? KategoriBarang::query()->findOrFail($targetReference['kategori_id'])
                    : $this->resolveImportCategory($row['kategori'], $createdCategories);
                $unit = $targetReference['satuan_id'] !== null
                    ? Satuan::query()->findOrFail($targetReference['satuan_id'])
                    : $this->resolveImportUnit($row['satuan'], $row['satuan_kode'], $createdUnits);

                $row['kategori_id'] = $category->id;
                $row['satuan_id'] = $unit->id;
                $row['target_references'] = [[
                    'kategori_id' => $category->id,
                    'satuan_id' => $unit->id,
                ]];
                $row['satuan'] = $unit->nama;
                $row['satuan_kode'] = $unit->kode;
                $row['preparation_notes'] = [];

                $existingBarang = Barang::query()
                    ->with(['kategori:id,nama', 'satuan:id,nama'])
                    ->whereRaw('UPPER(TRIM(kode)) = ?', [strtoupper(trim((string) $row['kode_barang']))])
                    ->lockForUpdate()
                    ->first();

                if ($existingBarang instanceof Barang) {
                    if (! $existingBarang->is_aktif) {
                        throw ValidationException::withMessages([
                            'rows' => "Barang pada baris {$row['line']} berubah setelah diperiksa. Tidak ada data yang disimpan; periksa ulang seluruh data.",
                        ]);
                    }

                    $sameDetails = $this->normalizeName($existingBarang->nama) === $this->normalizeName($row['nama_barang'])
                        && $this->normalizeName((string) $existingBarang->kategori?->nama) === $this->normalizeName($row['kategori'])
                        && $this->normalizeName((string) $existingBarang->satuan?->nama) === $this->normalizeName($row['satuan']);

                    if (! $sameDetails) {
                        throw ValidationException::withMessages([
                            'rows' => "Data barang pada baris {$row['line']} berubah setelah diperiksa. Tidak ada data yang disimpan; periksa ulang seluruh data.",
                        ]);
                    }
                }

                $resolvedMasterBarangService->resolveOrCreateFromInput(
                    input: [
                        'kode' => strtoupper(trim((string) $row['kode_barang'])),
                        'nama' => trim((string) $row['nama_barang']),
                        'kategori_id' => (int) $category->id,
                        'satuan_id' => (int) $unit->id,
                        'deskripsi' => trim((string) ($row['deskripsi'] ?? '')) !== '' ? trim((string) $row['deskripsi']) : null,
                        'harga_satuan' => 0,
                    ],
                    unitBisnisIds: $targetUnitBisnisIds,
                );

                $row['status'] = 'imported';
                $row['status_label'] = 'Berhasil diimpor';
                $row['issues'] = [];
                $successCount++;
                $registeredWarehouseCount += count($targetUnitBisnisIds);
            }
            unset($row);
        });

        MasterBarangService::clearReferenceCache();

        return [
            'rows' => $resultRows,
            'success_count' => $successCount,
            'skipped_count' => count($resultRows) - $successCount,
            'registered_warehouse_count' => $registeredWarehouseCount,
        ];
    }

    private function analyzeRowsForScope(array $rows, array $unitBisnisIds = []): array
    {
        $targetUnitIds = array_values(array_unique(array_filter(array_map('intval', $unitBisnisIds), static fn (int $id): bool => $id > 0)));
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

        $existingBarangsByCode = $codes->isEmpty()
            ? collect()
            : Barang::query()
                ->with(['kategori:id,nama', 'satuan:id,nama'])
                ->withCount(['stoks as stoks_count' => static function ($query) use ($targetUnitIds): void {
                    $query->where('is_aktif', true);
                    if ($targetUnitIds !== []) {
                        $query->whereIn('unit_bisnis_id', $targetUnitIds);
                    }
                }])
                ->whereIn(DB::raw('UPPER(TRIM(kode))'), $codes)
                ->get()
                ->keyBy(static fn (Barang $barang): string => strtoupper(trim((string) $barang->kode)));
        $existingBarangsByName = $names->isEmpty()
            ? collect()
            : Barang::query()
                ->whereIn(DB::raw('LOWER(TRIM(nama))'), $names)
                ->get(['id', 'kode', 'nama'])
                ->groupBy(fn (Barang $barang): string => $this->normalizeName($barang->nama));

        $seenCodes = [];
        $seenNames = [];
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
            $normalizedRowName = $this->normalizeName($row['nama_barang']);
            $issues = $this->validateIdentityRow($row);
            $identityBlocked = false;
            $existingBarang = null;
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
                if (isset($seenNames[$normalizedRowName])) {
                    $issues[] = "Nama barang juga sama dengan baris {$seenNames[$normalizedRowName]}.";
                }
                $identityBlocked = true;
            } else {
                $seenCodes[$code] = $row['line'];
                $seenNames[$normalizedRowName] ??= $row['line'];
                $existingBarang = $existingBarangsByCode->get($code);

                $normalizedName = $this->normalizeName($row['nama_barang']);
                $sameNameBarangExists = $existingBarangsByName
                    ->get($normalizedName)
                    ?->contains(
                        static fn (Barang $candidate): bool => strtoupper(trim((string) $candidate->kode))
                            !== strtoupper(trim($code)),
                    ) ?? false;
                $differentCodeInImport = count($codesByName[$normalizedName] ?? []) > 1;

                if ($sameNameBarangExists) {
                    $status = 'conflict';
                    $issues[] = 'Nama barang yang sama ditemukan dengan kode barang berbeda. Periksa data barang sebelum mengimpor.';
                    $identityBlocked = true;
                } elseif ($differentCodeInImport) {
                    $status = 'conflict';
                    $issues[] = "Nama '{$row['nama_barang']}' duplikat di tabel dengan kode lain (huruf besar/kecil dianggap sama).";
                    $identityBlocked = true;
                } elseif ($existingBarang instanceof Barang && ! $existingBarang->is_aktif) {
                    $status = 'conflict';
                    $issues[] = "Kode '{$code}' milik barang nonaktif ({$existingBarang->nama}).";
                    $identityBlocked = true;
                } elseif (
                    $existingBarang instanceof Barang
                    && $this->normalizeName($existingBarang->nama) !== $this->normalizeName($row['nama_barang'])
                ) {
                    $status = 'conflict';
                    $issues[] = "Kode '{$code}' di katalog bernama '{$existingBarang->nama}'.";
                    $identityBlocked = true;
                } else {
                    $status = 'new';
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
                } elseif ($existingBarang instanceof Barang) {
                    $unitName = $unit instanceof Satuan ? $unit->nama : $unitCandidate['nama'];
                    $mismatchParts = [];
                    if ($this->normalizeName((string) $existingBarang->kategori?->nama) !== $this->normalizeName($row['kategori'])) {
                        $mismatchParts[] = "Kategori katalog: '{$existingBarang->kategori?->nama}'";
                    }
                    if ($this->normalizeName((string) $existingBarang->satuan?->nama) !== $this->normalizeName($unitName)) {
                        $mismatchParts[] = "Satuan katalog: '{$existingBarang->satuan?->nama}'";
                    }

                    if ($mismatchParts !== []) {
                        $status = 'conflict';
                        $issues[] = "Kode '{$code}' beda dengan katalog (".implode(', ', $mismatchParts).').';
                    } elseif ((int) $existingBarang->stoks_count > 0) {
                        $status = 'registered';
                        $preparationNotes[] = 'Barang sudah ada di katalog & unit bisnis. Hapus baris ini terlebih dahulu sebelum menyimpan.';
                    } else {
                        $status = 'reused';
                        $preparationNotes[] = 'Menghubungkan barang katalog yang sudah ada ke Unit Bisnis.';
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

    private function normalizeImportUnit(string $value): array
    {
        return SatuanService::normalizeInput($value);
    }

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
            'new', 'reused' => 'Valid',
            'registered' => 'Sudah ada',
            'duplicate', 'conflict', 'invalid' => 'Perlu diperbaiki',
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
