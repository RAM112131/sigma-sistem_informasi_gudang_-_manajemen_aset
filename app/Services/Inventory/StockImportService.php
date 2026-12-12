<?php

declare(strict_types=1);

namespace App\Services\Inventory;

use App\Imports\ColumnMappedRowsImport;
use App\Imports\StoreStockRowsImport;
use App\Imports\UnitStockRowsImport;
use App\Models\Barang;
use App\Models\KategoriBarang;
use App\Models\LokasiPenyimpanan;
use App\Models\MasterBarang;
use App\Models\MutasiStok;
use App\Models\Satuan;
use App\Models\Stok;
use App\Models\UnitBisnis;
use App\Services\MasterData\MasterBarangService;
use App\Services\SemanticSearchService;
use App\Services\Shared\UnitBisnisContextResolver;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Maatwebsite\Excel\Facades\Excel;
use PhpOffice\PhpSpreadsheet\IOFactory;
use RuntimeException;
use Throwable;

final readonly class StockImportService
{
    public function __construct(
        private MasterBarangService $masterBarangService,
        private ?SemanticSearchService $semanticSearch = null,
        private ?UnitBisnisContextResolver $unitResolver = null,
    ) {}

    /**
     * Load active warehouse items and global master items for instant 0ms client-side autocomplete.
     *
     * @return array<int, array{
     *     kode_barang: string,
     *     nama_barang: string,
     *     kategori: string,
     *     satuan: string,
     *     satuan_nama: string,
     *     source: string,
     *     stok_awal_exists: bool
     * }>
     */
    public function getCatalogSnapshot(string $scope = 'store'): array
    {
        $barangResults = Barang::query()
            ->with(['kategori:id,nama', 'satuan:id,kode,nama'])
            ->forScope($scope)
            ->where('is_aktif', true)
            ->orderBy('nama')
            ->get(['id', 'kode', 'nama', 'kategori_id', 'satuan_id']);

        $unit = $this->resolveUnit($scope);
        $existingStokAwalIds = ($barangResults->isEmpty() || ! $unit instanceof UnitBisnis)
            ? []
            : MutasiStok::query()
                ->where('unit_bisnis_id', $unit->id)
                ->where('jenis_mutasi', MutasiStok::JENIS_STOK_AWAL)
                ->whereIn('barang_id', $barangResults->pluck('id'))
                ->pluck('barang_id')
                ->mapWithKeys(static fn (int|string $id): array => [(int) $id => true])
                ->all();

        $masterResults = MasterBarang::query()
            ->with(['kategori:id,nama', 'satuan:id,kode,nama'])
            ->where('is_aktif', true)
            ->orderBy('nama')
            ->get(['id', 'kode', 'nama', 'kategori_id', 'satuan_id']);

        $merged = [];

        foreach ($barangResults as $barang) {
            $codeKey = strtoupper(trim($barang->kode));
            $merged[$codeKey] = [
                'kode_barang' => $barang->kode,
                'nama_barang' => $barang->nama,
                'kategori' => $barang->kategori?->nama ?? '',
                'satuan' => $barang->satuan?->kode ?? ($barang->satuan?->nama ?? ''),
                'satuan_nama' => $barang->satuan?->nama ?? '',
                'source' => 'barang',
                'stok_awal_exists' => isset($existingStokAwalIds[(int) $barang->id]),
            ];
        }

        foreach ($masterResults as $master) {
            $codeKey = strtoupper(trim($master->kode));
            if (isset($merged[$codeKey])) {
                continue;
            }

            $merged[$codeKey] = [
                'kode_barang' => $master->kode,
                'nama_barang' => $master->nama,
                'kategori' => $master->kategori?->nama ?? '',
                'satuan' => $master->satuan?->kode ?? ($master->satuan?->nama ?? ''),
                'satuan_nama' => $master->satuan?->nama ?? '',
                'source' => 'master_barang',
                'stok_awal_exists' => false,
            ];
        }

        return array_values($merged);
    }

    /**
     * Search active warehouse items and global master items using semantic vector search
     * (with automatic text fallback) for import grid autocomplete.
     *
     * @return array<int, array{
     *     kode_barang: string,
     *     nama_barang: string,
     *     kategori: string,
     *     satuan: string,
     *     satuan_nama: string,
     *     source: string,
     *     stok_awal_exists: bool
     * }>
     */
    public function searchCatalog(string $scope, string $search, ?string $field = null, int $limit = 8): array
    {
        $trimmed = trim($search);
        if ($trimmed === '') {
            return [];
        }

        $semanticSearch = $this->semanticSearch ?? app(SemanticSearchService::class);
        $fetchLimit = max($limit, 8);

        $barangQuery = Barang::query()
            ->with(['kategori:id,nama', 'satuan:id,kode,nama'])
            ->forScope($scope)
            ->where('is_aktif', true);

        $semanticSearch->apply($barangQuery, 'barangs', $trimmed);
        $barangResults = $barangQuery
            ->limit($fetchLimit)
            ->get(['id', 'kode', 'nama', 'kategori_id', 'satuan_id']);

        $unit = $this->resolveUnit($scope);
        $existingStokAwalIds = ($barangResults->isEmpty() || ! $unit instanceof UnitBisnis)
            ? []
            : MutasiStok::query()
                ->where('unit_bisnis_id', $unit->id)
                ->where('jenis_mutasi', MutasiStok::JENIS_STOK_AWAL)
                ->whereIn('barang_id', $barangResults->pluck('id'))
                ->pluck('barang_id')
                ->mapWithKeys(static fn (int|string $id): array => [(int) $id => true])
                ->all();

        $masterQuery = MasterBarang::query()
            ->with(['kategori:id,nama', 'satuan:id,kode,nama'])
            ->where('is_aktif', true);

        $semanticSearch->apply($masterQuery, 'master_barangs', $trimmed);
        $masterResults = $masterQuery
            ->limit($fetchLimit)
            ->get(['id', 'kode', 'nama', 'kategori_id', 'satuan_id']);

        $merged = [];

        foreach ($barangResults as $barang) {
            $codeKey = strtoupper(trim($barang->kode));
            $merged[$codeKey] = [
                'kode_barang' => $barang->kode,
                'nama_barang' => $barang->nama,
                'kategori' => $barang->kategori?->nama ?? '',
                'satuan' => $barang->satuan?->kode ?? ($barang->satuan?->nama ?? ''),
                'satuan_nama' => $barang->satuan?->nama ?? '',
                'source' => 'barang',
                'stok_awal_exists' => isset($existingStokAwalIds[(int) $barang->id]),
            ];
        }

        foreach ($masterResults as $master) {
            $codeKey = strtoupper(trim($master->kode));
            if (isset($merged[$codeKey])) {
                continue;
            }

            $merged[$codeKey] = [
                'kode_barang' => $master->kode,
                'nama_barang' => $master->nama,
                'kategori' => $master->kategori?->nama ?? '',
                'satuan' => $master->satuan?->kode ?? ($master->satuan?->nama ?? ''),
                'satuan_nama' => $master->satuan?->nama ?? '',
                'source' => 'master_barang',
                'stok_awal_exists' => false,
            ];
        }

        $items = array_values($merged);

        if ($field === 'kode_barang') {
            $needleUpper = strtoupper($trimmed);
            usort($items, static function (array $a, array $b) use ($needleUpper): int {
                $aCode = strtoupper($a['kode_barang']);
                $bCode = strtoupper($b['kode_barang']);
                $aExact = $aCode === $needleUpper ? 0 : (str_starts_with($aCode, $needleUpper) ? 1 : 2);
                $bExact = $bCode === $needleUpper ? 0 : (str_starts_with($bCode, $needleUpper) ? 1 : 2);

                return $aExact <=> $bExact;
            });
        }

        return array_slice($items, 0, $limit);
    }

    /**
     * @param  array<string, int|string>  $mapping
     * @return array{rows: array<int, array<string, mixed>>, summary: array<string, int>}
     */
    public function analyzeImportFile(
        UploadedFile $file,
        int $sheetIndex,
        int $headingRow,
        array $mapping,
        string $scope = 'store',
    ): array {
        $import = new ColumnMappedRowsImport(
            $sheetIndex,
            $headingRow,
            array_map('intval', $mapping),
            50000,
        );
        Excel::import($import, $file);
        $rows = $import->rows();

        if ($rows === []) {
            throw ValidationException::withMessages([
                'file' => 'Tidak ditemukan baris data pada sheet dan baris header yang dipilih.',
            ]);
        }

        $rows = array_map(static function (array $row): array {
            unset($row['line']);

            return $row;
        }, $rows);

        return $this->analyzeImportRows($rows, $scope);
    }

    /**
     * Process bounded chunks so each transaction has a predictable scope.
     *
     * @param  array<int, array<string, mixed>>  $rows
     * @return array{success_count:int, created_count:int, skipped_count:int, error_rows:array<int, array<string, mixed>>}
     */
    public function importRowsInChunks(
        array $rows,
        string $scope,
        int $userId,
        string $tanggalAcuan,
        ?string $catatanUmum = null,
        ?int $unitBisnisId = null,
    ): array {
        $result = ['success_count' => 0, 'created_count' => 0, 'skipped_count' => 0, 'error_rows' => []];

        foreach (array_chunk($rows, 250) as $chunk) {
            $chunkResult = $this->importRows($chunk, $scope, $userId, $tanggalAcuan, $catatanUmum, $unitBisnisId);
            $result['success_count'] += $chunkResult['success_count'];
            $result['created_count'] += $chunkResult['created_count'];
            $result['skipped_count'] += $chunkResult['skipped_count'];
            $result['error_rows'] = [...$result['error_rows'], ...$chunkResult['error_rows']];
        }

        return $result;
    }

    /**
     * @param  array<int, array<string, mixed>>  $rows
     * @return array{
     *     rows: array<int, array<string, mixed>>,
     *     summary: array{total:int, ok:int, new:int, registered:int, duplicate:int, skip:int, error:int, already_exists:int, new_barang:int}
     * }
     */
    public function analyzeImportRows(array $rows, string $scope = 'store'): array
    {
        $results = [];
        $seenKodes = [];
        $seenNamas = [];
        $summary = [
            'total' => 0,
            'ok' => 0,
            'new' => 0,
            'registered' => 0,
            'duplicate' => 0,
            'skip' => 0,
            'error' => 0,
            'already_exists' => 0,
            'new_barang' => 0,
        ];
        $unit = $this->resolveUnit($scope);
        $unitLabel = $unit instanceof UnitBisnis ? $unit->nama : ($scope === 'store' ? 'Tamanhati Store' : 'Unit Bisnis');
        $lokasiByKey = $unit instanceof UnitBisnis
            ? LokasiPenyimpanan::query()
                ->where('unit_bisnis_id', $unit->id)
                ->where('is_aktif', true)
                ->get(['id', 'kode', 'nama'])
                ->reduce(static function (array $carry, LokasiPenyimpanan $loc): array {
                    $carry[mb_strtolower(trim($loc->kode))] = (int) $loc->id;
                    $carry[mb_strtolower(trim($loc->nama))] = (int) $loc->id;

                    return $carry;
                }, [])
            : [];

        foreach (array_chunk($rows, 500, true) as $chunk) {
            $codes = collect($chunk)
                ->map(static fn (array $row): string => strtoupper(trim((string) ($row['kode_barang'] ?? ''))))
                ->filter()
                ->unique()
                ->values();
            $names = collect($chunk)
                ->map(static fn (array $row): string => mb_strtolower(trim((string) ($row['nama_barang'] ?? ''))))
                ->filter()
                ->unique()
                ->values();
            $categoryNames = collect($chunk)
                ->map(static fn (array $row): string => mb_strtolower(trim((string) ($row['kategori'] ?? ''))))
                ->filter()
                ->unique()
                ->values();
            $satuanCodes = collect($chunk)
                ->map(static fn (array $row): string => strtoupper(trim((string) ($row['satuan'] ?? ''))))
                ->filter()
                ->unique()
                ->values();
            $masterIndexes = $this->indexImportMasterBarangs(
                $this->findImportMasterBarangs($codes, $names)
            );
            $categoriesByLower = $categoryNames->isEmpty()
                ? collect()
                : KategoriBarang::withTrashed()
                    ->whereIn(DB::raw('LOWER(TRIM(nama))'), $categoryNames)
                    ->get(['id', 'nama', 'is_aktif', 'deleted_at'])
                    ->keyBy(static fn (KategoriBarang $kat): string => mb_strtolower(trim($kat->nama)));
            $satuansByUpper = $satuanCodes->isEmpty()
                ? collect()
                : Satuan::withTrashed()
                    ->whereIn(DB::raw('UPPER(TRIM(kode))'), $satuanCodes)
                    ->get(['id', 'kode', 'nama', 'is_aktif', 'deleted_at'])
                    ->keyBy(static fn (Satuan $sat): string => strtoupper(trim($sat->kode)));
            $existingBarang = collect();
            if ($codes->isNotEmpty() || $names->isNotEmpty()) {
                $existingBarang = Barang::withTrashed()
                    ->forScope($scope)
                    ->where(function ($query) use ($codes, $names): void {
                        if ($codes->isNotEmpty()) {
                            $query->whereIn(DB::raw('UPPER(TRIM(kode))'), $codes);
                        }

                        if ($names->isNotEmpty()) {
                            $method = $codes->isNotEmpty() ? 'orWhereIn' : 'whereIn';
                            $query->{$method}(DB::raw('LOWER(TRIM(nama))'), $names);
                        }
                    })
                    ->get(['id', 'kode', 'nama', 'satuan_id', 'master_barang_id', 'is_aktif', 'deleted_at']);
            }
            $existingKodes = $existingBarang->keyBy(
                static fn (Barang $barang): string => strtoupper(trim($barang->kode))
            );
            $existingNamas = $existingBarang->keyBy(
                static fn (Barang $barang): string => mb_strtolower(trim($barang->nama))
            );
            $existingStokAwalIds = ($existingBarang->isEmpty() || ! $unit instanceof UnitBisnis)
                ? collect()
                : MutasiStok::query()
                    ->where('unit_bisnis_id', $unit->id)
                    ->where('jenis_mutasi', MutasiStok::JENIS_STOK_AWAL)
                    ->whereIn('barang_id', $existingBarang->pluck('id'))
                    ->pluck('barang_id')
                    ->flip();
            $existingUnitStoks = ($existingBarang->isEmpty() || ! $unit instanceof UnitBisnis)
                ? collect()
                : Stok::query()
                    ->where('unit_bisnis_id', $unit->id)
                    ->whereIn('barang_id', $existingBarang->pluck('id'))
                    ->get(['barang_id', 'is_aktif'])
                    ->keyBy('barang_id');
            $existingSatuans = Satuan::query()
                ->whereIn('id', $existingBarang->pluck('satuan_id')->filter()->unique())
                ->get(['id', 'kode'])
                ->keyBy('id');

            foreach ($chunk as $index => $row) {
                $rowNumber = (int) ($row['row'] ?? $index + 1);
                $issues = [];
                $preparationNotes = [];
                $warnings = [];

                $kode = strtoupper(trim((string) ($row['kode_barang'] ?? '')));
                $nama = trim((string) ($row['nama_barang'] ?? ''));
                $lowerNama = mb_strtolower($nama);
                $kategori = trim((string) ($row['kategori'] ?? ''));
                $lowerKategori = mb_strtolower($kategori);
                $satuan = strtoupper(trim((string) ($row['satuan'] ?? '')));
                $qtyRaw = trim((string) ($row['qty'] ?? ''));
                $numericQty = is_numeric($qtyRaw) ? (float) $qtyRaw : null;
                $qty = $numericQty !== null && floor($numericQty) === $numericQty
                    ? (int) $numericQty
                    : null;
                $hargaRaw = trim((string) ($row['harga_satuan'] ?? ''));
                $hargaSatuan = 0.0;
                if ($scope !== 'store' && $hargaRaw !== '') {
                    if (! is_numeric($hargaRaw) || (float) $hargaRaw < 0) {
                        $issues[] = 'harga_satuan harus berupa angka minimal 0';
                    } else {
                        $hargaSatuan = (float) $hargaRaw;
                    }
                }
                $minimumStokRaw = trim((string) ($row['minimum_stok'] ?? ''));
                $minimumStok = null;
                if ($minimumStokRaw !== '') {
                    $numericMinimumStok = is_numeric($minimumStokRaw) ? (float) $minimumStokRaw : null;
                    if ($numericMinimumStok === null || $numericMinimumStok < 0 || floor($numericMinimumStok) !== $numericMinimumStok) {
                        $issues[] = 'minimum_stok harus berupa bilangan bulat minimal 0';
                    } else {
                        $minimumStok = (int) $numericMinimumStok;
                    }
                }
                $lokasi = trim((string) ($row['lokasi'] ?? ''));
                if ($lokasi !== '' && ! isset($lokasiByKey[mb_strtolower($lokasi)])) {
                    $issues[] = "Lokasi / Rak '{$lokasi}' tidak ditemukan atau tidak aktif di gudang {$unitLabel}.";
                }
                $catatan = trim((string) ($row['catatan'] ?? ''));

                if ($kode === '') {
                    $issues[] = 'kode_barang wajib diisi';
                }
                if ($nama === '') {
                    $issues[] = 'nama_barang wajib diisi';
                }
                if ($kategori === '') {
                    $issues[] = 'kategori wajib diisi';
                }
                if ($satuan === '') {
                    $issues[] = 'satuan wajib diisi';
                }
                if ($qty === null) {
                    if ($numericQty === null) {
                        $issues[] = 'qty harus berupa angka';
                    } elseif ($numericQty < 0) {
                        $issues[] = 'qty tidak boleh negatif';
                    } else {
                        $issues[] = 'qty harus berupa bilangan bulat';
                    }
                } elseif ($qty < 0) {
                    $issues[] = 'qty tidak boleh negatif';
                }

                if ($kode !== '' && isset($seenKodes[$kode])) {
                    $issues[] = "Duplikat di file: Kode '{$kode}' sudah ada di baris {$seenKodes[$kode]}";
                } elseif ($kode !== '') {
                    $seenKodes[$kode] = $rowNumber;
                }

                if ($lowerNama !== '' && isset($seenNamas[$lowerNama])) {
                    $issues[] = "Duplikat di file: Nama '{$nama}' sudah ada di baris {$seenNamas[$lowerNama]}";
                } elseif ($lowerNama !== '') {
                    $seenNamas[$lowerNama] = $rowNumber;
                }

                $isNewBarang = false;
                $stokAwalSudahAda = false;

                if ($issues === []) {
                    $byKode = $existingKodes->get($kode);
                    $byNama = $existingNamas->get($lowerNama);
                    $existing = $byKode ?? $byNama;

                    if ($byKode && mb_strtolower(trim($byKode->nama)) !== $lowerNama) {
                        $issues[] = "Kode '{$kode}' sudah digunakan oleh barang '{$byKode->nama}'.";
                    } elseif ($byNama && strtoupper(trim($byNama->kode)) !== $kode) {
                        $issues[] = "Nama '{$nama}' sudah digunakan dengan kode '{$byNama->kode}'.";
                    }

                    $matchingMaster = null;
                    if ($issues === []) {
                        $masterConflict = $this->importMasterConflictMessage(
                            $kode,
                            $nama,
                            $masterIndexes['by_code'],
                            $masterIndexes['by_name'],
                            $existing?->master_barang_id === null ? null : (int) $existing->master_barang_id,
                        );

                        if ($masterConflict !== null) {
                            $issues[] = $masterConflict;
                        } else {
                            $matchingMaster = $this->resolveMatchingMasterBarang(
                                $kode,
                                $nama,
                                $masterIndexes['by_code'],
                                $masterIndexes['by_name'],
                                $existing?->master_barang_id === null ? null : (int) $existing->master_barang_id,
                            );

                            if ($matchingMaster instanceof MasterBarang) {
                                $masterKategori = trim((string) ($matchingMaster->kategori?->nama ?? ''));
                                $masterSatuanKode = strtoupper(trim((string) ($matchingMaster->satuan?->kode ?? '')));
                                $masterSatuanNama = mb_strtolower(trim((string) ($matchingMaster->satuan?->nama ?? '')));

                                if ($masterKategori !== '' && mb_strtolower($masterKategori) !== $lowerKategori) {
                                    $issues[] = "Kategori tidak cocok dengan Master Barang ('{$masterKategori}').";
                                }
                                if (
                                    $masterSatuanKode !== ''
                                    && $masterSatuanKode !== $satuan
                                    && ($masterSatuanNama === '' || $masterSatuanNama !== mb_strtolower($satuan))
                                ) {
                                    $issues[] = "Satuan tidak cocok dengan Master Barang ('{$masterSatuanKode}').";
                                }
                            }
                        }
                    }

                    $katRecord = $categoriesByLower->get($lowerKategori);
                    if ($katRecord instanceof KategoriBarang && ($katRecord->trashed() || ! $katRecord->is_aktif)) {
                        $issues[] = "Kategori '{$kategori}' sedang nonaktif.";
                    }

                    $satRecord = $satuansByUpper->get($satuan);
                    if ($satRecord instanceof Satuan && ($satRecord->trashed() || ! $satRecord->is_aktif)) {
                        $issues[] = "Satuan '{$satuan}' sedang nonaktif.";
                    }

                    if ($existing instanceof Barang) {
                        if ($existing->trashed() || ! $existing->is_aktif) {
                            $issues[] = "Barang '{$existing->nama}' sedang nonaktif di gudang {$unitLabel}.";
                        }

                        $unitStok = $existingUnitStoks->get($existing->id);
                        if ($unitStok instanceof Stok && ! $unitStok->is_aktif) {
                            $issues[] = "Stok barang '{$existing->nama}' dinonaktifkan di gudang {$unitLabel}.";
                        }

                        $stokAwalSudahAda = $existingStokAwalIds->has($existing->id);
                        if ($stokAwalSudahAda) {
                            $issues[] = "Stok awal untuk barang ini sudah pernah tercatat di gudang {$unitLabel}.";
                        }

                        $satuanExisting = $existingSatuans->get($existing->satuan_id);
                        if ($satuanExisting && strtoupper(trim($satuanExisting->kode)) !== $satuan) {
                            $issues[] = "Satuan tidak cocok: barang existing menggunakan '{$satuanExisting->kode}'.";
                        }
                    }

                    if ($issues === []) {
                        if (! $existing instanceof Barang && ! $matchingMaster instanceof MasterBarang) {
                            $isNewBarang = true;
                            $note = "Barang baru akan ditambahkan otomatis ke Master Barang dan stok gudang {$unitLabel}.";
                            $preparationNotes[] = $note;
                            $warnings[] = $note;
                            if (! $katRecord instanceof KategoriBarang) {
                                $preparationNotes[] = "Kategori baru '{$kategori}' akan dibuat otomatis.";
                            }
                            if (! $satRecord instanceof Satuan) {
                                $preparationNotes[] = "Satuan baru '{$satuan}' akan dibuat otomatis.";
                            }
                        } else {
                            $preparationNotes[] = "Menggunakan data Master Barang yang sudah ada untuk stok gudang {$unitLabel}.";
                        }
                    }
                }

                $status = match (true) {
                    $issues !== [] && $stokAwalSudahAda && count($issues) === 1 => 'registered',
                    $issues !== [] => 'error',
                    $isNewBarang => 'new',
                    default => 'ok',
                };
                $statusLabel = match ($status) {
                    'new' => 'Baru',
                    'ok' => 'Valid',
                    'registered' => 'Sudah ada',
                    default => 'Perlu diperbaiki',
                };

                $results[] = [
                    'row' => $rowNumber,
                    'kode_barang' => $kode,
                    'nama_barang' => $nama,
                    'kategori' => $kategori,
                    'satuan' => $satuan,
                    'qty' => $qty,
                    'harga_satuan' => $hargaSatuan,
                    'minimum_stok' => $minimumStok,
                    'lokasi' => $lokasi,
                    'catatan' => $catatan,
                    'status' => $status,
                    'status_label' => $statusLabel,
                    'is_duplicate' => false,
                    'dup_reason' => null,
                    'is_new_barang' => $isNewBarang,
                    'stok_awal_exists' => $stokAwalSudahAda,
                    'issues' => $issues,
                    'preparation_notes' => $preparationNotes,
                    'warnings' => $warnings,
                ];

                $summary['total']++;
                $summary[$status]++;
                if ($stokAwalSudahAda) {
                    $summary['already_exists']++;
                }
                if ($isNewBarang && $status === 'new') {
                    $summary['new_barang']++;
                }
            }
        }

        return [
            'rows' => $results,
            'summary' => $summary,
        ];
    }

    /**
     * Process validated import rows in a transaction.
     *
     * @param  array<int, array<string, mixed>>  $rows
     * @return array{success_count:int, created_count:int, skipped_count:int, error_rows:array<int, array<string, mixed>>}
     */
    public function importRows(array $rows, string $scope, int $userId, string $tanggalAcuan, ?string $catatanUmum = null, ?int $unitBisnisId = null): array
    {
        $unit = $this->resolveUnit($scope, $unitBisnisId);
        if (! $unit instanceof UnitBisnis) {
            throw ValidationException::withMessages([
                'unit_bisnis' => 'Unit bisnis aktif untuk penyimpanan stok tidak ditemukan.',
            ]);
        }

        return DB::transaction(function () use ($rows, $scope, $userId, $tanggalAcuan, $catatanUmum, $unit): array {
            $success = 0;
            $created = 0;
            $errors = [];

            // Every balance row must live in a bin. Rows imported without a
            // rack explicitly fall back to the unit's unassigned bucket.
            $defaultLokasiId = LokasiPenyimpanan::defaultForUnit($unit->id)->id;

            $lokasiByKey = LokasiPenyimpanan::query()
                ->where('unit_bisnis_id', $unit->id)
                ->where('is_aktif', true)
                ->get(['id', 'kode', 'nama'])
                ->reduce(static function (array $carry, LokasiPenyimpanan $loc): array {
                    $carry[mb_strtolower(trim($loc->kode))] = (int) $loc->id;
                    $carry[mb_strtolower(trim($loc->nama))] = (int) $loc->id;

                    return $carry;
                }, []);

            foreach (array_chunk($rows, 250, true) as $chunk) {
                $codes = collect($chunk)
                    ->map(static fn (array $row): string => strtoupper(trim((string) ($row['kode_barang'] ?? ''))))
                    ->filter()
                    ->unique()
                    ->values();
                $names = collect($chunk)
                    ->map(static fn (array $row): string => mb_strtolower(trim((string) ($row['nama_barang'] ?? ''))))
                    ->filter()
                    ->unique()
                    ->values();
                $lowerNames = $names;
                $categoryNames = collect($chunk)
                    ->map(static fn (array $row): string => trim((string) ($row['kategori'] ?? '')))
                    ->filter()
                    ->unique()
                    ->values();
                $unitCodes = collect($chunk)
                    ->map(static fn (array $row): string => strtoupper(trim((string) ($row['satuan'] ?? ''))))
                    ->filter()
                    ->unique()
                    ->values();
                $masterIndexes = $this->indexImportMasterBarangs(
                    $this->findImportMasterBarangs($codes, $names, lockForUpdate: true)
                );
                $existingBarangs = $codes->isEmpty() && $lowerNames->isEmpty()
                    ? collect()
                    : Barang::query()
                        ->forScope($scope)
                        ->where(static function (Builder $query) use ($codes, $lowerNames): void {
                            if ($codes->isNotEmpty()) {
                                $query->whereIn('kode', $codes);
                            }

                            if ($lowerNames->isNotEmpty()) {
                                $method = $codes->isNotEmpty() ? 'orWhereIn' : 'whereIn';
                                $query->{$method}(DB::raw('LOWER(nama)'), $lowerNames);
                            }
                        })
                        ->with(['satuan:id,kode', 'masterBarang:id,nama,is_aktif'])
                        ->orderBy('id')
                        ->get(['id', 'master_barang_id', 'satuan_id', 'kode', 'nama', 'minimum_stok', 'harga_satuan']);
                $barangsByCode = [];
                $barangsByName = [];
                foreach ($existingBarangs as $existingBarang) {
                    $barangsByCode[$existingBarang->kode] ??= $existingBarang;
                    $barangsByName[mb_strtolower($existingBarang->nama)] ??= $existingBarang;
                }

                $existingStokAwalIds = $existingBarangs->isEmpty()
                    ? []
                    : MutasiStok::query()
                        ->where('unit_bisnis_id', $unit->id)
                        ->where('jenis_mutasi', MutasiStok::JENIS_STOK_AWAL)
                        ->whereIn('barang_id', $existingBarangs->pluck('id'))
                        ->pluck('barang_id')
                        ->mapWithKeys(static fn (int|string $id): array => [(int) $id => true])
                        ->all();
                $existingStoksByBarang = $existingBarangs->isEmpty()
                    ? []
                    : Stok::query()
                        ->where('unit_bisnis_id', $unit->id)
                        ->whereIn('barang_id', $existingBarangs->pluck('id'))
                        ->lockForUpdate()
                        ->get(['id', 'barang_id', 'lokasi_id', 'qty', 'minimum_stok', 'hpp_terakhir'])
                        ->keyBy('barang_id')
                        ->all();
                $categoriesByName = $categoryNames->isEmpty()
                    ? []
                    : KategoriBarang::query()
                        ->whereIn('nama', $categoryNames)
                        ->orderBy('id')
                        ->get(['id', 'nama', 'is_aktif'])
                        ->keyBy('nama')
                        ->all();
                $satuansByCode = $unitCodes->isEmpty()
                    ? []
                    : Satuan::query()
                        ->whereIn(DB::raw('UPPER(kode)'), $unitCodes)
                        ->get(['id', 'kode', 'nama', 'is_aktif'])
                        ->mapWithKeys(static fn (Satuan $satuan): array => [strtoupper($satuan->kode) => $satuan])
                        ->all();

                $stokUpsertBatch = [];
                $mutasiPending = [];
                $now = now();

                foreach ($chunk as $index => $row) {
                    try {
                        $kode = strtoupper(trim((string) $row['kode_barang']));
                        $nama = trim((string) $row['nama_barang']);
                        $satuanKode = strtoupper(trim((string) $row['satuan']));
                        $barangByKode = $barangsByCode[$kode] ?? null;
                        $barangByNama = $barangsByName[mb_strtolower($nama)] ?? null;
                        $barang = $barangByKode ?? $barangByNama;

                        if ($barangByKode && mb_strtolower(trim($barangByKode->nama)) !== mb_strtolower($nama)) {
                            throw new RuntimeException("Kode '{$kode}' sudah digunakan oleh barang '{$barangByKode->nama}'.");
                        }
                        if ($barangByNama && strtoupper(trim($barangByNama->kode)) !== $kode) {
                            throw new RuntimeException("Nama '{$nama}' sudah digunakan dengan kode '{$barangByNama->kode}'.");
                        }

                        $masterConflict = $this->importMasterConflictMessage(
                            $kode,
                            $nama,
                            $masterIndexes['by_code'],
                            $masterIndexes['by_name'],
                            $barang?->master_barang_id === null ? null : (int) $barang->master_barang_id,
                        );

                        if ($masterConflict !== null) {
                            throw new RuntimeException($masterConflict);
                        }

                        if ($barang && isset($existingStokAwalIds[(int) $barang->id])) {
                            throw new RuntimeException("Stok awal untuk barang ini sudah pernah tercatat di {$unit->nama}.");
                        }

                        if ($barang && strtoupper(trim($barang->satuan?->kode ?? '')) !== $satuanKode) {
                            throw new RuntimeException("Satuan tidak cocok: barang existing menggunakan '{$barang->satuan?->kode}'.");
                        }

                        $masterBarang = $barang?->masterBarang;
                        if ($masterBarang && ! $masterBarang->is_aktif) {
                            throw new RuntimeException("Master barang '{$masterBarang->nama}' sedang nonaktif.");
                        }

                        $categoryName = trim((string) $row['kategori']);
                        $kategori = $categoriesByName[$categoryName] ?? null;
                        if (! $kategori) {
                            $kategori = KategoriBarang::firstOrCreate(
                                ['nama' => $categoryName],
                                ['is_aktif' => true]
                            );
                            $categoriesByName[$categoryName] = $kategori;
                        }

                        $satuan = $satuansByCode[$satuanKode] ?? null;
                        if (! $satuan) {
                            $satuan = Satuan::create([
                                'kode' => $satuanKode,
                                'nama' => ucfirst(strtolower($satuanKode)),
                                'is_aktif' => true,
                            ]);
                            $satuansByCode[$satuanKode] = $satuan;
                        }

                        if (! $masterBarang) {
                            $masterBarang = $this->masterBarangService->findOrCreateForLocalCode(
                                $kode,
                                $nama,
                                (int) $kategori->id,
                                (int) $satuan->id,
                            );
                        }

                        $hargaSatuan = $scope === 'store'
                            ? 0.0
                            : (isset($row['harga_satuan']) && is_numeric($row['harga_satuan'])
                                ? max(0.0, (float) $row['harga_satuan'])
                                : 0.0);
                        $minimumStok = isset($row['minimum_stok']) && is_numeric($row['minimum_stok'])
                            ? max(0, (int) $row['minimum_stok'])
                            : null;

                        if (! $barang) {
                            $barang = $this->masterBarangService->registerInScope(
                                $masterBarang,
                                $scope,
                                $kode,
                                $minimumStok ?? 10,
                            );
                            if ($hargaSatuan > 0) {
                                $barang->update(['harga_satuan' => $hargaSatuan]);
                            }
                            $created++;
                        } else {
                            $updates = [];
                            if (! $barang->master_barang_id) {
                                $updates['master_barang_id'] = $masterBarang->id;
                            }
                            if ($hargaSatuan > 0 && (float) ($barang->harga_satuan ?? 0) <= 0) {
                                $updates['harga_satuan'] = $hargaSatuan;
                            }
                            if ($minimumStok !== null && (int) $barang->minimum_stok !== $minimumStok) {
                                $updates['minimum_stok'] = $minimumStok;
                            }
                            if ($updates !== []) {
                                $barang->update($updates);
                            }
                        }

                        $existingStok = $existingStoksByBarang[(int) $barang->id] ?? null;
                        $saldoSebelum = $existingStok ? (float) $existingStok->qty : 0.0;
                        $qtyAwal = (float) $row['qty'];
                        $saldoSesudah = round($saldoSebelum + $qtyAwal, 3);
                        $lokasiText = mb_strtolower(trim((string) ($row['lokasi'] ?? '')));
                        $lokasiId = $lokasiText !== ''
                            ? ($lokasiByKey[$lokasiText] ?? $defaultLokasiId)
                            : ($existingStok?->lokasi_id ?? $defaultLokasiId);
                        $effectiveMinStok = $minimumStok ?? ($existingStok ? (float) $existingStok->minimum_stok : (float) ($barang->minimum_stok ?? 10));
                        $effectiveHarga = $scope === 'store'
                            ? 0.0
                            : ($hargaSatuan > 0
                                ? $hargaSatuan
                                : ($existingStok && (float) $existingStok->hpp_terakhir > 0
                                    ? (float) $existingStok->hpp_terakhir
                                    : (float) ($barang->harga_satuan ?? 0)));

                        $stokUpsertBatch[(int) $barang->id] = [
                            'unit_bisnis_id' => $unit->id,
                            'barang_id' => $barang->id,
                            'lokasi_id' => $lokasiId,
                            'qty' => $saldoSesudah,
                            'minimum_stok' => $effectiveMinStok,
                            'hpp_terakhir' => $effectiveHarga,
                            'is_aktif' => true,
                            'created_at' => $now,
                            'updated_at' => $now,
                        ];

                        $mutasiPending[] = [
                            'unit_bisnis_id' => $unit->id,
                            'barang_id' => $barang->id,
                            'lokasi_id' => $lokasiId,
                            'tanggal' => $tanggalAcuan,
                            'jenis_mutasi' => MutasiStok::JENIS_STOK_AWAL,
                            'referensi_type' => Stok::class,
                            'qty_perubahan' => $qtyAwal,
                            'saldo_sebelum' => $saldoSebelum,
                            'saldo_sesudah' => $saldoSesudah,
                            'harga_satuan' => $effectiveHarga,
                            'keterangan' => '[Import] '.(trim((string) ($row['catatan'] ?? '')) ?: ($catatanUmum ?? 'Import Data Awal')),
                            'created_by' => $userId,
                            'created_at' => $now,
                            'updated_at' => $now,
                        ];
                        $barangsByCode[$kode] = $barang;
                        $barangsByName[mb_strtolower($nama)] = $barang;
                        $existingStokAwalIds[(int) $barang->id] = true;
                        $success++;
                    } catch (RuntimeException $exception) {
                        $errors[] = [
                            'row' => (int) ($row['row'] ?? $index + 1),
                            'kode' => $row['kode_barang'] ?? null,
                            'error' => $exception->getMessage(),
                        ];
                    } catch (Throwable $exception) {
                        Log::error('Unexpected error importing stock row.', [
                            'row' => (int) ($row['row'] ?? $index + 1),
                            'kode' => $row['kode_barang'] ?? null,
                            'error' => $exception->getMessage(),
                        ]);

                        $errors[] = [
                            'row' => (int) ($row['row'] ?? $index + 1),
                            'kode' => $row['kode_barang'] ?? null,
                            'error' => 'Terjadi kesalahan saat memproses baris data.',
                        ];
                    }
                }

                if ($stokUpsertBatch !== []) {
                    $upserts = array_values($stokUpsertBatch);
                    Stok::query()->upsert(
                        $upserts,
                        ['unit_bisnis_id', 'barang_id', 'lokasi_id'],
                        ['qty', 'minimum_stok', 'hpp_terakhir', 'is_aktif', 'updated_at'],
                    );

                    $stokIdsByBarang = Stok::query()
                        ->where('unit_bisnis_id', $unit->id)
                        ->whereIn('barang_id', array_keys($stokUpsertBatch))
                        ->pluck('id', 'barang_id');

                    $mutasiBatch = array_map(static function (array $item) use ($stokIdsByBarang): array {
                        $item['referensi_id'] = $stokIdsByBarang[$item['barang_id']] ?? null;

                        return $item;
                    }, $mutasiPending);

                    MutasiStok::query()->insert($mutasiBatch);
                }
            }

            return ['success_count' => $success, 'created_count' => $created, 'skipped_count' => 0, 'error_rows' => $errors];
        });
    }

    /**
     * @return Collection<int, MasterBarang>
     */
    private function findImportMasterBarangs(Collection $codes, Collection $names, bool $lockForUpdate = false): Collection
    {
        if ($codes->isEmpty() && $names->isEmpty()) {
            return collect();
        }

        $query = MasterBarang::withTrashed()
            ->with(['kategori:id,nama', 'satuan:id,kode,nama'])
            ->where(function ($query) use ($codes, $names): void {
                if ($codes->isNotEmpty()) {
                    $query->whereIn(DB::raw('UPPER(TRIM(kode))'), $codes);
                }

                if ($names->isNotEmpty()) {
                    $method = $codes->isNotEmpty() ? 'orWhereIn' : 'whereIn';
                    $query->{$method}(DB::raw('LOWER(TRIM(nama))'), $names);
                }
            });

        if ($lockForUpdate) {
            $query->lockForUpdate();
        }

        return $query->get(['id', 'kode', 'nama', 'kategori_id', 'satuan_id', 'is_aktif', 'deleted_at']);
    }

    /**
     * @param  Collection<int, MasterBarang>  $masterBarangs
     * @return array{
     *     by_code: Collection<string, Collection<int, MasterBarang>>,
     *     by_name: Collection<string, Collection<int, MasterBarang>>
     * }
     */
    private function indexImportMasterBarangs(Collection $masterBarangs): array
    {
        return [
            'by_code' => $masterBarangs->groupBy(
                static fn (MasterBarang $masterBarang): string => strtoupper(trim($masterBarang->kode))
            ),
            'by_name' => $masterBarangs->groupBy(
                static fn (MasterBarang $masterBarang): string => mb_strtolower(trim($masterBarang->nama))
            ),
        ];
    }

    private function importMasterConflictMessage(
        string $kode,
        string $nama,
        Collection $masterBarangsByCode,
        Collection $masterBarangsByName,
        ?int $linkedMasterBarangId = null,
    ): ?string {
        $lowerNama = mb_strtolower(trim($nama));
        $codeMatches = $masterBarangsByCode->get($kode, collect());
        $nameMatches = $masterBarangsByName->get($lowerNama, collect());

        $masterWithCodeConflict = $codeMatches->first(
            static fn (MasterBarang $masterBarang): bool => mb_strtolower(trim($masterBarang->nama)) !== $lowerNama
                && (int) $masterBarang->id !== $linkedMasterBarangId
        );

        if ($masterWithCodeConflict) {
            return "Kode '{$kode}' sudah digunakan oleh Master Barang '{$masterWithCodeConflict->nama}'.";
        }

        $masterWithNameConflict = $nameMatches->first(
            static fn (MasterBarang $masterBarang): bool => strtoupper(trim($masterBarang->kode)) !== $kode
                && (int) $masterBarang->id !== $linkedMasterBarangId
        );

        if ($masterWithNameConflict) {
            return "Nama '{$nama}' sudah digunakan oleh Master Barang dengan kode '{$masterWithNameConflict->kode}'.";
        }

        $matchingMaster = $codeMatches->first(
            static fn (MasterBarang $masterBarang): bool => mb_strtolower(trim($masterBarang->nama)) === $lowerNama
        ) ?? $nameMatches->first(
            static fn (MasterBarang $masterBarang): bool => (int) $masterBarang->id === $linkedMasterBarangId
        );

        if ($matchingMaster && ($matchingMaster->trashed() || ! $matchingMaster->is_aktif)) {
            return "Master barang '{$matchingMaster->nama}' sedang nonaktif.";
        }

        return null;
    }

    private function resolveMatchingMasterBarang(
        string $kode,
        string $nama,
        Collection $masterBarangsByCode,
        Collection $masterBarangsByName,
        ?int $linkedMasterBarangId = null,
    ): ?MasterBarang {
        $lowerNama = mb_strtolower(trim($nama));
        $codeMatches = $masterBarangsByCode->get($kode, collect());
        $nameMatches = $masterBarangsByName->get($lowerNama, collect());

        return $codeMatches->first(
            static fn (MasterBarang $masterBarang): bool => mb_strtolower(trim($masterBarang->nama)) === $lowerNama
        ) ?? $nameMatches->first(
            static fn (MasterBarang $masterBarang): bool => (int) $masterBarang->id === $linkedMasterBarangId
        );
    }

    /**
     * Parse an uploaded Excel/CSV file into grid-ready row arrays.
     *
     * @return array{rows: list<array<string, string>>}
     */
    public function parseExcelRows(UploadedFile $file): array
    {
        $path = $file->getPathname();
        $reader = IOFactory::createReaderForFile($path);
        $reader->setReadDataOnly(true);
        $spreadsheet = $reader->load($path);
        $rawRows = $spreadsheet->getActiveSheet()->toArray(null, true, false, false);
        $spreadsheet->disconnectWorksheets();

        $nonEmptyRows = array_values(array_filter(
            $rawRows,
            static fn (array $row): bool => collect($row)->contains(
                static fn (mixed $cell): bool => trim((string) ($cell ?? '')) !== ''
            )
        ));

        if ($nonEmptyRows === []) {
            return ['rows' => []];
        }

        $defaultKeys = ['kode_barang', 'nama_barang', 'kategori', 'satuan', 'qty', 'harga_satuan', 'minimum_stok', 'catatan'];
        $headerAliases = [
            'kode_barang' => 'kode_barang',
            'kode' => 'kode_barang',
            'nama_barang' => 'nama_barang',
            'nama' => 'nama_barang',
            'kategori' => 'kategori',
            'satuan' => 'satuan',
            'qty' => 'qty',
            'qty_fisik' => 'qty',
            'jumlah' => 'qty',
            'stok' => 'qty',
            'harga_satuan' => 'harga_satuan',
            'harga' => 'harga_satuan',
            'harga_item' => 'harga_satuan',
            'harga_per_item' => 'harga_satuan',
            'minimum_stok' => 'minimum_stok',
            'stok_minimum' => 'minimum_stok',
            'min_stok' => 'minimum_stok',
            'catatan' => 'catatan',
            'keterangan' => 'catatan',
        ];

        $normalizedFirst = array_map(
            static fn (mixed $cell): string => preg_replace('/[\s\/-]+/', '_', mb_strtolower(trim((string) ($cell ?? '')))) ?? '',
            $nonEmptyRows[0]
        );
        $hasHeader = false;
        foreach ($normalizedFirst as $headerCell) {
            if (isset($headerAliases[$headerCell])) {
                $hasHeader = true;
                break;
            }
        }

        $columnMap = $hasHeader
            ? array_map(static fn (string $cell): ?string => $headerAliases[$cell] ?? null, $normalizedFirst)
            : $defaultKeys;
        $dataRows = $hasHeader ? array_slice($nonEmptyRows, 1) : $nonEmptyRows;

        $mapped = [];
        foreach ($dataRows as $cells) {
            $item = [
                'kode_barang' => '',
                'nama_barang' => '',
                'kategori' => '',
                'satuan' => '',
                'qty' => '',
                'harga_satuan' => '',
                'minimum_stok' => '',
                'lokasi' => '',
                'catatan' => '',
            ];
            foreach ($cells as $idx => $value) {
                $fieldKey = $columnMap[$idx] ?? null;
                if ($fieldKey !== null) {
                    $item[$fieldKey] = trim((string) ($value ?? ''));
                }
            }
            $mapped[] = $item;
        }

        return ['rows' => $mapped];
    }

    /**
     * Read Store initial stock rows from an uploaded Excel/CSV file using Laravel Excel.
     *
     * @return list<array<string, string>>
     */
    public function readStoreExcelRows(UploadedFile $file): array
    {
        return $this->readRowsViaSheetImport(
            $file,
            StoreStockRowsImport::SHEET_NAME,
            static fn ($stream, string $sheetName): StoreStockRowsImport => new StoreStockRowsImport($stream, $sheetName),
        );
    }

    /**
     * Read Unit Bisnis initial stock rows from an uploaded Excel/CSV file using Laravel Excel.
     *
     * @return list<array<string, string>>
     */
    public function readUnitExcelRows(UploadedFile $file): array
    {
        return $this->readRowsViaSheetImport(
            $file,
            UnitStockRowsImport::SHEET_NAME,
            static fn ($stream, string $sheetName): UnitStockRowsImport => new UnitStockRowsImport($stream, $sheetName),
        );
    }

    /**
     * @param  callable(resource, string): object  $importFactory
     * @return list<array<string, string>>
     */
    private function readRowsViaSheetImport(UploadedFile $file, string $expectedSheetName, callable $importFactory): array
    {
        $sheetName = $this->resolveImportSheetName($file, $expectedSheetName);
        $stream = tmpfile();

        if (! is_resource($stream)) {
            throw new RuntimeException('Penyimpanan sementara untuk membaca file Excel tidak tersedia.');
        }

        try {
            $import = $importFactory($stream, $sheetName);
            Excel::import($import, $file);

            if ($import->rowCount() === 0) {
                throw ValidationException::withMessages([
                    'file' => 'Tidak ada baris data pada file Excel yang dipilih.',
                ]);
            }

            rewind($stream);
            $rows = [];
            while (($line = fgets($stream)) !== false) {
                $decoded = json_decode($line, true);
                if (is_array($decoded)) {
                    $rows[] = $decoded;
                }
            }

            return $rows;
        } finally {
            fclose($stream);
        }
    }

    private function resolveImportSheetName(UploadedFile $file, string $expectedSheetName): string
    {
        $path = $file->getPathname();
        $reader = IOFactory::createReaderForFile($path);
        $sheetNames = $reader->listWorksheetNames($path);

        foreach ($sheetNames as $name) {
            if (Str::lower(Str::squish((string) $name)) === Str::lower($expectedSheetName)) {
                return (string) $name;
            }
        }

        if (count($sheetNames) === 1) {
            return (string) $sheetNames[0];
        }

        throw ValidationException::withMessages([
            'file' => sprintf(
                'Sheet "%s" tidak ditemukan. Gunakan template import stok awal yang tersedia.',
                $expectedSheetName,
            ),
        ]);
    }

    private function resolveUnit(string $scope, ?int $unitBisnisId = null): ?UnitBisnis
    {
        return ($this->unitResolver ?? app(UnitBisnisContextResolver::class))
            ->resolve(null, $scope, $unitBisnisId);
    }
}
