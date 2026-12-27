<?php

declare(strict_types=1);

namespace App\Services\Inventory;

use App\Imports\ColumnMappedRowsImport;
use App\Imports\StoreStockRowsImport;
use App\Imports\UnitStockRowsImport;
use App\Models\Barang;
use App\Models\KategoriBarang;
use App\Models\LokasiPenyimpanan;
use App\Models\MutasiStok;
use App\Models\Satuan;
use App\Models\Stok;
use App\Models\UnitBisnis;
use App\Services\MasterData\MasterBarangService;
use App\Services\MasterData\SatuanService;
use App\Services\SemanticSearchService;
use App\Services\Shared\UnitBisnisContextResolver;
use App\Services\UnitBisnis\DailyHppCalculationService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\UploadedFile;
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
        private DailyHppCalculationService $dailyHppService,
        private ?SemanticSearchService $semanticSearch = null,
        private ?UnitBisnisContextResolver $unitResolver = null,
    ) {}

    public function getCatalogSnapshot(string $scope = 'store', ?int $unitBisnisId = null): array
    {
        $unit = $this->resolveUnit($scope, $unitBisnisId);

        $barangResults = Barang::query()
            ->with(['kategori:id_kategori,nama', 'satuan:id_satuan,nama,nama_panjang'])
            ->where('is_aktif', true)
            ->when($unit instanceof UnitBisnis, static fn (Builder $query): Builder => $query->whereDoesntHave(
                'stoks',
                static fn (Builder $stokQuery): Builder => $stokQuery
                    ->where('unit_bisnis_id', $unit->id)
                    ->where('is_aktif', false),
            ))
            ->orderBy('nama')
            ->get(['id', 'kode', 'nama', 'kategori_id', 'satuan_id']);

        $existingStokAwalIds = ($barangResults->isEmpty() || ! $unit instanceof UnitBisnis)
            ? []
            : MutasiStok::query()
                ->where('unit_bisnis_id', $unit->id)
                ->where('jenis_mutasi', MutasiStok::JENIS_STOK_AWAL)
                ->whereIn('barang_id', $barangResults->pluck('id'))
                ->pluck('barang_id')
                ->mapWithKeys(static fn (int|string $id): array => [(int) $id => true])
                ->all();

        $merged = [];

        foreach ($barangResults as $barang) {
            $codeKey = strtoupper(trim($barang->kode));
            $merged[$codeKey] = [
                'kode_barang' => $barang->kode,
                'nama_barang' => $barang->nama,
                'kategori' => $barang->kategori?->nama ?? '',
                'satuan' => $barang->satuan?->nama ?? ($barang->satuan?->nama_panjang ?? ''),
                'satuan_nama' => $barang->satuan?->nama ?? '',
                'source' => 'barang',
                'stok_awal_exists' => isset($existingStokAwalIds[(int) $barang->id]),
            ];
        }

        return array_values($merged);
    }

    public function searchCatalog(string $scope, string $search, ?string $field = null, int $limit = 8, ?int $unitBisnisId = null): array
    {
        $trimmed = trim($search);
        if ($trimmed === '') {
            return [];
        }

        $semanticSearch = $this->semanticSearch ?? app(SemanticSearchService::class);
        $fetchLimit = max($limit, 8);
        $unit = $this->resolveUnit($scope, $unitBisnisId);

        $barangQuery = Barang::query()
            ->with(['kategori:id_kategori,nama', 'satuan:id_satuan,nama,nama_panjang'])
            ->where('is_aktif', true)
            ->when($unit instanceof UnitBisnis, static fn (Builder $query): Builder => $query->whereDoesntHave(
                'stoks',
                static fn (Builder $stokQuery): Builder => $stokQuery
                    ->where('unit_bisnis_id', $unit->id)
                    ->where('is_aktif', false),
            ));

        $semanticSearch->apply($barangQuery, 'barangs', $trimmed);
        $barangResults = $barangQuery
            ->limit($fetchLimit)
            ->get(['id', 'kode', 'nama', 'kategori_id', 'satuan_id']);

        $existingStokAwalIds = ($barangResults->isEmpty() || ! $unit instanceof UnitBisnis)
            ? []
            : MutasiStok::query()
                ->where('unit_bisnis_id', $unit->id)
                ->where('jenis_mutasi', MutasiStok::JENIS_STOK_AWAL)
                ->whereIn('barang_id', $barangResults->pluck('id'))
                ->pluck('barang_id')
                ->mapWithKeys(static fn (int|string $id): array => [(int) $id => true])
                ->all();

        $merged = [];

        foreach ($barangResults as $barang) {
            $codeKey = strtoupper(trim($barang->kode));
            $merged[$codeKey] = [
                'kode_barang' => $barang->kode,
                'nama_barang' => $barang->nama,
                'kategori' => $barang->kategori?->nama ?? '',
                'satuan' => $barang->satuan?->nama ?? ($barang->satuan?->nama_panjang ?? ''),
                'satuan_nama' => $barang->satuan?->nama ?? '',
                'source' => 'barang',
                'stok_awal_exists' => isset($existingStokAwalIds[(int) $barang->id]),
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

    public function analyzeImportFile(
        UploadedFile $file,
        int $sheetIndex,
        int $headingRow,
        array $mapping,
        string $scope = 'store',
        ?int $unitBisnisId = null,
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

        return $this->analyzeImportRows($rows, $scope, $unitBisnisId);
    }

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

    public function analyzeImportRows(array $rows, string $scope = 'store', ?int $unitBisnisId = null): array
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
            'needs_completion' => 0,
        ];
        $unit = $this->resolveUnit($scope, $unitBisnisId);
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
            $satuanKeys = collect($chunk)
                ->flatMap(fn (array $row): array => $this->satuanLookup((string) ($row['satuan'] ?? ''))['keys'])
                ->filter()
                ->unique()
                ->values();
            $existingBarang = collect();
            if ($codes->isNotEmpty() || $names->isNotEmpty()) {
                $existingBarang = Barang::withTrashed()
                    ->with(['kategori:id_kategori,nama', 'satuan:id_satuan,nama,nama_panjang'])
                    ->where(function ($query) use ($codes, $names): void {
                        if ($codes->isNotEmpty()) {
                            $query->whereIn(DB::raw('UPPER(TRIM(kode))'), $codes);
                        }

                        if ($names->isNotEmpty()) {
                            $method = $codes->isNotEmpty() ? 'orWhereIn' : 'whereIn';
                            $query->{$method}(DB::raw('LOWER(TRIM(nama))'), $names);
                        }
                    })
                    ->get(['id', 'kode', 'nama', 'kategori_id', 'satuan_id', 'is_aktif', 'deleted_at']);
            }
            $categoriesByLower = $categoryNames->isEmpty()
                ? collect()
                : KategoriBarang::withTrashed()
                    ->whereIn(DB::raw('LOWER(TRIM(nama))'), $categoryNames)
                    ->get(['id_kategori', 'nama', 'is_aktif', 'deleted_at'])
                    ->keyBy(static fn (KategoriBarang $kat): string => mb_strtolower(trim($kat->nama)));
            $satuansByKey = $satuanKeys->isEmpty()
                ? []
                : $this->mapSatuansByKeys(
                    Satuan::withTrashed()
                        ->where(function ($query) use ($satuanKeys): void {
                            $query->whereIn(DB::raw('LOWER(TRIM(nama))'), $satuanKeys)
                                ->orWhereIn(DB::raw('LOWER(TRIM(nama_panjang))'), $satuanKeys);
                        })
                        ->get(['id_satuan', 'nama', 'nama_panjang', 'is_aktif', 'deleted_at'])
                );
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
                    ->get(['barang_id', 'qty', 'is_aktif'])
                    ->keyBy('barang_id');
            $existingUnitMovementIds = ($scope !== 'unit_bisnis' || $existingBarang->isEmpty() || ! $unit instanceof UnitBisnis)
                ? collect()
                : MutasiStok::query()
                    ->where('unit_bisnis_id', $unit->id)
                    ->whereIn('barang_id', $existingBarang->pluck('id'))
                    ->where('status', 'posted')
                    ->where('jenis_mutasi', '!=', MutasiStok::JENIS_STOK_AWAL)
                    ->where('qty_perubahan', '!=', 0)
                    ->pluck('barang_id')
                    ->flip();
            $existingSatuans = Satuan::query()
                ->whereIn('id_satuan', $existingBarang->pluck('satuan_id')->filter()->unique())
                ->get(['id_satuan', 'nama', 'nama_panjang'])
                ->keyBy('id_satuan');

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
                $satuan = trim((string) ($row['satuan'] ?? ''));
                $satuanLookup = $this->satuanLookup($satuan);
                $qtyRaw = trim((string) ($row['qty'] ?? ''));
                $numericQty = is_numeric($qtyRaw) ? (float) $qtyRaw : null;
                $qty = $numericQty !== null && floor($numericQty) === $numericQty
                    ? (int) $numericQty
                    : null;
                $hargaRaw = trim((string) ($row['harga_satuan'] ?? ''));
                $hargaSatuan = 0.0;
                if ($hargaRaw !== '') {
                    if (! is_numeric($hargaRaw) || (float) $hargaRaw < 0) {
                        $issues[] = 'harga_satuan harus berupa angka minimal 0';
                    } else {
                        $hargaSatuan = (float) $hargaRaw;
                    }
                }
                if ($scope === 'unit_bisnis' && $numericQty !== null && $numericQty > 0 && $hargaRaw === '') {
                    $issues[] = 'HPP awal wajib diisi jika qty stok awal lebih dari 0';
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
                $needsMasterCompletion = false;
                $resolvedKategori = $kategori;
                $resolvedSatuan = $satuan;

                if ($issues === []) {
                    $byKode = $existingKodes->get($kode);
                    $byNama = $existingNamas->get($lowerNama);
                    $existing = $byKode ?? $byNama;

                    if ($byKode && mb_strtolower(trim($byKode->nama)) !== $lowerNama) {
                        $issues[] = "Kode '{$kode}' sudah digunakan oleh barang '{$byKode->nama}'.";
                    } elseif ($byNama && strtoupper(trim($byNama->kode)) !== $kode) {
                        $issues[] = "Nama '{$nama}' sudah digunakan dengan kode '{$byNama->kode}'.";
                    }

                    $katRecord = $lowerKategori !== '' ? $categoriesByLower->get($lowerKategori) : null;
                    if ($katRecord instanceof KategoriBarang && ($katRecord->trashed() || ! $katRecord->is_aktif)) {
                        $issues[] = "Kategori '{$kategori}' sedang nonaktif.";
                    }

                    $satRecord = $satuan !== '' ? $this->findSatuanForInput($satuansByKey, $satuan) : null;
                    if ($satRecord instanceof Satuan && ($satRecord->trashed() || ! $satRecord->is_aktif)) {
                        $issues[] = "Satuan '{$satuan}' sedang nonaktif.";
                    }

                    if ($satuan !== '' && ! $satRecord instanceof Satuan) {
                        $unitNama = trim((string) ($satuanLookup['names']['nama'] ?? ''));
                        $unitNamaPanjang = trim((string) ($satuanLookup['names']['nama_panjang'] ?? ''));

                        if ($unitNama === '') {
                            $issues[] = 'Satuan tidak valid; gunakan nama atau singkatan satuan.';
                        } elseif (mb_strlen($unitNama) > 30) {
                            $issues[] = 'Nama satuan maksimal 30 karakter.';
                        } elseif (mb_strlen($unitNamaPanjang) > 50) {
                            $issues[] = 'Nama panjang satuan maksimal 50 karakter.';
                        }
                    }

                    if ($lowerKategori !== '' && ! isset($categoriesByLower[$lowerKategori]) && mb_strlen($kategori) > 100) {
                        $issues[] = 'Nama kategori maksimal 100 karakter.';
                    }

                    if ($existing instanceof Barang) {
                        if ($existing->trashed() || ! $existing->is_aktif) {
                            $issues[] = "Barang '{$existing->nama}' sedang nonaktif.";
                        }

                        $unitStok = $existingUnitStoks->get($existing->id);
                        if ($unitStok instanceof Stok && ! $unitStok->is_aktif) {
                            $issues[] = "Stok barang '{$existing->nama}' dinonaktifkan di gudang {$unitLabel}.";
                        }
                        if (
                            $scope === 'unit_bisnis'
                            && (
                                ($unitStok instanceof Stok && (float) $unitStok->qty > 0)
                                || $existingUnitMovementIds->has($existing->id)
                            )
                        ) {
                            $issues[] = "Saldo atau riwayat mutasi '{$existing->nama}' sudah ada di gudang {$unitLabel}; stok awal hanya dapat dicatat sebelum transaksi berjalan.";
                        }

                        $stokAwalSudahAda = $existingStokAwalIds->has($existing->id);
                        if ($stokAwalSudahAda) {
                            $issues[] = "Stok awal untuk barang ini sudah pernah tercatat di gudang {$unitLabel}.";
                        }

                        $existingKategori = trim((string) ($existing->kategori?->nama ?? ''));
                        if ($kategori === '') {
                            $resolvedKategori = $existingKategori;
                        } elseif ($existingKategori !== '' && mb_strtolower($existingKategori) !== $lowerKategori) {
                            $issues[] = "Kategori tidak cocok dengan katalog barang ('{$existingKategori}').";
                        }

                        $satuanExisting = $existingSatuans->get($existing->satuan_id);
                        if ($satuan === '') {
                            $resolvedSatuan = trim((string) ($satuanExisting?->nama ?? ''));
                        } elseif ($satuanExisting) {
                            $existingUnitKeys = array_values(array_filter([
                                mb_strtolower(trim((string) $satuanExisting->nama)),
                                mb_strtolower(trim((string) $satuanExisting->nama_panjang)),
                            ], static fn (string $value): bool => $value !== ''));

                            if (array_intersect($satuanLookup['keys'], $existingUnitKeys) === []) {
                                $issues[] = "Satuan tidak cocok: barang existing menggunakan '{$satuanExisting->nama}'.";
                            }
                        }

                        $needsMasterCompletion = ($existing->kategori?->isPlaceholder() ?? false)
                            || ($satuanExisting?->isPlaceholder() ?? false);
                    }

                    if ($issues === []) {
                        if (! $existing instanceof Barang) {
                            $isNewBarang = true;
                            $note = "Barang baru akan ditambahkan otomatis ke Master Barang dan stok gudang {$unitLabel}.";
                            $preparationNotes[] = $note;
                            $warnings[] = $note;

                            if ($kategori === '') {
                                $resolvedKategori = KategoriBarang::PLACEHOLDER_NAME;
                                $needsMasterCompletion = true;
                                $preparationNotes[] = "Kategori otomatis diisi '".KategoriBarang::PLACEHOLDER_NAME."' (lengkapi menyusul di Master Barang).";
                            } elseif (! $katRecord instanceof KategoriBarang) {
                                $preparationNotes[] = "Kategori baru '{$kategori}' akan dibuat otomatis.";
                            }

                            if ($satuan === '') {
                                $resolvedSatuan = Satuan::PLACEHOLDER_NAME;
                                $needsMasterCompletion = true;
                                $preparationNotes[] = "Satuan otomatis diisi '".Satuan::PLACEHOLDER_NAME."' (lengkapi menyusul di Master Barang).";
                            } elseif (! $satRecord instanceof Satuan) {
                                $unitName = $satuanLookup['names']['nama'];
                                $preparationNotes[] = "Satuan baru '{$unitName}' akan dibuat otomatis.";
                            }
                        } else {
                            $preparationNotes[] = "Menggunakan data katalog barang yang sudah ada untuk stok gudang {$unitLabel}.";
                            if ($needsMasterCompletion) {
                                $preparationNotes[] = 'Kategori/Satuan barang ini masih placeholder; lengkapi di Master Barang sebelum transaksi.';
                            }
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
                    'kategori' => $resolvedKategori,
                    'satuan' => $resolvedSatuan,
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
                    'needs_master_completion' => $needsMasterCompletion,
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
                if ($needsMasterCompletion && in_array($status, ['ok', 'new'], true)) {
                    $summary['needs_completion']++;
                }
            }
        }

        return [
            'rows' => $results,
            'summary' => $summary,
        ];
    }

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
                    ->map(static fn (array $row): string => mb_strtolower(trim((string) ($row['kategori'] ?? ''))))
                    ->filter()
                    ->unique()
                    ->values();
                $satuanKeys = collect($chunk)
                    ->flatMap(fn (array $row): array => $this->satuanLookup((string) ($row['satuan'] ?? ''))['keys'])
                    ->filter()
                    ->unique()
                    ->values();
                $existingBarangs = $codes->isEmpty() && $lowerNames->isEmpty()
                    ? collect()
                    : Barang::query()
                        ->where(static function (Builder $query) use ($codes, $lowerNames): void {
                            if ($codes->isNotEmpty()) {
                                $query->whereIn(DB::raw('UPPER(TRIM(kode))'), $codes);
                            }

                            if ($lowerNames->isNotEmpty()) {
                                $method = $codes->isNotEmpty() ? 'orWhereIn' : 'whereIn';
                                $query->{$method}(DB::raw('LOWER(nama)'), $lowerNames);
                            }
                        })
                        ->with(['kategori:id_kategori,nama', 'satuan:id_satuan,nama,nama_panjang'])
                        ->lockForUpdate()
                        ->orderBy('id')
                        ->get(['id', 'kategori_id', 'satuan_id', 'kode', 'nama', 'minimum_stok', 'harga_satuan', 'is_aktif']);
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
                        ->get(['id', 'barang_id', 'lokasi_id', 'qty', 'minimum_stok', 'hpp_terakhir', 'is_aktif'])
                        ->keyBy('barang_id')
                        ->all();
                $existingUnitMovementIds = ($scope !== 'unit_bisnis' || $existingBarangs->isEmpty())
                    ? []
                    : MutasiStok::query()
                        ->where('unit_bisnis_id', $unit->id)
                        ->whereIn('barang_id', $existingBarangs->pluck('id'))
                        ->where('status', 'posted')
                        ->where('jenis_mutasi', '!=', MutasiStok::JENIS_STOK_AWAL)
                        ->where('qty_perubahan', '!=', 0)
                        ->pluck('barang_id')
                        ->mapWithKeys(static fn (int|string $id): array => [(int) $id => true])
                        ->all();
                $categoriesByLower = $categoryNames->isEmpty()
                    ? []
                    : KategoriBarang::withTrashed()
                        ->whereIn(DB::raw('LOWER(TRIM(nama))'), $categoryNames)
                        ->orderBy('id_kategori')
                        ->get(['id_kategori', 'nama', 'is_aktif', 'deleted_at'])
                        ->keyBy(static fn (KategoriBarang $kategori): string => mb_strtolower(trim($kategori->nama)))
                        ->all();
                $satuansByKey = $satuanKeys->isEmpty()
                    ? []
                    : $this->mapSatuansByKeys(
                        Satuan::withTrashed()
                            ->where(function ($query) use ($satuanKeys): void {
                                $query->whereIn(DB::raw('LOWER(TRIM(nama))'), $satuanKeys)
                                    ->orWhereIn(DB::raw('LOWER(TRIM(nama_panjang))'), $satuanKeys);
                            })
                            ->get(['id_satuan', 'nama', 'nama_panjang', 'is_aktif', 'deleted_at'])
                    );

                $stokUpsertBatch = [];
                $mutasiPending = [];
                $now = now();

                foreach ($chunk as $index => $row) {
                    try {
                        $kode = strtoupper(trim((string) $row['kode_barang']));
                        $nama = trim((string) $row['nama_barang']);
                        $categoryInput = trim((string) ($row['kategori'] ?? ''));
                        $satuanInput = trim((string) ($row['satuan'] ?? ''));
                        $qtyAwal = (float) ($row['qty'] ?? 0);
                        $hargaInput = trim((string) ($row['harga_satuan'] ?? ''));
                        if ($scope === 'unit_bisnis' && $qtyAwal > 0 && $hargaInput === '') {
                            throw new RuntimeException('HPP awal wajib diisi jika qty stok awal lebih dari 0.');
                        }

                        $barangByKode = $barangsByCode[$kode] ?? null;
                        $barangByNama = $barangsByName[mb_strtolower($nama)] ?? null;
                        $barang = $barangByKode ?? $barangByNama;

                        if ($barangByKode && mb_strtolower(trim($barangByKode->nama)) !== mb_strtolower($nama)) {
                            throw new RuntimeException("Kode '{$kode}' sudah digunakan oleh barang '{$barangByKode->nama}'.");
                        }
                        if ($barangByNama && strtoupper(trim($barangByNama->kode)) !== $kode) {
                            throw new RuntimeException("Nama '{$nama}' sudah digunakan dengan kode '{$barangByNama->kode}'.");
                        }

                        if ($barang && ! $barang->is_aktif) {
                            throw new RuntimeException("Barang '{$barang->nama}' sedang nonaktif.");
                        }

                        if ($barang && isset($existingStokAwalIds[(int) $barang->id])) {
                            throw new RuntimeException("Stok awal untuk barang ini sudah pernah tercatat di {$unit->nama}.");
                        }

                        $existingStokInUnit = $barang
                            ? ($existingStoksByBarang[(int) $barang->id] ?? null)
                            : null;

                        if ($existingStokInUnit instanceof Stok && ! $existingStokInUnit->is_aktif) {
                            throw new RuntimeException("Stok barang '{$barang->nama}' dinonaktifkan di gudang {$unit->nama}.");
                        }
                        if (
                            $scope === 'unit_bisnis'
                            && $barang instanceof Barang
                            && (
                                ($existingStokInUnit instanceof Stok && (float) $existingStokInUnit->qty > 0)
                                || isset($existingUnitMovementIds[(int) $barang->id])
                            )
                        ) {
                            throw new RuntimeException("Saldo atau riwayat mutasi '{$barang->nama}' sudah ada di gudang {$unit->nama}; stok awal hanya dapat dicatat sebelum transaksi berjalan.");
                        }

                        $satuanLookup = $satuanInput !== '' ? $this->satuanLookup($satuanInput) : null;

                        if ($barang && $satuanLookup !== null && $barang->satuan instanceof Satuan) {
                            $existingUnitKeys = array_values(array_filter([
                                mb_strtolower(trim((string) $barang->satuan->nama)),
                                mb_strtolower(trim((string) $barang->satuan->nama_panjang)),
                            ], static fn (string $value): bool => $value !== ''));

                            if (array_intersect($satuanLookup['keys'], $existingUnitKeys) === []) {
                                throw new RuntimeException("Satuan tidak cocok: barang existing menggunakan '{$barang->satuan->nama}'.");
                            }
                        }

                        if ($barang instanceof Barang && $categoryInput === '') {
                            $kategoriId = (int) $barang->kategori_id;
                        } else {
                            $categoryName = $categoryInput !== '' ? $categoryInput : KategoriBarang::PLACEHOLDER_NAME;
                            $categoryKey = mb_strtolower($categoryName);
                            $kategori = $categoriesByLower[$categoryKey] ?? null;
                            if ($kategori instanceof KategoriBarang && ($kategori->trashed() || ! $kategori->is_aktif)) {
                                throw new RuntimeException("Kategori '{$categoryName}' sedang nonaktif.");
                            }
                            if (! $kategori) {
                                $normalizedCategoryName = trim((string) preg_replace('/\s+/u', ' ', $categoryName));
                                $kategori = KategoriBarang::query()->firstOrCreate(
                                    ['nama' => $normalizedCategoryName],
                                    ['is_aktif' => true],
                                );
                                $categoriesByLower[$categoryKey] = $kategori;
                                $categoriesByLower[mb_strtolower($normalizedCategoryName)] = $kategori;
                            }
                            $kategoriId = (int) $kategori->getKey();
                        }

                        if ($barang instanceof Barang && $satuanInput === '') {
                            $satuanId = (int) $barang->satuan_id;
                        } else {
                            $resolvedSatuanInput = $satuanInput !== '' ? $satuanInput : Satuan::PLACEHOLDER_NAME;
                            $resolvedSatuanLookup = $satuanInput !== ''
                                ? $satuanLookup
                                : [
                                    'names' => ['nama' => Satuan::PLACEHOLDER_NAME, 'nama_panjang' => Satuan::PLACEHOLDER_NAME],
                                    'keys' => [mb_strtolower(Satuan::PLACEHOLDER_NAME)],
                                ];
                            $satuan = $this->findSatuanForInput($satuansByKey, $resolvedSatuanInput);
                            if ($satuan instanceof Satuan && ($satuan->trashed() || ! $satuan->is_aktif)) {
                                throw new RuntimeException("Satuan '{$resolvedSatuanInput}' sedang nonaktif.");
                            }
                            if (! $satuan) {
                                $satuan = Satuan::query()->firstOrCreate(
                                    ['nama' => $resolvedSatuanLookup['names']['nama']],
                                    [
                                        'nama_panjang' => $resolvedSatuanLookup['names']['nama_panjang'],
                                        'is_aktif' => true,
                                    ],
                                );
                                foreach ($resolvedSatuanLookup['keys'] as $satuanKey) {
                                    $satuansByKey[$satuanKey] = $satuan;
                                }
                            }
                            $satuanId = (int) $satuan->getKey();
                        }

                        $hargaSatuan = isset($row['harga_satuan']) && is_numeric($row['harga_satuan'])
                            ? max(0.0, (float) $row['harga_satuan'])
                            : 0.0;
                        $minimumStok = isset($row['minimum_stok']) && is_numeric($row['minimum_stok'])
                            ? max(0, (int) $row['minimum_stok'])
                            : null;

                        $isNewBarang = ! $barang instanceof Barang;
                        $barang = $this->masterBarangService->resolveOrCreateFromInput(
                            input: [
                                'kode' => $kode,
                                'nama' => $nama,
                                'kategori_id' => $kategoriId,
                                'satuan_id' => $satuanId,
                                'harga_satuan' => 0,
                            ],
                            unitBisnisIds: [(int) $unit->id],
                            minimumStok: $minimumStok,
                            hppTerakhir: $hargaSatuan > 0 ? $hargaSatuan : null,
                        );
                        $barang->loadMissing('satuan:id_satuan,nama,nama_panjang');
                        if ($isNewBarang) {
                            $created++;
                        }

                        $existingStok = $existingStoksByBarang[(int) $barang->id] ?? null;
                        $saldoSebelum = $existingStok ? (float) $existingStok->qty : 0.0;
                        $saldoSesudah = round($saldoSebelum + $qtyAwal, 3);
                        $lokasiText = mb_strtolower(trim((string) ($row['lokasi'] ?? '')));
                        $lokasiId = $lokasiText !== '' ? ($lokasiByKey[$lokasiText] ?? null) : ($existingStok?->lokasi_id);
                        $effectiveMinStok = $minimumStok
                            ?? ($existingStok
                                ? (float) $existingStok->minimum_stok
                                : ((float) ($barang->minimum_stok ?? 0) ?: 10.0));
                        $effectiveHarga = $hargaSatuan;
                        $nilaiPersediaan = round($saldoSesudah * $effectiveHarga, 4);
                        $nilaiMutasi = round($qtyAwal * $effectiveHarga, 4);

                        $stokUpsertBatch[(int) $barang->id] = [
                            'unit_bisnis_id' => $unit->id,
                            'barang_id' => $barang->id,
                            'lokasi_id' => $lokasiId,
                            'qty' => $saldoSesudah,
                            'nilai_persediaan' => $nilaiPersediaan,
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
                            'arah' => 'masuk',
                            'referensi_type' => Stok::class,
                            'qty_perubahan' => $qtyAwal,
                            'saldo_sebelum' => $saldoSebelum,
                            'saldo_sesudah' => $saldoSesudah,
                            'harga_satuan' => $effectiveHarga,
                            'nilai_mutasi' => $nilaiMutasi,
                            'saldo_nilai_setelah' => $nilaiPersediaan,
                            'keterangan' => '[Import] '.(trim((string) ($row['catatan'] ?? '')) ?: ($catatanUmum ?? 'Import Data Awal')),
                            'created_by' => $userId,
                            'posted_at' => $now,
                            'status' => 'posted',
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
                        ['unit_bisnis_id', 'barang_id'],
                        ['lokasi_id', 'qty', 'nilai_persediaan', 'minimum_stok', 'hpp_terakhir', 'is_aktif', 'updated_at'],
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

                    if ($scope === 'unit_bisnis') {
                        foreach (array_keys($stokUpsertBatch) as $barangId) {
                            $this->dailyHppService->recalculateDailyBucket(
                                $unit,
                                (int) $barangId,
                                $tanggalAcuan,
                                $userId,
                            );
                        }
                    }
                }
            }

            return ['success_count' => $success, 'created_count' => $created, 'skipped_count' => 0, 'error_rows' => $errors];
        });
    }

    /**
     * @return array{names: array{nama:string, nama_panjang:string}, keys: array<int, string>}
     */
    private function satuanLookup(string $input): array
    {
        $names = SatuanService::resolveNames($input);
        $keys = array_values(array_unique(array_filter([
            mb_strtolower(trim($input)),
            mb_strtolower(trim($names['nama'])),
            mb_strtolower(trim($names['nama_panjang'])),
        ], static fn (string $value): bool => $value !== '')));

        return ['names' => $names, 'keys' => $keys];
    }

    /**
     * @param  iterable<int, Satuan>  $satuans
     * @return array<string, Satuan>
     */
    private function mapSatuansByKeys(iterable $satuans): array
    {
        $map = [];

        foreach ($satuans as $satuan) {
            foreach ([$satuan->nama, $satuan->nama_panjang] as $name) {
                $key = mb_strtolower(trim((string) $name));
                if ($key !== '' && ! isset($map[$key])) {
                    $map[$key] = $satuan;
                }
            }
        }

        return $map;
    }

    /**
     * @param  array<string, Satuan>  $map
     */
    private function findSatuanForInput(array $map, string $input): ?Satuan
    {
        foreach ($this->satuanLookup($input)['keys'] as $key) {
            if (isset($map[$key])) {
                return $map[$key];
            }
        }

        return null;
    }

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

        $defaultKeys = ['kode_barang', 'nama_barang', 'qty', 'harga_satuan', 'minimum_stok', 'catatan'];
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
            'hpp' => 'harga_satuan',
            'hpp_awal' => 'harga_satuan',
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

    public function readStoreExcelRows(UploadedFile $file): array
    {
        return $this->readRowsViaSheetImport(
            $file,
            StoreStockRowsImport::SHEET_NAME,
            static fn ($stream, string $sheetName): StoreStockRowsImport => new StoreStockRowsImport($stream, $sheetName),
        );
    }

    public function readUnitExcelRows(UploadedFile $file): array
    {
        return $this->readRowsViaSheetImport(
            $file,
            UnitStockRowsImport::SHEET_NAME,
            static fn ($stream, string $sheetName): UnitStockRowsImport => new UnitStockRowsImport($stream, $sheetName),
        );
    }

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
        if ($unitBisnisId === null) {
            return null;
        }

        return ($this->unitResolver ?? app(UnitBisnisContextResolver::class))
            ->resolve(null, $scope, $unitBisnisId);
    }
}
