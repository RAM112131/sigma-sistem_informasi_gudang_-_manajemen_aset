<?php

declare(strict_types=1);

namespace App\Services\UnitBisnis;

use App\Models\Barang;
use App\Models\DivisiPeminta;
use App\Models\PenerimaanPemindahanUnit;
use App\Models\PenerimaanUnit;
use App\Models\PengeluaranUnit;
use App\Models\PengeluaranUnitDetail;
use App\Models\PermintaanBarang;
use App\Models\TransferBarang;
use App\Models\User;
use App\Services\Inventory\GuStockPostingService;
use App\Services\MasterData\DivisiPemintaService;
use App\Services\Store\StokService;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class RecordingGudangUmumService
{
    public function __construct(
        private readonly StokService $stokService,
        private readonly DivisiPemintaService $divisiPemintaService,
        private readonly ?RecordingPengembalianService $pengembalianService = null,
        private readonly ?GuStockPostingService $stockPosting = null,
    ) {}

    /**
     * @return array{stats: array<string, int|string>}
     */
    public function getDashboardData(): array
    {
        return [
            'stats' => [
                'stok_minimum_alert' => 3,
                'penerimaan_hari_ini' => 5,
                'pengeluaran_hari_ini' => 8,
                'opname_status' => 'Pending Input Harian',
            ],
        ];
    }

    public function isAdminGudangUmum(User $user): bool
    {
        return $user->hasAnyRole(['Super Admin', 'super_admin', 'Admin Gudang Umum', 'admin_gudang_umum']);
    }

    /**
     * @return array{
     *     penerimaans: array<int, array<string, mixed>>,
     *     directItemCatalog: array<int, array<string, mixed>>,
     *     storeRequests: array<int, array<string, mixed>>,
     *     storeReceipts: array<int, array<string, mixed>>,
     *     barangs: Collection<int, Barang>,
     *     isStore: bool,
     *     nextDirectReceiptNumber: string
     * }
     */
    public function getPenerimaanPageData(): array
    {
        $dateNum = now()->format('Ymd');
        $todayCount = PenerimaanUnit::query()
            ->where('tanggal_terima', today()->toDateString())
            ->count() + 1;
        $nextDirectReceiptNumber = sprintf('RCV-UNT-%s001-%04d', $dateNum, $todayCount);

        $directCatalog = $this->barangOptionsWithStock();
        $storeRequests = $this->getStoreRequests();
        $storeReceipts = $this->getStoreReceiptsHistory();
        $directReceipts = $this->getDirectReceipts();

        return [
            'penerimaans' => $directReceipts,
            'directItemCatalog' => $directCatalog,
            'storeRequests' => $storeRequests,
            'storeReceipts' => $storeReceipts,
            'barangs' => $this->barangOptions(),
            'isStore' => false,
            'nextDirectReceiptNumber' => $nextDirectReceiptNumber,
        ];
    }

    /**
     * @param  array{
     *     nama_supplier: string,
     *     has_surat_jalan: bool|int|string,
     *     alasan_tanpa_sj?: ?string,
     *     po_referensi?: ?string,
     *     nomor_surat_jalan?: ?string,
     *     tanggal_terima?: ?string,
     *     waktu_terima?: ?string,
     *     catatan?: ?string,
     *     items: array<int, array{
     *         barang_id: int,
     *         qty_diterima: int|float|string,
     *         satuan?: ?string,
     *         kondisi: string,
     *         qty_rusak?: int|float|string|null,
     *         qty_kurang?: int|float|string|null,
     *         qty_lebih?: int|float|string|null,
     *         catatan?: ?string
     *     }>
     * }  $validated
     */
    public function saveDirectReceipt(
        User $user,
        array $validated,
    ): PenerimaanUnit {
        $barangIds = collect($validated['items'])
            ->pluck('barang_id')
            ->map(static fn (int|string $id): int => (int) $id)
            ->unique()
            ->values();

        $barangs = Barang::query()
            ->forScope('unit_bisnis')
            ->where('is_aktif', true)
            ->whereKey($barangIds)
            ->with(['kategori:id,nama', 'satuan:id,nama'])
            ->get()
            ->keyBy('id');

        if ($barangs->count() !== $barangIds->count()) {
            throw ValidationException::withMessages([
                'items' => 'Barang yang dipilih tidak tersedia di Unit Bisnis.',
            ]);
        }

        return DB::transaction(function () use ($barangs, $validated, $user): PenerimaanUnit {
            $tanggalTerima = $validated['tanggal_terima'] ?? now()->format('Y-m-d');
            if (DB::connection()->getDriverName() === 'pgsql') {
                DB::statement('SELECT pg_advisory_xact_lock(?)', [crc32('penerimaan_unit_rcv_'.$tanggalTerima)]);
            }

            $waktuTerima = $validated['waktu_terima'] ?? now()->format('H:i:s');
            if (strlen((string) $waktuTerima) === 5) {
                $waktuTerima .= ':00';
            }

            $dateNum = str_replace('-', '', (string) $tanggalTerima);
            $sequence = PenerimaanUnit::query()
                ->whereDate('tanggal_terima', $tanggalTerima)
                ->count() + 1;

            $nomorRcv = sprintf('RCV-UNT-%s001-%04d', $dateNum, $sequence);

            $penerimaan = PenerimaanUnit::create([
                'nomor_rcv' => $nomorRcv,
                'nama_supplier' => trim($validated['nama_supplier']),
                'tanggal_terima' => $tanggalTerima,
                'waktu_terima' => $waktuTerima,
                'po_referensi' => $validated['po_referensi'] ?? null,
                'nomor_surat_jalan' => $validated['nomor_surat_jalan'] ?? null,
                'has_surat_jalan' => (bool) $validated['has_surat_jalan'],
                'alasan_tanpa_sj' => ! (bool) $validated['has_surat_jalan'] ? ($validated['alasan_tanpa_sj'] ?? null) : null,
                'foto_surat_jalan_path' => null,
                'catatan' => $validated['catatan'] ?? null,
                'diterima_oleh' => $user->getKey(),
                'status_verifikasi' => 'menunggu_verifikasi',
            ]);

            foreach ($validated['items'] as $item) {
                $barang = $barangs->get((int) $item['barang_id']);
                if (! $barang instanceof Barang) {
                    continue;
                }

                $satuan = $item['satuan'] ?? $barang->satuan?->nama ?? 'unit';
                $penerimaan->details()->create([
                    'barang_id' => $barang->getKey(),
                    'kode_barang' => $barang->kode,
                    'nama_barang' => $barang->nama,
                    'kategori' => $barang->kategori?->nama,
                    'satuan' => $satuan,
                    'qty_diterima' => round((float) $item['qty_diterima'], 3),
                    'kondisi' => $item['kondisi'],
                    'qty_rusak' => round((float) ($item['qty_rusak'] ?? 0), 3),
                    'qty_kurang' => round((float) ($item['qty_kurang'] ?? 0), 3),
                    'qty_lebih' => round((float) ($item['qty_lebih'] ?? 0), 3),
                    'catatan' => $item['catatan'] ?? null,
                ]);
            }

            return $penerimaan->load(['details', 'penerima']);
        }, attempts: 3);
    }

    /**
     * Confirm receipt from Store transfers.
     *
     * @param  array{
     *     transfer_id?: ?int,
     *     request_id?: ?string,
     *     items: array<int, array{
     *         transfer_id: int,
     *         qty_diterima: int|float|string,
     *         qty_rusak?: int|float|string|null,
     *         catatan_discrepancy?: ?string
     *     }>
     * }  $validated
     * @return array{confirmed_count: int, message: string}
     */
    public function confirmStoreTransfer(
        User $user,
        array $validated,
    ): array {
        return DB::transaction(function () use ($user, $validated): array {
            $confirmedCount = 0;
            $transferIds = collect($validated['items'])
                ->pluck('transfer_id')
                ->map(static fn (mixed $id): int => (int) $id)
                ->unique()
                ->values()
                ->all();

            $transfers = TransferBarang::query()
                ->whereIn('id', $transferIds)
                ->where('status', 'dikirim')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            if ($transfers->isEmpty()) {
                return [
                    'confirmed_count' => 0,
                    'message' => 'Tidak ada kiriman berstatus dikirim yang diproses.',
                ];
            }

            $existingReceipts = PenerimaanPemindahanUnit::query()
                ->whereIn('transfer_barang_id', $transfers->keys())
                ->get()
                ->keyBy('transfer_barang_id');

            $receivedAt = now();
            $permintaanIdsToComplete = [];

            foreach ($validated['items'] as $item) {
                $transferId = (int) $item['transfer_id'];
                $transfer = $transfers->get($transferId);

                if (! $transfer instanceof TransferBarang) {
                    continue;
                }

                $qtyDiterima = (int) round((float) $item['qty_diterima']);
                $qtyRusak = (int) round((float) ($item['qty_rusak'] ?? 0));
                $catatan = trim((string) ($item['catatan_discrepancy'] ?? ''));

                if ($qtyDiterima < 0) {
                    throw ValidationException::withMessages([
                        'items' => 'Jumlah diterima tidak boleh negatif.',
                    ]);
                }

                if ($qtyRusak > $qtyDiterima) {
                    throw ValidationException::withMessages([
                        'items' => 'Jumlah rusak tidak boleh melebihi jumlah diterima.',
                    ]);
                }

                $existing = $existingReceipts->get($transfer->getKey());
                $receipt = $existing;

                if ($existing instanceof PenerimaanPemindahanUnit) {
                    $existing->update([
                        'barang_id' => $transfer->barang_id,
                        'qty_dikirim' => $transfer->qty_dikirim,
                        'qty_diterima' => $qtyDiterima,
                        'qty_rusak' => $qtyRusak,
                        'catatan_discrepancy' => $catatan !== '' ? $catatan : null,
                        'diterima_oleh' => $user->getKey(),
                        'diterima_at' => $receivedAt,
                    ]);
                } else {
                    $receipt = PenerimaanPemindahanUnit::create([
                        'transfer_barang_id' => $transfer->getKey(),
                        'barang_id' => $transfer->barang_id,
                        'qty_dikirim' => $transfer->qty_dikirim,
                        'qty_diterima' => $qtyDiterima,
                        'qty_rusak' => $qtyRusak,
                        'catatan_discrepancy' => $catatan !== '' ? $catatan : null,
                        'diterima_oleh' => $user->getKey(),
                        'diterima_at' => $receivedAt,
                    ]);
                }

                $transfer->update([
                    'status' => 'diterima',
                    'qty_diterima' => $qtyDiterima,
                    'diterima_oleh' => $user->getKey(),
                    'diterima_at' => $receivedAt,
                ]);

                if ($receipt instanceof PenerimaanPemindahanUnit) {
                    ($this->stockPosting ?? app(GuStockPostingService::class))
                        ->postTransferReceipt($receipt->fresh(['transfer']), $user);
                }

                $confirmedCount++;

                if ($transfer->permintaan_barang_id !== null) {
                    $permintaanIdsToComplete[$transfer->permintaan_barang_id] = true;
                }
            }

            foreach (array_keys($permintaanIdsToComplete) as $permintaanId) {
                $this->completeRequestWhenFulfilled((int) $permintaanId);
            }

            return [
                'confirmed_count' => $confirmedCount,
                'message' => $confirmedCount > 0
                    ? "Berhasil mencatat penerimaan {$confirmedCount} item dari Gudang Store. Stok fisik unit telah bertambah."
                    : 'Tidak ada kiriman berstatus dikirim yang diproses.',
            ];
        }, attempts: 3);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function getDirectReceipts(): array
    {
        return PenerimaanUnit::query()
            ->with(['details', 'penerima'])
            ->orderByDesc('tanggal_terima')
            ->orderByDesc('waktu_terima')
            ->orderByDesc('id')
            ->limit(50)
            ->get()
            ->map(function (PenerimaanUnit $rcv): array {
                $firstDetail = $rcv->details->first();
                $totalQty = (float) $rcv->details->sum('qty_diterima');
                $detailCount = $rcv->details->count();
                $barangLabel = $firstDetail ? $firstDetail->nama_barang : '—';
                if ($detailCount > 1) {
                    $barangLabel .= ' (+'.($detailCount - 1).' barang lainnya)';
                }

                return [
                    'id' => (string) $rcv->nomor_rcv,
                    'tanggal' => $rcv->tanggal_terima->format('d M Y').', '.substr((string) $rcv->waktu_terima, 0, 5),
                    'jenis_masuk' => 'Supplier Langsung',
                    'badge_jenis' => 'badge-neutral',
                    'po_ref' => $rcv->po_referensi ?: ($rcv->nomor_surat_jalan ? 'SJ: '.$rcv->nomor_surat_jalan : '—'),
                    'barang' => $barangLabel,
                    'qty' => $totalQty,
                    'satuan' => $firstDetail?->satuan ?? 'unit',
                    'sumber_asal' => $rcv->nama_supplier,
                    'tanpa_sj' => ! $rcv->has_surat_jalan,
                    'alasan' => $rcv->alasan_tanpa_sj,
                    'petugas' => $rcv->penerima?->name ?? 'Petugas Recording',
                    'status_verifikasi' => $rcv->status_verifikasi,
                    'items_count' => $detailCount,
                ];
            })
            ->all();
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function getStoreRequests(): array
    {
        // Hanya muat pengiriman barang yang berstatus 'dikirim' (menunggu diterima secara fisik)
        $transfers = TransferBarang::query()
            ->where('status', 'dikirim')
            ->with([
                'permintaanBarang.peminta',
                'barang.satuan',
                'penerimaanUnit',
            ])
            ->orderByDesc('dikirim_at')
            ->orderByDesc('created_at')
            ->get();

        $result = [];

        $groupedTransfers = $transfers->groupBy(static function (TransferBarang $t): string {
            if ($t->nomor_sj) {
                return (string) preg_replace('/-\d+$/', '', (string) $t->nomor_sj);
            }

            return $t->permintaan_barang_id ? 'REQ_'.$t->permintaan_barang_id : 'TRF_'.$t->id;
        });

        foreach ($groupedTransfers as $items) {
            $first = $items->first();
            if (! $first instanceof TransferBarang) {
                continue;
            }

            $permintaan = $first->permintaanBarang;
            $deliveryNote = (string) ($first->nomor_sj ? preg_replace('/-\d+$/', '', (string) $first->nomor_sj) : '—');
            $reqId = $deliveryNote !== '—' ? $deliveryNote : ($permintaan?->nomor_pr ?? 'TRF-'.$first->id);
            $vendorName = 'Gudang Store Pusat';
            $poNumber = $first->permintaanBarang?->nomor_pr ?? $deliveryNote;

            $status = 'menunggu_diterima';
            $statusLabel = 'Menunggu Diterima';

            $reqDate = ($first->dikirim_at ?? $first->created_at)?->format('d/m/Y H:i') ?? '';

            $itemRows = $items->map(static function (TransferBarang $t): array {
                $penerimaan = $t->penerimaanUnit;
                $receivedQty = (int) $t->qty_dikirim;
                $damagedQty = 0;
                $requestQty = (int) ($t->qty_diminta ?: $t->qty_dikirim);
                $diff = $receivedQty - $requestQty;
                $shortQty = max(0, -$diff);
                $moreQty = max(0, $diff);

                $condition = 'Baik';
                $matches = ($diff === 0);

                return [
                    'id' => (int) $t->id,
                    'name' => $t->barang?->nama ?? 'Item #'.$t->barang_id,
                    'sku' => $t->barang?->kode ?? 'SKU-'.$t->barang_id,
                    'unit' => $t->barang?->satuan?->nama ?? 'pcs',
                    'requestQty' => $requestQty,
                    'receivedQty' => $receivedQty,
                    'condition' => $condition,
                    'damagedQty' => $damagedQty,
                    'shortQty' => $shortQty,
                    'moreQty' => $moreQty,
                    'note' => $penerimaan?->catatan_discrepancy ?? '',
                    'matchesRequest' => $matches,
                    'initialReceivedQty' => $receivedQty,
                    'initialCondition' => $condition,
                    'initialDamagedQty' => $damagedQty,
                    'initialShortQty' => $shortQty,
                    'initialMoreQty' => $moreQty,
                    'initialNote' => $penerimaan?->catatan_discrepancy ?? '',
                    'initialMatchesRequest' => $matches,
                ];
            })->values()->all();

            $result[] = [
                'id' => $reqId,
                'poNumber' => $poNumber,
                'vendor' => $vendorName,
                'deliveryNote' => $deliveryNote,
                'status' => $status,
                'statusLabel' => $statusLabel,
                'requestDate' => $reqDate,
                'receivedAt' => null,
                'requestedBy' => $permintaan?->peminta?->name ?? 'Admin Gudang',
                'destinationUnit' => 'Unit Bisnis',
                'notes' => $permintaan?->catatan ?? ($first->supir_pengantar ? 'Supir: '.$first->supir_pengantar : 'Kiriman Store ke Unit'),
                'items' => $itemRows,
            ];
        }

        return $result;
    }

    /**
     * @return array<int, array{
     *     id: int,
     *     nomor_sj: string,
     *     nomor_pr: ?string,
     *     tanggal_terima: string,
     *     gudang_asal: string,
     *     barang: string,
     *     qty_dikirim: int,
     *     qty_diterima: int,
     *     qty_rusak: int,
     *     satuan: string,
     *     catatan: string,
     *     supir: string,
     *     penerima: string
     * }>
     */
    public function getStoreReceiptsHistory(int $limit = 50): array
    {
        return TransferBarang::query()
            ->where('status', 'diterima')
            ->with([
                'permintaanBarang:id,nomor_pr',
                'barang:id,nama,satuan_id',
                'barang.satuan:id,nama',
                'penerima:id,name',
                'penerimaanUnit',
            ])
            ->orderByDesc('diterima_at')
            ->orderByDesc('id')
            ->limit($limit)
            ->get()
            ->map(function (TransferBarang $t): array {
                $penerimaan = $t->penerimaanUnit;
                $receivedQty = (int) ($penerimaan?->qty_diterima ?? $t->qty_diterima);
                $damagedQty = (int) ($penerimaan?->qty_rusak ?? 0);
                $satuanName = $t->barang?->satuan?->nama ?? 'pcs';

                return [
                    'id' => (int) $t->id,
                    'nomor_sj' => (string) $t->nomor_sj,
                    'nomor_pr' => $t->permintaanBarang?->nomor_pr,
                    'tanggal_terima' => ($t->diterima_at ?? $t->updated_at)?->format('d M Y, H:i') ?? '—',
                    'gudang_asal' => 'Gudang Store Pusat',
                    'barang' => $t->barang?->nama ?? '—',
                    'qty_dikirim' => (int) $t->qty_dikirim,
                    'qty_diterima' => $receivedQty,
                    'qty_rusak' => $damagedQty,
                    'satuan' => $satuanName,
                    'catatan' => $penerimaan?->catatan_discrepancy ?? '',
                    'supir' => $t->supir_pengantar ?? '',
                    'penerima' => $t->penerima?->name ?? 'Petugas Gudang',
                ];
            })
            ->all();
    }

    private function completeRequestWhenFulfilled(int $requestId): void
    {
        $permintaan = PermintaanBarang::query()
            ->whereKey($requestId)
            ->lockForUpdate()
            ->first();

        if ($permintaan === null || $permintaan->status !== 'diproses') {
            return;
        }

        $hasOpenTransfer = TransferBarang::query()
            ->where('permintaan_barang_id', $requestId)
            ->whereIn('status', ['diminta', 'dikirim'])
            ->exists();

        if ($hasOpenTransfer) {
            return;
        }

        $permintaan->update(['status' => 'selesai']);
    }

    /**
     * @return array{
     *     pengeluarans: array<int, array<string, mixed>>,
     *     barangs: Collection<int, Barang>,
     *     dynamicItems: array<int, array<string, mixed>>,
     *     isStore: bool,
     *     transactions: array<int, array<string, mixed>>,
     *     knownRequesters: array<int, string>,
     *     returnDepartmentOptions: array<int, array{name: string, label: string, sortOrder: int}>,
     *     initialReturnRecords: array<int, array<string, mixed>>
     * }
     */
    public function getPengeluaranPageData(): array
    {
        $pengeluaranQuery = PengeluaranUnit::query()
            ->with(['details.barang', 'pencatat', 'verifier'])
            ->orderByDesc('tanggal')
            ->orderByDesc('waktu_keluar')
            ->orderByDesc('id')
            ->limit(100)
            ->get();

        $transactions = $pengeluaranQuery
            ->map(fn (PengeluaranUnit $transaction): array => $this->mapIssueRecord($transaction))
            ->all();

        /** @var array<int, string> $knownRequesters */
        $knownRequesters = DivisiPeminta::query()
            ->where('is_aktif', true)
            ->orderBy('nama')
            ->pluck('nama')
            ->merge(PengeluaranUnit::query()
                ->distinct()
                ->orderBy('bagian_peminta')
                ->pluck('bagian_peminta')
            )
            ->filter(static fn (string $name): bool => trim($name) !== '')
            ->unique(static fn (string $name): string => mb_strtolower(trim($name)))
            ->sort()
            ->values()
            ->all();

        return [
            'pengeluarans' => [],
            'barangs' => $this->barangOptions(),
            'dynamicItems' => $this->barangOptionsWithStock(),
            'isStore' => false,
            'transactions' => $transactions,
            'knownRequesters' => $knownRequesters,
            'returnDepartmentOptions' => $this->pengembalian()->returnDepartmentOptions(),
            'initialReturnRecords' => $this->getRecentReturns(),
        ];
    }

    public function quickAddRequester(string $name): DivisiPeminta
    {
        return DB::transaction(
            fn (): DivisiPeminta => $this->divisiPemintaService->findOrCreateForRecording($name),
            attempts: 3,
        );
    }

    /**
     * @param  array{
     *     tanggal: string,
     *     waktu_keluar: string,
     *     entry_mode: string,
     *     bagian_peminta: string,
     *     catatan?: ?string,
     *     items: array<int, array{barang_id: int, qty: int|float|string, catatan?: ?string}>
     * }  $validated
     * @return array<string, mixed>
     */
    public function storePengeluaran(
        User $user,
        array $validated,
    ): array {
        $barangIds = collect($validated['items'])
            ->pluck('barang_id')
            ->map(static fn (int|string $id): int => (int) $id)
            ->unique()
            ->values();
        $barangs = Barang::query()
            ->forScope('unit_bisnis')
            ->where('is_aktif', true)
            ->whereKey($barangIds)
            ->with(['kategori:id,nama', 'satuan:id,nama'])
            ->get()
            ->keyBy('id');

        if ($barangs->count() !== $barangIds->count()) {
            throw ValidationException::withMessages([
                'items' => 'Barang yang dipilih tidak tersedia di Unit Bisnis.',
            ]);
        }

        $transaction = DB::transaction(function () use ($barangs, $barangIds, $validated, $user): PengeluaranUnit {
            $area = $this->divisiPemintaService->findOrCreateForRecording(
                trim($validated['bagian_peminta']),
            );
            $department = $area->nama;
            $normalizedDepartment = mb_strtolower($department);

            $transaction = PengeluaranUnit::query()
                ->where('tanggal', $validated['tanggal'])
                ->whereRaw('LOWER(bagian_peminta) = ?', [$normalizedDepartment])
                ->where('status_verifikasi', 'menunggu_verifikasi')
                ->lockForUpdate()
                ->first();

            if ($transaction === null) {
                $tanggal = $validated['tanggal'];
                if (DB::connection()->getDriverName() === 'pgsql') {
                    DB::statement('SELECT pg_advisory_xact_lock(?)', [crc32('pengeluaran_unit_bpb_'.$tanggal)]);
                }

                $dateNum = str_replace('-', '', (string) $tanggal);
                $nomorPrefix = sprintf('OUT-UNT-%s001-', $dateNum);
                $sequence = PengeluaranUnit::query()
                    ->where('tanggal', $tanggal)
                    ->count() + 1;
                $usedNumbers = PengeluaranUnit::query()
                    ->where('nomor_bpb', 'like', $nomorPrefix.'%')
                    ->pluck('nomor_bpb')
                    ->flip();
                $nomorBpb = sprintf('%s%04d', $nomorPrefix, $sequence);

                while (isset($usedNumbers[$nomorBpb])) {
                    $sequence++;
                    $nomorBpb = sprintf('%s%04d', $nomorPrefix, $sequence);
                }

                $transaction = PengeluaranUnit::query()->create([
                    'nomor_bpb' => $nomorBpb,
                    'tanggal' => $tanggal,
                    'waktu_keluar' => $validated['waktu_keluar'],
                    'bagian_peminta' => $department,
                    'divisi_peminta_id' => $area->getKey(),
                    'catatan' => $validated['catatan'] ?? null,
                    'entry_mode' => $validated['entry_mode'],
                    'status_verifikasi' => 'menunggu_verifikasi',
                    'dicatat_oleh' => $user->getKey(),
                ]);
            } else {
                $transaction->update([
                    'waktu_keluar' => $validated['waktu_keluar'],
                    'bagian_peminta' => $department,
                    'divisi_peminta_id' => $area->getKey(),
                    'catatan' => $this->appendNote($transaction->catatan, $validated['catatan'] ?? null),
                ]);
            }

            $detailsByItemAndUnit = [];
            foreach ($transaction->details()
                ->whereIn('barang_id', $barangIds)
                ->orderBy('id')
                ->lockForUpdate()
                ->get() as $existingDetail) {
                $key = $existingDetail->barang_id.'|'.$existingDetail->satuan;
                $detailsByItemAndUnit[$key] ??= $existingDetail;
            }

            foreach ($validated['items'] as $item) {
                $barang = $barangs->get((int) $item['barang_id']);
                if (! $barang instanceof Barang) {
                    throw ValidationException::withMessages([
                        'items' => 'Barang yang dipilih tidak tersedia di gudang aktif.',
                    ]);
                }

                $satuan = $barang->satuan?->nama ?? 'unit';
                $detailKey = $barang->getKey().'|'.$satuan;
                $detail = $detailsByItemAndUnit[$detailKey] ?? null;
                $quantity = round((float) $item['qty'], 3);

                if ($detail instanceof PengeluaranUnitDetail) {
                    $hpp = (float) $detail->harga_hpp;
                    if ($hpp <= 0) {
                        $hpp = (float) $barang->harga_satuan;
                    }

                    $newQuantity = round((float) $detail->qty + $quantity, 3);
                    $returnedQuantity = (float) ($detail->qty_kembali ?? 0);

                    $detail->update([
                        'qty' => $newQuantity,
                        'qty_keluar_dilaporkan' => $newQuantity,
                        'qty_keluar_rekonsiliasi' => null,
                        'qty_kembali_rekonsiliasi' => null,
                        'harga_hpp' => $hpp,
                        'subtotal_nilai' => round(max(0.0, $newQuantity - $returnedQuantity) * $hpp, 2),
                        'catatan' => $this->appendNote($detail->catatan, $item['catatan'] ?? null),
                    ]);

                    continue;
                }

                $hpp = (float) $barang->harga_satuan;

                $detail = $transaction->details()->create([
                    'barang_id' => $barang->getKey(),
                    'kode_barang' => $barang->kode,
                    'nama_barang' => $barang->nama,
                    'kategori' => $barang->kategori?->nama,
                    'satuan' => $satuan,
                    'qty' => $quantity,
                    'qty_keluar_dilaporkan' => $quantity,
                    'qty_keluar_rekonsiliasi' => null,
                    'qty_kembali_rekonsiliasi' => null,
                    'harga_hpp' => $hpp,
                    'subtotal_nilai' => round($quantity * $hpp, 2),
                    'catatan' => $item['catatan'] ?? null,
                ]);
                $detailsByItemAndUnit[$detailKey] = $detail;
            }

            $transaction->load(['details', 'pencatat']);

            ($this->stockPosting ?? app(GuStockPostingService::class))
                ->postIssue($transaction->fresh(['details']), $user);

            return $transaction;
        }, attempts: 3);

        return $this->mapIssueRecord($transaction);
    }

    /**
     * @return array{opnames: array<int, array<string, mixed>>}
     */
    public function getOpnamePageData(): array
    {
        return [
            'opnames' => [
                [
                    'id' => 'opn-01',
                    'periode' => '2026-09-16',
                    'jenis' => 'harian',
                    'recording' => 'Budi Santoso',
                    'items_count' => 24,
                    'status' => 'submitted',
                    'status_badge' => 'badge-warning',
                    'status_label' => 'Menunggu Verifikasi Admin GU',
                ],
                [
                    'id' => 'opn-02',
                    'periode' => '2026-09-15',
                    'jenis' => 'harian',
                    'recording' => 'Siti Nurhaliza',
                    'items_count' => 24,
                    'status' => 'finalized',
                    'status_badge' => 'badge-success',
                    'status_label' => 'Terverifikasi & Dikunci',
                ],
            ],
        ];
    }

    /**
     * @return array{returs: array<int, array<string, mixed>>}
     */
    public function getReturPageData(): array
    {
        return [
            'returs' => [
                [
                    'id' => 'rtr-001',
                    'tanggal' => '2026-09-16 15:30',
                    'barang' => 'Bumbu Marinasi Ayam Sisa Produksi',
                    'qty' => 5,
                    'satuan' => 'kg',
                    'kondisi' => 'baik',
                    'kondisi_label' => 'Baik (Stok Kembali Masuk)',
                    'petugas' => 'Budi Santoso',
                ],
                [
                    'id' => 'rtr-002',
                    'tanggal' => '2026-09-15 16:00',
                    'barang' => 'Plastik Vacuum Cacat Cetak',
                    'qty' => 30,
                    'satuan' => 'pcs',
                    'kondisi' => 'rusak',
                    'kondisi_label' => 'Rusak (Afval Produksi)',
                    'petugas' => 'Siti Nurhaliza',
                ],
            ],
        ];
    }

    /**
     * @return array{labels: array<int, array<string, string>>}
     */
    public function getLabelPageData(): array
    {
        return [
            'labels' => [
                [
                    'id' => 'lbl-001',
                    'nomor_seri' => 'LBL-20260916-001',
                    'pelanggan' => 'PT Resto Kuliner Sejahtera',
                    'produk' => 'Daging Ayam Parting Frozen 10 Cut',
                    'tgl_produksi' => '2026-09-16',
                    'tgl_expired' => '2026-12-16',
                    'kode_area' => 'AREA-A1 (Frozen Vault)',
                    'petugas' => 'Budi Santoso',
                ],
                [
                    'id' => 'lbl-002',
                    'nomor_seri' => 'LBL-20260916-002',
                    'pelanggan' => 'CV Supermarket Fresh',
                    'produk' => 'Ayam Karkas Segar 1.0 - 1.2 kg',
                    'tgl_produksi' => '2026-09-16',
                    'tgl_expired' => '2026-09-18',
                    'kode_area' => 'AREA-B2 (Fresh Chiller)',
                    'petugas' => 'Budi Santoso',
                ],
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $validated
     */
    public function receiptPreviewMessage(array $validated): string
    {
        return 'Simulasi penerimaan barang masuk ('.$validated['jenis_masuk'].') selesai. Data belum disimpan ke database.';
    }

    public function opnamePreviewMessage(): string
    {
        return 'Simulasi input stok opname selesai. Data belum disimpan ke database.';
    }

    public function returPreviewMessage(): string
    {
        return 'Pencatatan pengembalian barang berhasil dicatat. Stok fisik gudang telah bertambah.';
    }

    /** @return array<int, array{id: int, code: string, name: string, category: string, unit: string, stock: int}> */
    public function barangOptionsWithStock(): array
    {
        $barangs = Barang::query()
            ->select(['id', 'master_barang_id', 'kategori_id', 'satuan_id', 'kode', 'nama', 'minimum_stok'])
            ->with(['kategori:id,nama', 'satuan:id,nama'])
            ->forScope('unit_bisnis')
            ->where('is_aktif', true)
            ->orderBy('nama')
            ->get();

        if ($barangs->isEmpty()) {
            return [];
        }

        $totals = $this->stokService->totals($barangs->pluck('id'), 'unit_bisnis');

        return $barangs->map(function (Barang $b) use ($totals) {
            $awal = (int) ($totals['awal'][$b->id] ?? 0);
            $masuk = $awal + (int) ($totals['masuk'][$b->id] ?? 0);
            $keluar = (int) ($totals['keluar'][$b->id] ?? 0);
            $stock = max(0, $masuk - $keluar);

            return [
                'id' => (int) $b->id,
                'code' => $b->kode,
                'name' => $b->nama,
                'category' => $b->kategori?->nama ?? 'Umum',
                'unit' => $b->satuan?->nama ?? 'pcs',
                'stock' => $stock,
            ];
        })->values()->all();
    }

    /** @return Collection<int, Barang> */
    private function barangOptions(): Collection
    {
        return Barang::query()
            ->select(['id', 'kategori_id', 'satuan_id', 'kode', 'nama'])
            ->with(['kategori:id,nama', 'satuan:id,nama'])
            ->forScope('unit_bisnis')
            ->where('is_aktif', true)
            ->orderBy('nama')
            ->get();
    }

    /**
     * @return array<int, array{name: string, label: string, sortOrder: int}>
     */
    public function getReturnDepartmentOptions(): array
    {
        return $this->pengembalian()->returnDepartmentOptions();
    }

    /**
     * @return array<int, array{
     *     name: string,
     *     category: string,
     *     unit: string,
     *     totalTaken: float,
     *     totalReturned: float,
     *     availableToReturn: float,
     *     finalUsage: float,
     *     hpp: float
     * }>
     */
    public function getBorrowedItemsForDepartment(string $department): array
    {
        return $this->pengembalian()->borrowedItems($department);
    }

    /**
     * @param array{
     *     bagian_peminta: string,
     *     tanggal_kembali: string,
     *     items: array<int, array{name: string, qty_kembali: float|int|string, catatan?: ?string}>
     * } $validated
     * @return array<string, mixed>
     */
    public function storePengembalian(
        User $user,
        array $validated,
    ): array {
        return $this->pengembalian()->store(
            $user,
            $validated,
            fn (PengeluaranUnit $tx): array => $this->mapIssueRecord($tx),
        );
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function getRecentReturns(): array
    {
        return $this->pengembalian()->getRecentReturns();
    }

    private function pengembalian(): RecordingPengembalianService
    {
        return $this->pengembalianService ?? new RecordingPengembalianService;
    }

    /**
     * @return array<string, mixed>
     */
    private function mapIssueRecord(PengeluaranUnit $transaction): array
    {
        return [
            'id' => (int) $transaction->getKey(),
            'bpb' => $transaction->nomor_bpb,
            'date' => $transaction->tanggal->format('Y-m-d'),
            'occurredTime' => substr($transaction->waktu_keluar, 0, 5),
            'enteredAt' => $transaction->created_at?->toIso8601String(),
            'requester' => $transaction->bagian_peminta,
            'department' => $transaction->bagian_peminta,
            'enteredBy' => $transaction->pencatat?->name ?? 'Petugas Recording',
            'entrySource' => $transaction->entry_mode,
            'status' => match ($transaction->status_verifikasi) {
                'terverifikasi', 'sesuai' => 'Final',
                'ditolak' => 'Ditolak',
                'ada_selisih', 'perlu_revisi' => 'Ada Selisih',
                default => 'Menunggu Rekonsiliasi',
            },
            'verificationStatus' => $transaction->status_verifikasi,
            'verifiedAt' => $transaction->diverifikasi_at?->toIso8601String(),
            'note' => $transaction->catatan,
            'exceptions' => [],
            'items' => $transaction->details
                ->map(static function (PengeluaranUnitDetail $detail): array {
                    $qtyKeluar = (float) $detail->qty;
                    $qtyKembali = (float) ($detail->qty_kembali ?? 0);
                    $pemakaianRiil = max(0.0, round($qtyKeluar - $qtyKembali, 3));
                    $hpp = (float) ($detail->harga_hpp > 0 ? $detail->harga_hpp : ($detail->barang?->harga_satuan ?? 0));
                    $subtotal = round($pemakaianRiil * $hpp, 2);

                    return [
                        'id' => (int) $detail->id,
                        'name' => $detail->nama_barang,
                        'code' => $detail->kode_barang,
                        'category' => $detail->kategori,
                        'qty' => $qtyKeluar,
                        'qty_kembali' => $qtyKembali,
                        'pemakaian_riil' => $pemakaianRiil,
                        'unit' => $detail->satuan,
                        'stock' => 0,
                        'hpp' => $hpp,
                        'subtotal' => $subtotal,
                        'exception' => '',
                        'note' => $detail->catatan,
                        'logs' => [],
                    ];
                })
                ->values()
                ->all(),
        ];
    }

    private function appendNote(?string $currentNote, ?string $newNote): ?string
    {
        $newNote = trim((string) $newNote);
        if ($newNote === '') {
            return $currentNote;
        }

        $currentNote = trim((string) $currentNote);

        return $currentNote === '' ? $newNote : $currentNote.'; '.$newNote;
    }
}
