<?php

declare(strict_types=1);

namespace App\Services\Store;

use App\Jobs\GenerateVectorEmbedding;
use App\Models\Barang;
use App\Models\KategoriBarang;
use App\Models\Penerimaan;
use App\Models\Satuan;
use App\Models\Supplier;
use App\Models\UnitBisnis;
use App\Services\Inventory\ReceiptQuantityCalculator;
use App\Services\Inventory\StockLedgerService;
use App\Services\SemanticSearchService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

final readonly class PenerimaanStoreService
{
    public function __construct(
        private SemanticSearchService $semanticSearch,
        private ?StockLedgerService $stockLedgerService = null,
        private ?ReceiptQuantityCalculator $quantityCalculator = null,
    ) {}

    public function getListingData(array $filters, int $perPage = 20, ?int $unitBisnisId = null): array
    {
        $supplier = trim($filters['supplier'] ?? '');
        $search = trim($filters['search'] ?? '');
        $today = today();

        $firstReceiptDate = $unitBisnisId === null
            ? null
            : Penerimaan::query()
                ->where('unit_bisnis_id', $unitBisnisId)
                ->min('tanggal_penerimaan');

        $dateFrom = $filters['date_from']
            ?? ($firstReceiptDate ? Carbon::parse($firstReceiptDate)->toDateString() : $today->copy()->startOfYear()->toDateString());
        $dateTo = $filters['date_to'] ?? $today->toDateString();

        if ($dateTo < $dateFrom) {
            throw ValidationException::withMessages([
                'date_to' => 'Tanggal akhir tidak boleh lebih awal dari tanggal awal.',
            ]);
        }

        $now = now();
        $nomorRcvDatePrefix = $this->receiptNumberDatePrefix($now);
        $receiptNumberOptions = $this->receiptNumberOptions(
            ($unitBisnisId === null
                ? Penerimaan::query()->whereRaw('1 = 0')
                : Penerimaan::query()->where('unit_bisnis_id', $unitBisnisId))
                ->with('supplier:id_supplier,nama')
                ->where('nomor_penerimaan', 'like', $nomorRcvDatePrefix.'%')
                ->get(['nomor_penerimaan', 'supplier_id'])
                ->map(static fn (Penerimaan $p): object => (object) [
                    'nomor_penerimaan' => $p->nomor_penerimaan,
                    'sumber_supplier' => $p->supplier?->nama,
                ])
                ->all(),
            $now,
        );

        $receiptQuery = Penerimaan::query()
            ->when(
                $unitBisnisId === null,
                static fn ($q) => $q->whereRaw('1 = 0'),
                static fn ($q) => $q->where('unit_bisnis_id', $unitBisnisId),
            );

        if ($supplier !== '') {
            $receiptQuery->whereHas('supplier', static fn ($q) => $q->where('nama', $supplier));
        }

        $receiptQuery
            ->whereDate('tanggal_penerimaan', '>=', Carbon::parse($dateFrom)->toDateString())
            ->whereDate('tanggal_penerimaan', '<=', Carbon::parse($dateTo)->toDateString());

        if ($search !== '') {
            $this->semanticSearch->apply($receiptQuery, 'penerimaans', $search, 'search');
        }

        $penerimaans = $receiptQuery
            ->select([
                'id',
                'nomor_penerimaan',
                'unit_bisnis_id',
                'supplier_id',
                'dicatat_oleh',
                'pemesan',
                'pengambil_barang',
                'metode_pembayaran',
                'tanpa_surat_jalan',
                'alasan_tanpa_sj',
                'tanggal_penerimaan',
                'status',
            ])
            ->with([
                'details:id,penerimaan_id,barang_id,qty_receipt,qty_fisik,qty_baik,qty_real,qty_return,kondisi,qty_rusak,qty_kurang,qty_lebih,qty_ditahan,qty_kurang_po,pemakai,cost,total_netto',
                'details.barang:id,nama',
                'supplier:id_supplier,nama',
                'pencatat:id,name',
            ])
            ->orderByDesc('tanggal_penerimaan')
            ->orderByDesc('id')
            ->paginate($perPage)
            ->withQueryString();

        $suppliers = Supplier::query()
            ->where('is_aktif', true)
            ->orderBy('nama')
            ->pluck('nama');

        $barangs = Barang::query()
            ->with(['kategori:id_kategori,nama', 'satuan:id_satuan,nama'])
            ->where('is_aktif', true)
            ->orderBy('nama')
            ->get(['id', 'kode', 'nama', 'kategori_id', 'satuan_id']);

        $satuans = Satuan::query()
            ->where('is_aktif', true)
            ->orderBy('nama')
            ->get(['id_satuan', 'nama', 'nama_panjang']);
        $kategoriList = KategoriBarang::query()
            ->where('is_aktif', true)
            ->orderBy('nama')
            ->get(['id_kategori', 'nama']);

        return [
            'penerimaans' => $penerimaans,
            'barangs' => $barangs,
            'satuans' => $satuans,
            'kategoriList' => $kategoriList,
            'nomorRcvDatePrefix' => $nomorRcvDatePrefix,
            'receiptSupplierPrefixes' => $receiptNumberOptions['supplierPrefixes'],
            'receiptNextSequence' => $receiptNumberOptions['nextSequence'],
            'receiptUsedTokens' => $receiptNumberOptions['usedTokens'],
            'suppliers' => $suppliers,
            'supplier' => $supplier,
            'dateFrom' => $dateFrom,
            'dateTo' => $dateTo,
        ];
    }

    public function createReceipts(
        array $validated,
        array $sourceGroups,
        ?string $fotoPath,
        int $userId,
        ?int $unitBisnisId = null,
    ): array {
        $itemCount = array_sum(array_map(
            static fn (array $group): int => count($group['items']),
            $sourceGroups,
        ));

        $status = ($validated['status'] ?? 'posted') === 'draft' ? 'draft' : 'posted';
        $storeUnit = $this->findStoreUnit($unitBisnisId);
        abort_if(! $storeUnit instanceof UnitBisnis, 422, 'Unit Store tidak ditemukan.');

        return DB::transaction(function () use ($validated, $sourceGroups, $fotoPath, $userId, $itemCount, $status, $storeUnit): array {
            $postingDate = now();
            $receiptDate = Carbon::parse($validated['tanggal_diterima']);
            $receiptNumberPrefix = $this->receiptNumberDatePrefix($postingDate);

            if (DB::connection()->getDriverName() === 'pgsql') {
                DB::statement('SELECT pg_advisory_xact_lock(?)', [crc32('penerimaan_store_rcv_'.$postingDate->toDateString())]);
            }

            $existingReceipts = Penerimaan::query()
                ->with('supplier:id_supplier,nama')
                ->where('unit_bisnis_id', $storeUnit->id)
                ->where('nomor_penerimaan', 'like', $receiptNumberPrefix.'%')
                ->lockForUpdate()
                ->get(['nomor_penerimaan', 'supplier_id'])
                ->map(static fn (Penerimaan $p): object => (object) [
                    'nomor_penerimaan' => $p->nomor_penerimaan,
                    'sumber_supplier' => $p->supplier?->nama,
                ]);

            $prefixesBySupplier = $this->validateReceiptPrefixesForGroups($sourceGroups, $existingReceipts->all(), $postingDate);
            $sequence = $this->receiptNumberOptions($existingReceipts->all(), $postingDate)['nextSequence'];
            $nomorPenerimaanList = [];
            $detailRows = [];
            $receiptsForEmbedding = [];
            $receiptsWithCalc = [];
            $timestamp = $postingDate;

            foreach ($sourceGroups as $sourceGroup) {
                $items = $sourceGroup['items'];
                $firstItem = $items[0];
                $nomorRcvPrefix = $prefixesBySupplier[$sourceGroup['sumber_supplier']];
                $nomorPenerimaan = $nomorRcvPrefix.sprintf('%04d', $sequence++);

                if ($nomorPenerimaan !== $sourceGroup['nomor_penerimaan_preview']) {
                    throw ValidationException::withMessages([
                        'source_groups' => 'Nomor penerimaan berubah karena penerimaan lain baru saja disimpan. Muat ulang halaman sebelum mencoba lagi.',
                    ]);
                }

                $supplierModel = Supplier::query()->firstOrCreate(
                    ['nama' => $sourceGroup['sumber_supplier']],
                    ['is_aktif' => true],
                );
                $belumAdaSuratJalan = (bool) ($sourceGroup['tanpa_surat_jalan'] ?? false);

                $penerimaanHeader = Penerimaan::create([
                    'nomor_penerimaan' => $nomorPenerimaan,
                    'unit_bisnis_id' => $storeUnit->id,
                    'sumber_penerimaan' => 'supplier',
                    'supplier_id' => $supplierModel->id_supplier,
                    'pemesan' => $sourceGroup['pemesan'] ?? null,
                    'pengambil_barang' => $sourceGroup['pengambil_barang'] ?? null,
                    'metode_pembayaran' => $sourceGroup['metode_pembayaran'] ?? null,
                    'tanpa_surat_jalan' => $belumAdaSuratJalan,
                    'alasan_tanpa_sj' => $belumAdaSuratJalan ? ($sourceGroup['alasan_tanpa_sj'] ?? null) : null,
                    'tanggal_penerimaan' => $receiptDate->toDateString(),
                    'status' => $status,
                    'catatan' => $validated['catatan'] ?? $sourceGroup['catatan_rekap'] ?? null,
                    'pelaksana_fisik_id' => $userId,
                    'dicatat_oleh' => $userId,
                    'posted_by' => $status === 'posted' ? $userId : null,
                    'posted_at' => $status === 'posted' ? $timestamp : null,
                    'file_bukti_path' => $fotoPath,
                ]);

                $calculator = $this->quantityCalculator ?? app(ReceiptQuantityCalculator::class);
                $calculatedItems = [];

                foreach ($items as $idxItem => $item) {
                    $qtySj = isset($item['qty_sj']) && $item['qty_sj'] !== ''
                        ? (float) $item['qty_sj']
                        : (float) $item['qty_diterima'];
                    $qtyFisik = isset($item['qty_fisik']) && $item['qty_fisik'] !== ''
                        ? (float) $item['qty_fisik']
                        : (float) $item['qty_diterima'];
                    $qtyRusak = (float) ($item['qty_rusak'] ?? 0);
                    $calc = $calculator->calculate($qtySj, $qtyFisik, $qtyRusak);
                    $cost = (float) ($item['harga_satuan'] ?? 0);
                    $calculatedItems[] = ['item' => $item, 'calc' => $calc, 'cost' => $cost];

                    $detailRows[] = [
                        'penerimaan_id' => $penerimaanHeader->id,
                        'barang_id' => $item['barang_id'],
                        'qty_receipt' => $calc['qty_sj'],
                        'qty_fisik' => $calc['qty_fisik'],
                        'qty_baik' => $calc['qty_baik'],
                        'qty_real' => $calc['qty_masuk_stok'],
                        'qty_return' => 0,
                        'kondisi' => $calc['kondisi'],
                        'qty_rusak' => $calc['qty_rusak'],
                        'qty_kurang' => $calc['qty_kurang'],
                        'qty_lebih' => $calc['qty_lebih'],
                        'qty_ditahan' => $calc['qty_ditahan'],
                        'qty_kurang_po' => $calc['qty_kurang_po'],
                        'pemakai' => filled($item['pemakai'] ?? null) ? $item['pemakai'] : null,
                        'satuan_id' => $item['satuan_id'],
                        'cost' => $cost,
                        'total_netto' => round($calc['qty_masuk_stok'] * $cost, 4),
                        'urutan_sumber' => $idxItem + 1,
                        'catatan' => $item['catatan'] ?? null,
                        'created_at' => $timestamp,
                        'updated_at' => $timestamp,
                    ];
                }

                $receiptsForEmbedding[] = $penerimaanHeader;
                $receiptsWithCalc[] = ['header' => $penerimaanHeader, 'items' => $calculatedItems];
                $nomorPenerimaanList[] = $nomorPenerimaan;
            }

            foreach (array_chunk($detailRows, 500) as $detailChunk) {
                DB::table('detail_penerimaans')->insert($detailChunk);
            }

            if ($status === 'posted' && $storeUnit instanceof UnitBisnis) {
                $ledger = $this->stockLedgerService ?? app(StockLedgerService::class);
                $barangIds = collect($sourceGroups)
                    ->flatMap(static fn (array $group): array => array_column($group['items'], 'barang_id'))
                    ->unique()
                    ->values();
                $barangMap = Barang::query()->whereIn('id', $barangIds)->get()->keyBy('id');

                foreach ($receiptsWithCalc as $entry) {
                    $receiptHeader = $entry['header'];
                    foreach ($entry['items'] as $itemEntry) {
                        $item = $itemEntry['item'];
                        $calc = $itemEntry['calc'];
                        if ($calc['qty_masuk_stok'] <= 0) {
                            continue;
                        }
                        $barangModel = $barangMap->get((int) $item['barang_id']);
                        if (! $barangModel instanceof Barang) {
                            continue;
                        }

                        $ledger->recordIncomingReceipt(
                            unit: $storeUnit,
                            barang: $barangModel,
                            qty: $calc['qty_masuk_stok'],
                            hargaSatuan: $itemEntry['cost'],
                            tanggal: $postingDate->toDateString(),
                            lokasiId: isset($item['lokasi_id']) && $item['lokasi_id'] !== '' ? (int) $item['lokasi_id'] : null,
                            referensiType: Penerimaan::class,
                            referensiId: $receiptHeader->id,
                            catatan: "Penerimaan {$receiptHeader->nomor_penerimaan}",
                            userId: $userId,
                        );
                    }
                }
            }

            $queueConnection = (string) config('queue.default');
            $queueDriver = config("queue.connections.{$queueConnection}.driver");

            foreach ($receiptsForEmbedding as $receipt) {
                if ($queueDriver === 'sync') {
                    Log::warning('Store receipt embedding skipped because the queue connection is synchronous.', [
                        'receipt_id' => $receipt->id,
                    ]);

                    continue;
                }

                $semanticText = $receipt->getSemanticText();

                DB::afterCommit(static function () use ($receipt, $semanticText): void {
                    try {
                        Bus::dispatch(new GenerateVectorEmbedding($receipt, $semanticText));
                    } catch (\Throwable $exception) {
                        report($exception);
                    }
                });
            }

            return [
                'numbers' => $nomorPenerimaanList,
                'item_count' => $itemCount,
            ];
        });
    }

    public function normalizeSourceGroups(
        Request|array $input,
        bool $tanpaSj = false,
        ?string $alasanTanpaSj = null,
        array $legacyItems = []
    ): array {
        if ($input instanceof Request) {
            $tanpaSj = $input->boolean('tanpa_surat_jalan');
            $alasanTanpaSj = $input->input('alasan_tanpa_sj');
            $legacyItems = $input->input('items', []);
            $data = $input->all();
        } else {
            $data = $input;
        }

        $sourceGroups = $data['source_groups'] ?? null;

        if (is_array($sourceGroups) && count($sourceGroups) > 0) {
            $sourceGroups = array_values(array_filter($sourceGroups, fn ($group) => is_array($group)));

            foreach ($sourceGroups as $index => &$group) {
                if (! isset($group['items']) && $index === 0 && count($legacyItems) > 0) {
                    $group['items'] = $legacyItems;
                }

                $group['tanpa_surat_jalan'] = $this->normalizeSuratJalanState(
                    $group['tanpa_surat_jalan'] ?? ($index === 0 ? $tanpaSj : false),
                );
                $group['alasan_tanpa_sj'] = $group['alasan_tanpa_sj'] ?? ($index === 0 ? $alasanTanpaSj : null);
                $group['items'] = $this->normalizeReceiptItems($group['items'] ?? []);
            }
            unset($group);

            return $sourceGroups;
        }

        return [[
            'po_referensi' => $data['po_referensi'] ?? null,
            'sumber_supplier' => $data['sumber_supplier'] ?? null,
            'pemesan' => $data['pemesan'] ?? null,
            'pengambil_barang' => $data['pengambil_barang'] ?? null,
            'metode_pembayaran' => $data['metode_pembayaran'] ?? 'Tunai',
            'catatan_rekap' => $data['catatan_rekap'] ?? null,
            'tanpa_surat_jalan' => $tanpaSj ? 'belum_ada' : 'ada',
            'alasan_tanpa_sj' => $alasanTanpaSj,
            'items' => $this->normalizeReceiptItems($data['items'] ?? $legacyItems),
        ]];
    }

    public function duplicateBarangIds(array $items): array
    {
        $counts = [];

        foreach ($items as $item) {
            $barangId = trim((string) ($item['barang_id'] ?? ''));
            if ($barangId !== '') {
                $counts[$barangId] = ($counts[$barangId] ?? 0) + 1;
            }
        }

        return array_map(
            'strval',
            array_keys(array_filter($counts, fn (int $count): bool => $count > 1)),
        );
    }

    public function conditionalValidationRules(array $sourceGroups): array
    {
        $rules = [];

        foreach ($sourceGroups as $groupIndex => $group) {
            if (($group['tanpa_surat_jalan'] ?? 'ada') === 'belum_ada') {
                $rules["source_groups.{$groupIndex}.alasan_tanpa_sj"] = ['required', 'string', 'min:3', 'max:1000'];
            }

            $groupItems = is_array($group['items'] ?? null) ? $group['items'] : [];
            $duplicateBarangIds = $this->duplicateBarangIds($groupItems);

            foreach ($groupItems as $itemIndex => $item) {
                if (! is_array($item)) {
                    continue;
                }

                if (in_array((string) ($item['barang_id'] ?? ''), $duplicateBarangIds, true)) {
                    $rules["source_groups.{$groupIndex}.items.{$itemIndex}.barang_id"][] =
                        static function (string $attribute, mixed $value, \Closure $fail): void {
                            $fail('Barang yang sama hanya boleh dimasukkan satu kali dalam supplier ini.');
                        };
                }

                $condition = $item['kondisi'] ?? 'Baik';
                $rawFisik = isset($item['qty_fisik']) && $item['qty_fisik'] !== '' ? (float) $item['qty_fisik'] : (float) ($item['qty_diterima'] ?? 0);
                $quantity = max(0.0, $rawFisik);

                if (in_array($condition, ['Rusak', 'Rusak dan Kurang', 'Rusak dan Lebih'], true)) {
                    $rules["source_groups.{$groupIndex}.items.{$itemIndex}.qty_rusak"] = [
                        'required',
                        'numeric',
                        'gt:0',
                        'max:'.$quantity,
                    ];
                }

                if (in_array($condition, ['Kurang', 'Rusak dan Kurang'], true)) {
                    $rules["source_groups.{$groupIndex}.items.{$itemIndex}.qty_kurang"] = [
                        'required',
                        'numeric',
                        'gt:0',
                    ];
                }

                if (in_array($condition, ['Lebih', 'Rusak dan Lebih'], true)) {
                    $rules["source_groups.{$groupIndex}.items.{$itemIndex}.qty_lebih"] = [
                        'required',
                        'numeric',
                        'gt:0',
                    ];
                }
            }
        }

        return $rules;
    }

    public function sanitizeSourceGroups(bool $tanpaSj, array $validated): array
    {
        return array_map(function (array $group) use ($tanpaSj, $validated): array {
            $itemFields = [
                'barang_id',
                'qty_sj',
                'qty_fisik',
                'qty_diterima',
                'qty_rusak',
                'qty_kurang',
                'qty_lebih',
                'satuan_id',
                'harga_satuan',
                'total_harga',
                'kondisi',
                'pemakai',
                'catatan',
            ];
            $items = array_map(
                fn (array $item): array => array_intersect_key($item, array_flip($itemFields)),
                $group['items']
            );

            return [
                'sumber_supplier' => $group['sumber_supplier'] ?? null,
                'nomor_rcv_prefix' => $group['nomor_rcv_prefix'],
                'nomor_penerimaan_preview' => $group['nomor_penerimaan_preview'],
                'pemesan' => $group['pemesan'],
                'pengambil_barang' => $group['pengambil_barang'],
                'metode_pembayaran' => $group['metode_pembayaran'],
                'catatan_rekap' => $group['catatan_rekap'] ?? null,
                'tanpa_surat_jalan' => ($group['tanpa_surat_jalan'] ?? ($tanpaSj ? 'belum_ada' : 'ada')) === 'belum_ada',
                'alasan_tanpa_sj' => $group['alasan_tanpa_sj'] ?? ($tanpaSj ? ($validated['alasan_tanpa_sj'] ?? null) : null),
                'items' => $items,
            ];
        }, $validated['source_groups']);
    }

    public function receiptNumberDatePrefix(Carbon $date): string
    {
        return 'RCV-STR-'.$date->format('dmY');
    }

    public function receiptNumberOptions(array $existingReceipts, Carbon $date): array
    {
        $datePrefix = $this->receiptNumberDatePrefix($date);
        $numberPattern = '/^'.preg_quote($datePrefix, '/').'(\d{3})-(\d{4})$/';
        $tokensBySupplier = [];
        $supplierByToken = [];
        $usedTokens = [];
        $lastSequence = 0;

        foreach ($existingReceipts as $receipt) {
            if (! preg_match($numberPattern, (string) $receipt->nomor_penerimaan, $matches)) {
                continue;
            }

            $supplier = (string) $receipt->sumber_supplier;
            $token = $matches[1];
            $usedTokens[$token] = true;
            $tokensBySupplier[$supplier][$token] = true;
            $supplierByToken[$token][$supplier] = true;
            $lastSequence = max($lastSequence, (int) $matches[2]);
        }

        $supplierPrefixes = [];
        foreach ($tokensBySupplier as $supplier => $tokens) {
            foreach (array_keys($tokens) as $existingToken) {
                if (count($supplierByToken[$existingToken]) === 1) {
                    $supplierPrefixes[$supplier] = $datePrefix.$existingToken.'-';
                    break;
                }
            }
        }

        return [
            'supplierPrefixes' => $supplierPrefixes,
            'nextSequence' => $lastSequence + 1,
            'usedTokens' => array_map('strval', array_keys($usedTokens)),
        ];
    }

    public function validateReceiptPrefixesForGroups(array $sourceGroups, array $existingReceipts, Carbon $date): array
    {
        $datePrefix = $this->receiptNumberDatePrefix($date);
        $numberPattern = '/^'.preg_quote($datePrefix, '/').'(\d{3})-(\d{4})$/';
        $supplierByToken = [];
        $usedTokens = [];

        foreach ($existingReceipts as $receipt) {
            if (preg_match($numberPattern, (string) $receipt->nomor_penerimaan, $matches)) {
                $supplierByToken[$matches[1]][(string) $receipt->sumber_supplier] = true;
                $usedTokens[$matches[1]] = true;
            }
        }

        $prefixesBySupplier = [];
        foreach ($sourceGroups as $sourceGroup) {
            $supplier = (string) $sourceGroup['sumber_supplier'];
            $prefix = (string) $sourceGroup['nomor_rcv_prefix'];
            preg_match('/(\d{3})-$/', $prefix, $matches);
            $token = $matches[1] ?? '';

            if (isset($prefixesBySupplier[$supplier]) && $prefixesBySupplier[$supplier] !== $prefix) {
                throw ValidationException::withMessages([
                    'source_groups' => 'Supplier yang sama harus menggunakan nomor penerimaan yang sama.',
                ]);
            }

            $tokenOwners = $supplierByToken[$token] ?? [];
            if ($tokenOwners !== [] && (count($tokenOwners) !== 1 || ! isset($tokenOwners[$supplier]))) {
                throw ValidationException::withMessages([
                    'source_groups' => '3 digit acak nomor penerimaan sudah digunakan supplier lain. Muat ulang halaman untuk membuat nomor baru.',
                ]);
            }

            if ($tokenOwners === [] && isset($usedTokens[$token])) {
                throw ValidationException::withMessages([
                    'source_groups' => '3 digit acak nomor penerimaan sudah digunakan. Muat ulang halaman untuk membuat nomor baru.',
                ]);
            }

            $supplierByToken[$token][$supplier] = true;
            $usedTokens[$token] = true;
            $prefixesBySupplier[$supplier] = $prefix;
        }

        return $prefixesBySupplier;
    }

    private function normalizeReceiptItems(mixed $items): array
    {
        if (! is_array($items)) {
            return [];
        }

        return array_values(array_filter($items, function ($item): bool {
            return ! is_array($item) || ! $this->isBlankReceiptItem($item);
        }));
    }

    private function normalizeSuratJalanState(mixed $value): mixed
    {
        return match (strtolower(trim((string) $value))) {
            'belum_ada', '1', 'true', 'on', 'yes' => 'belum_ada',
            'ada', '0', 'false', 'off', 'no', '' => 'ada',
            default => $value,
        };
    }

    private function isBlankReceiptItem(array $item): bool
    {
        return blank($item['barang_id'] ?? null)
            && blank($item['satuan_id'] ?? null)
            && $this->isZeroOrEmpty($item['qty_diterima'] ?? null)
            && in_array($item['kondisi'] ?? 'Baik', ['', 'Baik'], true)
            && $this->isZeroOrEmpty($item['qty_rusak'] ?? null)
            && $this->isZeroOrEmpty($item['qty_kurang'] ?? null)
            && $this->isZeroOrEmpty($item['qty_lebih'] ?? null)
            && $this->isZeroOrEmpty($item['harga_satuan'] ?? null)
            && $this->isZeroOrEmpty($item['total_harga'] ?? null)
            && blank($item['pemakai'] ?? null)
            && blank($item['catatan'] ?? null);
    }

    private function isZeroOrEmpty(mixed $value): bool
    {
        return blank($value) || (is_numeric($value) && (float) $value === 0.0);
    }

    private function findStoreUnit(?int $unitBisnisId): ?UnitBisnis
    {
        if ($unitBisnisId === null) {
            return null;
        }

        return UnitBisnis::query()
            ->whereKey($unitBisnisId)
            ->where('is_aktif', true)
            ->first();
    }
}
