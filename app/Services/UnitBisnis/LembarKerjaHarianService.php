<?php

declare(strict_types=1);

namespace App\Services\UnitBisnis;

use App\Models\Barang;
use App\Models\DetailPembelian;
use App\Models\DetailPenerimaan;
use App\Models\DetailPengeluaran;
use App\Models\DivisiPeminta;
use App\Models\HppHistory;
use App\Models\KwhRecord;
use App\Models\MutasiStok;
use App\Models\Pembelian;
use App\Models\Penerimaan;
use App\Models\Pengeluaran;
use App\Models\Supplier;
use App\Models\TransferStok;
use App\Models\UnitBisnis;
use App\Models\User;
use App\Services\Inventory\StockLedgerService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

final class LembarKerjaHarianService
{
    public function __construct(
        private readonly StockLedgerService $stockLedgerService,
        private readonly DailyHppCalculationService $dailyHppService,
    ) {}

    public function getWorkspaceData(UnitBisnis $unit, string $tanggal): array
    {
        $hppHistories = HppHistory::query()
            ->with(['barang:id,kode,nama,satuan_id', 'barang.satuan:id_satuan,nama'])
            ->where('unit_bisnis_id', $unit->id)
            ->whereDate('tanggal_efektif', $tanggal)
            ->orderBy('barang_id')
            ->get();

        $pelaksanaIds = DB::table('model_has_roles')
            ->join('roles', 'roles.id', '=', 'model_has_roles.role_id')
            ->whereIn('roles.name', ['Recording Gudang Umum', 'Admin Gudang Umum'])
            ->where('model_has_roles.unit_bisnis_id', $unit->id)
            ->where('model_has_roles.model_type', (new User)->getMorphClass())
            ->pluck('model_has_roles.model_id');

        $pelaksanaFisiks = User::query()
            ->where('is_aktif', true)
            ->whereIn('id', $pelaksanaIds)
            ->orderBy('name')
            ->get(['id', 'name', 'username']);

        $suppliers = Supplier::query()->where('is_aktif', true)->orderBy('nama')->get(['id_supplier', 'nama']);
        $barangs = Barang::query()
            ->with('satuan:id_satuan,nama')
            ->where('is_aktif', true)
            ->orderBy('nama')
            ->get(['id', 'kode', 'nama', 'satuan_id', 'harga_satuan']);
        $divisis = DivisiPeminta::query()
            ->where('unit_bisnis_id', $unit->id)
            ->where('is_aktif', true)
            ->orderBy('nama')
            ->get(['id_divisi_peminta', 'nama']);
        $kwhList = KwhRecord::query()
            ->where('unit_bisnis_id', $unit->id)
            ->latest('tanggal_catat')
            ->limit(10)
            ->get();

        $openPos = Pembelian::query()
            ->with(['supplier:id_supplier,nama', 'details.barang:id,kode,nama,satuan_id'])
            ->where('unit_bisnis_id', $unit->id)
            ->where('tujuan_type', 'external_supplier')
            ->whereIn('status', ['DISETUJUI', 'DIPESAN', 'SEBAGIAN_DITERIMA'])
            ->latest('tanggal')
            ->get();

        $draftPenerimaans = Penerimaan::query()
            ->with(['supplier:id_supplier,nama', 'pembelian:id,nomor_po', 'pencatat:id,name', 'pelaksanaFisik:id,name', 'details.barang:id,kode,nama,satuan_id', 'details.barang.satuan:id_satuan,nama'])
            ->where('unit_bisnis_id', $unit->id)
            ->where('status', 'draft')
            ->latest('tanggal_penerimaan')
            ->latest('id')
            ->get();

        $pendingPengeluarans = Pengeluaran::query()
            ->with(['pencatat:id,name', 'pelaksanaFisik:id,name', 'details.barang:id,kode,nama,satuan_id', 'details.barang.satuan:id_satuan,nama', 'details.divisiPeminta:id_divisi_peminta,nama'])
            ->where('unit_bisnis_id', $unit->id)
            ->whereIn('status', ['menunggu_rekonsiliasi', 'draft'])
            ->latest('tanggal_pengeluaran')
            ->latest('id')
            ->get();

        $pendingStorePengeluarans = $this->getPendingStorePengeluarans($unit);

        return compact(
            'unit',
            'tanggal',
            'hppHistories',
            'pendingStorePengeluarans',
            'pelaksanaFisiks',
            'suppliers',
            'barangs',
            'divisis',
            'kwhList',
            'openPos',
            'draftPenerimaans',
            'pendingPengeluarans',
        );
    }

    public function getPendingStorePengeluarans(UnitBisnis $unit): Collection
    {
        $pengeluarans = Pengeluaran::query()
            ->with([
                'unitBisnis:id,nama',
                'pencatat:id,name',
                'pelaksanaFisik:id,name',
                'details.barang:id,kode,nama,satuan_id',
                'details.barang.satuan:id_satuan,nama',
                'details.divisiPeminta:id_divisi_peminta,nama',
            ])
            ->where('unit_tujuan_id', $unit->id)
            ->where('jenis_penerima', 'unit_bisnis')
            ->where('status', 'posted')
            ->whereHas('details')
            ->latest('tanggal_pengeluaran')
            ->latest('id')
            ->get();

        if ($pengeluarans->isEmpty()) {
            return collect();
        }

        $receivedByDetail = DetailPenerimaan::query()
            ->join('penerimaans as p', 'p.id', '=', 'detail_penerimaans.penerimaan_id')
            ->whereIn('p.pengeluaran_store_id', $pengeluarans->modelKeys())
            ->whereIn('p.status', ['draft', 'posted'])
            ->whereNotNull('detail_penerimaans.detail_pengeluaran_id')
            ->selectRaw('detail_penerimaans.detail_pengeluaran_id, SUM(detail_penerimaans.qty_real) AS total')
            ->groupBy('detail_penerimaans.detail_pengeluaran_id')
            ->pluck('total', 'detail_pengeluaran_id');

        return $pengeluarans
            ->each(static function (Pengeluaran $pengeluaran) use ($receivedByDetail): void {
                $hasRemaining = false;
                foreach ($pengeluaran->details as $detail) {
                    $received = (float) ($receivedByDetail[$detail->id] ?? 0);
                    $remaining = max(0.0, round((float) $detail->qty - $received, 4));
                    $detail->setAttribute('qty_diterima', $received);
                    $detail->setAttribute('qty_sisa', $remaining);
                    if ($remaining > 0) {
                        $hasRemaining = true;
                    }
                }
                $pengeluaran->setAttribute('has_remaining', $hasRemaining);
            })
            ->filter(static fn (Pengeluaran $pengeluaran): bool => (bool) $pengeluaran->getAttribute('has_remaining'))
            ->values();
    }

    public function recordPenerimaanHarian(UnitBisnis $unit, User $adminGu, array $validated): Penerimaan
    {
        $tanggal = Carbon::parse((string) $validated['tanggal_penerimaan'])->toDateString();

        if (($validated['sumber_penerimaan'] ?? null) === 'store') {
            $pengeluaran = Pengeluaran::query()->find($validated['pengeluaran_store_id'] ?? 0);
            if (! $pengeluaran instanceof Pengeluaran) {
                throw new InvalidArgumentException('Dokumen pengeluaran Store tidak ditemukan.');
            }

            return $this->receiveStorePengeluaranFromStore(
                $unit,
                $adminGu,
                $pengeluaran,
                isset($validated['pelaksana_fisik_id']) ? (int) $validated['pelaksana_fisik_id'] : null,
                $tanggal,
                [],
                $validated['catatan'] ?? null,
            );
        }

        $status = (string) ($validated['status'] ?? 'posted');
        $shouldPost = $status === 'posted';

        if ($shouldPost) {
            $this->dailyHppService->assertPeriodOpen($unit->id, $tanggal);
        }

        return DB::transaction(function () use ($unit, $adminGu, $validated, $tanggal, $status, $shouldPost): Penerimaan {
            $this->assertValidPelaksana($unit, $validated['pelaksana_fisik_id'] ?? null);

            $nomor = ! empty($validated['nomor_penerimaan'])
                ? (string) $validated['nomor_penerimaan']
                : sprintf('RCV-GU-%s-%s', now()->format('Ymd'), strtoupper(substr(bin2hex(random_bytes(3)), 0, 5)));

            $header = Penerimaan::query()->create([
                'nomor_penerimaan' => $nomor,
                'unit_bisnis_id' => $unit->id,
                'pembelian_id' => $validated['pembelian_id'] ?? null,
                'transfer_id' => $validated['transfer_id'] ?? null,
                'pengeluaran_store_id' => $validated['pengeluaran_store_id'] ?? null,
                'nomor_pr_eksternal' => $validated['nomor_pr_eksternal'] ?? null,
                'nomor_po_eksternal' => $validated['nomor_po_eksternal'] ?? null,
                'sumber_penerimaan' => $validated['sumber_penerimaan'] ?? 'supplier',
                'supplier_id' => $validated['supplier_id'] ?? null,
                'tanggal_penerimaan' => $tanggal,
                'status' => $status,
                'catatan' => $validated['catatan'] ?? null,
                'pelaksana_fisik_id' => $validated['pelaksana_fisik_id'] ?? null,
                'dicatat_oleh' => $adminGu->id,
                'posted_by' => $shouldPost ? $adminGu->id : null,
                'posted_at' => $shouldPost ? now() : null,
            ]);

            $affectedBarangIds = [];

            foreach ($validated['items'] as $index => $item) {
                $barang = Barang::query()->whereKey((int) $item['barang_id'])->where('is_aktif', true)->firstOrFail();
                $qtyReal = (float) $item['qty_real'];
                $qtyReceipt = isset($item['qty_receipt']) ? (float) $item['qty_receipt'] : $qtyReal;
                $qtyReturn = (float) ($item['qty_return'] ?? 0);
                $cost = (float) $item['cost'];
                $totalNetto = isset($item['total_netto']) ? (float) $item['total_netto'] : round($qtyReal * $cost, 4);

                $detail = DetailPenerimaan::query()->create([
                    'penerimaan_id' => $header->id,
                    'barang_id' => $barang->id,
                    'deskripsi_barang' => $item['deskripsi_barang'] ?? $barang->nama,
                    'qty_receipt' => $qtyReceipt,
                    'qty_real' => $qtyReal,
                    'qty_return' => $qtyReturn,
                    'satuan_id' => $item['satuan_id'] ?? $barang->satuan_id,
                    'cost' => $cost,
                    'total_netto' => $totalNetto,
                    'user_create_text' => $item['user_create_text'] ?? $adminGu->name,
                    'date_create_source' => $item['date_create_source'] ?? now(),
                    'catatan' => $item['catatan'] ?? null,
                    'urutan_sumber' => $index + 1,
                ]);

                if ($shouldPost) {
                    $this->stockLedgerService->recordIncomingReceipt(
                        unit: $unit,
                        barang: $barang,
                        qty: $qtyReal,
                        hargaSatuan: $cost,
                        tanggal: $tanggal,
                        referensiType: Penerimaan::class,
                        referensiId: $header->id,
                        catatan: "Penerimaan GU ({$header->nomor_penerimaan})",
                        userId: $adminGu->id,
                        referensiDetailId: $detail->id,
                    );
                    $affectedBarangIds[] = $barang->id;
                }
            }

            if ($shouldPost && $header->pembelian_id !== null) {
                $this->syncPembelianFulfillment((int) $header->pembelian_id, $header->details()->get());
            }

            foreach (array_unique($affectedBarangIds) as $barangId) {
                $this->dailyHppService->recalculateDailyBucket($unit, (int) $barangId, $tanggal, $adminGu->id);
            }

            return $header->fresh(['details.barang']);
        });
    }

    public function receiveStorePengeluaranFromStore(
        UnitBisnis $unit,
        User $adminGu,
        Pengeluaran $pengeluaran,
        ?int $pelaksanaFisikId = null,
        ?string $tanggalPenerimaan = null,
        array $receivedByDetailId = [],
        ?string $catatan = null,
    ): Penerimaan {
        $tanggal = Carbon::parse($tanggalPenerimaan ?? now()->toDateString())->toDateString();
        $this->dailyHppService->assertPeriodOpen($unit->id, $tanggal);

        return DB::transaction(function () use (
            $unit,
            $adminGu,
            $pengeluaran,
            $pelaksanaFisikId,
            $tanggal,
            $receivedByDetailId,
            $catatan,
        ): Penerimaan {
            $locked = Pengeluaran::query()
                ->with(['details.barang', 'details.satuan'])
                ->whereKey($pengeluaran->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ((int) $locked->unit_tujuan_id !== (int) $unit->id
                || $locked->jenis_penerima !== 'unit_bisnis'
                || $locked->status !== 'posted') {
                throw new InvalidArgumentException('Pengeluaran Store tidak valid untuk diterima oleh unit ini.');
            }

            $this->assertValidPelaksana($unit, $pelaksanaFisikId);

            $detailIds = $locked->details->modelKeys();
            foreach (array_keys($receivedByDetailId) as $requestedDetailId) {
                if (! in_array((int) $requestedDetailId, array_map('intval', $detailIds), true)) {
                    throw new InvalidArgumentException('Detail pengeluaran Store yang akan diterima tidak ditemukan.');
                }
            }

            $receivedByDetail = DetailPenerimaan::query()
                ->join('penerimaans as p', 'p.id', '=', 'detail_penerimaans.penerimaan_id')
                ->where('p.pengeluaran_store_id', $locked->id)
                ->whereIn('p.status', ['draft', 'posted'])
                ->whereNotNull('detail_penerimaans.detail_pengeluaran_id')
                ->selectRaw('detail_penerimaans.detail_pengeluaran_id, SUM(detail_penerimaans.qty_real) AS total')
                ->groupBy('detail_penerimaans.detail_pengeluaran_id')
                ->pluck('total', 'detail_pengeluaran_id');

            $prepared = [];
            foreach ($locked->details as $index => $detail) {
                $alreadyReceived = (float) ($receivedByDetail[$detail->id] ?? 0);
                $remaining = max(0.0, round((float) $detail->qty - $alreadyReceived, 4));
                if ($remaining <= 0) {
                    continue;
                }

                $qtyToReceive = array_key_exists($detail->id, $receivedByDetailId)
                    ? max(0.0, (float) $receivedByDetailId[$detail->id])
                    : $remaining;

                if ($qtyToReceive > $remaining + 0.0001) {
                    throw new InvalidArgumentException(
                        "Qty diterima untuk {$detail->barang?->nama} melebihi sisa pengeluaran Store ({$remaining})."
                    );
                }

                $qtyToReceive = min($remaining, round($qtyToReceive, 4));

                if ($qtyToReceive <= 0) {
                    continue;
                }

                $prepared[] = [
                    'detail' => $detail,
                    'qty' => $qtyToReceive,
                    'index' => $index,
                ];
            }

            if ($prepared === []) {
                throw new InvalidArgumentException('Tidak ada item tersisa untuk diterima pada pengeluaran Store ini.');
            }

            $nomor = sprintf('RCV-STORE-%s-%s', now()->format('Ymd'), strtoupper(substr(bin2hex(random_bytes(3)), 0, 5)));

            $header = Penerimaan::query()->create([
                'nomor_penerimaan' => $nomor,
                'unit_bisnis_id' => $unit->id,
                'pengeluaran_store_id' => $locked->id,
                'sumber_penerimaan' => 'store',
                'tanggal_penerimaan' => $tanggal,
                'status' => 'posted',
                'catatan' => trim((string) $catatan) !== ''
                    ? trim((string) $catatan)
                    : "Penerimaan dari Pengeluaran Store ({$locked->nomor_pengeluaran})",
                'pelaksana_fisik_id' => $pelaksanaFisikId,
                'dicatat_oleh' => $adminGu->id,
                'posted_by' => $adminGu->id,
                'posted_at' => now(),
            ]);

            $affectedBarangIds = [];

            foreach ($prepared as $row) {
                /** @var DetailPengeluaran $detail */
                $detail = $row['detail'];
                $barang = $detail->barang;
                if (! $barang instanceof Barang) {
                    continue;
                }

                $qtyToReceive = (float) $row['qty'];
                $cost = (float) ($detail->hpp_unit_snapshot ?? $detail->hpp_unit_saat_transaksi ?? 0);

                $detailPenerimaan = DetailPenerimaan::query()->create([
                    'penerimaan_id' => $header->id,
                    'detail_pengeluaran_id' => $detail->id,
                    'barang_id' => $barang->id,
                    'deskripsi_barang' => $barang->nama,
                    'qty_receipt' => $qtyToReceive,
                    'qty_real' => $qtyToReceive,
                    'qty_return' => 0,
                    'satuan_id' => $detail->satuan_id ?? $barang->satuan_id,
                    'cost' => $cost,
                    'total_netto' => round($qtyToReceive * $cost, 4),
                    'user_create_text' => $adminGu->name,
                    'date_create_source' => now(),
                    'catatan' => $detail->keterangan_detail,
                    'urutan_sumber' => ((int) $row['index']) + 1,
                ]);

                $this->stockLedgerService->recordIncomingReceipt(
                    unit: $unit,
                    barang: $barang,
                    qty: $qtyToReceive,
                    hargaSatuan: $cost,
                    tanggal: $tanggal,
                    referensiType: Penerimaan::class,
                    referensiId: $header->id,
                    catatan: "Penerimaan Store ({$locked->nomor_pengeluaran})",
                    userId: $adminGu->id,
                    referensiDetailId: $detailPenerimaan->id,
                    jenisMutasi: MutasiStok::JENIS_MASUK,
                );
                $affectedBarangIds[] = $barang->id;
            }

            if ($affectedBarangIds === []) {
                throw new InvalidArgumentException('Tidak ada item tersedia untuk diterima pada pengeluaran Store ini.');
            }

            foreach (array_unique($affectedBarangIds) as $barangId) {
                $this->dailyHppService->recalculateDailyBucket($unit, (int) $barangId, $tanggal, $adminGu->id);
            }

            return $header->fresh(['details.barang']);
        });
    }

    public function receiveTransferFromStore(
        UnitBisnis $unit,
        User $adminGu,
        TransferStok $transfer,
        ?int $pelaksanaFisikId = null,
        ?string $tanggalPenerimaan = null,
        array $receivedByDetailId = [],
    ): Penerimaan {
        $tanggal = Carbon::parse($tanggalPenerimaan ?? now()->toDateString())->toDateString();
        $this->dailyHppService->assertPeriodOpen($unit->id, $tanggal);

        return DB::transaction(function () use (
            $unit,
            $adminGu,
            $transfer,
            $pelaksanaFisikId,
            $tanggal,
            $receivedByDetailId,
        ): Penerimaan {
            $lockedTransfer = TransferStok::query()
                ->with(['details.barang'])
                ->whereKey($transfer->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ((int) $lockedTransfer->unit_tujuan_id !== (int) $unit->id
                || ! in_array(strtoupper((string) $lockedTransfer->status), ['DIKIRIM', 'DITERIMA_SEBAGIAN'], true)) {
                throw new InvalidArgumentException('Transfer tidak valid untuk diterima oleh unit ini.');
            }

            $this->assertValidPelaksana($unit, $pelaksanaFisikId);

            $nomor = sprintf('RCV-TRF-%s-%s', now()->format('Ymd'), strtoupper(substr(bin2hex(random_bytes(3)), 0, 5)));

            $header = Penerimaan::query()->create([
                'nomor_penerimaan' => $nomor,
                'unit_bisnis_id' => $unit->id,
                'pembelian_id' => $lockedTransfer->pembelian_id,
                'transfer_id' => $lockedTransfer->id,
                'sumber_penerimaan' => 'transfer_store',
                'tanggal_penerimaan' => $tanggal,
                'status' => 'posted',
                'catatan' => "Penerimaan Transfer Store ({$lockedTransfer->nomor_sj})",
                'pelaksana_fisik_id' => $pelaksanaFisikId,
                'dicatat_oleh' => $adminGu->id,
                'posted_by' => $adminGu->id,
                'posted_at' => now(),
            ]);

            $affectedBarangIds = [];
            $hasPendingRemaining = false;

            foreach ($lockedTransfer->details as $index => $detail) {
                $remaining = max(0.0, round((float) $detail->qty_dikirim - (float) $detail->qty_diterima, 4));

                if ($remaining <= 0) {
                    continue;
                }

                $qtyToReceive = isset($receivedByDetailId[$detail->id])
                    ? min($remaining, max(0.0, (float) $receivedByDetailId[$detail->id]))
                    : $remaining;

                $newReceived = round((float) $detail->qty_diterima + $qtyToReceive, 4);
                if ($newReceived + 0.0001 < (float) $detail->qty_dikirim) {
                    $hasPendingRemaining = true;
                }

                if ($qtyToReceive <= 0) {
                    continue;
                }

                $cost = (float) $detail->hpp_asal_snapshot;
                $detail->update(['qty_diterima' => $newReceived]);

                $detailPenerimaan = DetailPenerimaan::query()->create([
                    'penerimaan_id' => $header->id,
                    'barang_id' => $detail->barang_id,
                    'deskripsi_barang' => $detail->barang?->nama,
                    'qty_receipt' => $qtyToReceive,
                    'qty_real' => $qtyToReceive,
                    'qty_return' => 0,
                    'satuan_id' => $detail->satuan_id ?? $detail->barang?->satuan_id,
                    'cost' => $cost,
                    'total_netto' => round($qtyToReceive * $cost, 4),
                    'user_create_text' => $adminGu->name,
                    'date_create_source' => now(),
                    'urutan_sumber' => $index + 1,
                ]);

                if ($detail->barang instanceof Barang) {
                    $this->stockLedgerService->recordIncomingReceipt(
                        unit: $unit,
                        barang: $detail->barang,
                        qty: $qtyToReceive,
                        hargaSatuan: $cost,
                        tanggal: $tanggal,
                        referensiType: Penerimaan::class,
                        referensiId: $header->id,
                        catatan: "Penerimaan Transfer ({$lockedTransfer->nomor_sj})",
                        userId: $adminGu->id,
                        referensiDetailId: $detailPenerimaan->id,
                        jenisMutasi: MutasiStok::JENIS_TRANSFER_MASUK,
                    );
                    $affectedBarangIds[] = $detail->barang->id;
                }
            }

            if ($affectedBarangIds === []) {
                throw new InvalidArgumentException('Tidak ada item tersisa untuk diterima pada transfer ini.');
            }

            $lockedTransfer->update([
                'status' => $hasPendingRemaining ? 'DITERIMA_SEBAGIAN' : 'DITERIMA',
                'diterima_oleh' => $adminGu->id,
                'diterima_at' => now(),
            ]);

            if ($lockedTransfer->pembelian_id !== null) {
                $this->syncPembelianFulfillment((int) $lockedTransfer->pembelian_id, $header->details()->get());
            }

            foreach (array_unique($affectedBarangIds) as $barangId) {
                $this->dailyHppService->recalculateDailyBucket($unit, (int) $barangId, $tanggal, $adminGu->id);
            }

            return $header->fresh(['details.barang']);
        });
    }

    public function recordPengeluaranHarian(UnitBisnis $unit, User $adminGu, array $validated): Pengeluaran
    {
        $tanggal = Carbon::parse((string) $validated['tanggal_pengeluaran'])->toDateString();
        $status = (string) ($validated['status'] ?? 'posted');
        $shouldPost = $status === 'posted';

        if ($shouldPost) {
            $this->dailyHppService->assertPeriodOpen($unit->id, $tanggal);
        }

        return DB::transaction(function () use ($unit, $adminGu, $validated, $tanggal, $status, $shouldPost): Pengeluaran {
            $this->assertValidPelaksana($unit, $validated['pelaksana_fisik_id'] ?? null);

            $nomor = sprintf('ISS-GU-%s-%s', now()->format('Ymd'), strtoupper(substr(bin2hex(random_bytes(3)), 0, 5)));

            $header = Pengeluaran::query()->create([
                'nomor_pengeluaran' => $nomor,
                'unit_bisnis_id' => $unit->id,
                'tanggal_pengeluaran' => $tanggal,
                'sumber_pencatatan' => $validated['sumber_pencatatan'] ?? 'dokumen_internal',
                'nomor_bukti_asal' => $validated['nomor_bukti_asal'] ?? null,
                'tanggal_bukti_asal' => $validated['tanggal_bukti_asal'] ?? null,
                'pelaksana_fisik_id' => $validated['pelaksana_fisik_id'] ?? null,
                'catatan' => $validated['catatan'] ?? null,
                'status' => $status,
                'dicatat_oleh' => $adminGu->id,
                'posted_by' => $shouldPost ? $adminGu->id : null,
                'posted_at' => $shouldPost ? now() : null,
            ]);

            $affectedBarangIds = [];

            foreach ($validated['items'] as $item) {
                $barang = Barang::query()->whereKey((int) $item['barang_id'])->where('is_aktif', true)->firstOrFail();
                $qty = (float) $item['qty'];

                $detail = DetailPengeluaran::query()->create([
                    'pengeluaran_id' => $header->id,
                    'barang_id' => $barang->id,
                    'qty' => $qty,
                    'satuan_id' => $item['satuan_id'] ?? $barang->satuan_id,
                    'divisi_peminta_id' => $item['divisi_peminta_id'] ?? null,
                    'keterangan_detail' => $item['catatan'] ?? null,
                    'kategori_penggunaan' => $item['kategori_penggunaan'] ?? 'belum_diklasifikasikan',
                    'hpp_unit_saat_transaksi' => null,
                    'nilai_pengeluaran' => null,
                ]);

                if ($shouldPost) {
                    $this->stockLedgerService->recordOutgoingStock(
                        unit: $unit,
                        barang: $barang,
                        qty: $qty,
                        jenisMutasi: MutasiStok::JENIS_KELUAR,
                        tanggal: $tanggal,
                        referensiType: Pengeluaran::class,
                        referensiId: $header->id,
                        catatan: "Pengeluaran GU ({$header->nomor_pengeluaran})",
                        userId: $adminGu->id,
                        referensiDetailId: $detail->id,
                    );
                    $affectedBarangIds[] = $barang->id;
                }
            }

            foreach (array_unique($affectedBarangIds) as $barangId) {
                $this->dailyHppService->recalculateDailyBucket($unit, (int) $barangId, $tanggal, $adminGu->id);
            }

            return $header->fresh(['details.barang', 'details.divisiPeminta']);
        });
    }

    public function postDraftPenerimaan(UnitBisnis $unit, User $adminGu, Penerimaan $penerimaan): Penerimaan
    {
        $tanggal = Carbon::parse((string) $penerimaan->tanggal_penerimaan)->toDateString();
        $this->dailyHppService->assertPeriodOpen($unit->id, $tanggal);

        return DB::transaction(function () use ($unit, $adminGu, $penerimaan, $tanggal): Penerimaan {
            $locked = Penerimaan::query()
                ->with(['details.barang'])
                ->whereKey($penerimaan->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ((int) $locked->unit_bisnis_id !== (int) $unit->id || $locked->status !== 'draft') {
                throw new InvalidArgumentException('Hanya draft penerimaan milik unit ini yang dapat diposting.');
            }

            $affectedBarangIds = [];

            foreach ($locked->details as $detail) {
                if (! ($detail->barang instanceof Barang)) {
                    continue;
                }

                $this->stockLedgerService->recordIncomingReceipt(
                    unit: $unit,
                    barang: $detail->barang,
                    qty: (float) $detail->qty_real,
                    hargaSatuan: (float) $detail->cost,
                    tanggal: $tanggal,
                    referensiType: Penerimaan::class,
                    referensiId: $locked->id,
                    catatan: "Penerimaan GU ({$locked->nomor_penerimaan})",
                    userId: $adminGu->id,
                    referensiDetailId: $detail->id,
                );
                $affectedBarangIds[] = $detail->barang->id;
            }

            $locked->update([
                'status' => 'posted',
                'posted_by' => $adminGu->id,
                'posted_at' => now(),
            ]);

            if ($locked->pembelian_id !== null) {
                $this->syncPembelianFulfillment((int) $locked->pembelian_id, $locked->details);
            }

            foreach (array_unique($affectedBarangIds) as $barangId) {
                $this->dailyHppService->recalculateDailyBucket($unit, (int) $barangId, $tanggal, $adminGu->id);
            }

            return $locked->fresh(['details.barang']);
        });
    }

    public function reconcileAndPostPengeluaran(
        UnitBisnis $unit,
        User $adminGu,
        Pengeluaran $pengeluaran,
        array $itemsOverride = [],
        ?string $catatan = null,
    ): Pengeluaran {
        $tanggal = Carbon::parse((string) $pengeluaran->tanggal_pengeluaran)->toDateString();
        $this->dailyHppService->assertPeriodOpen($unit->id, $tanggal);

        return DB::transaction(function () use ($unit, $adminGu, $pengeluaran, $itemsOverride, $catatan, $tanggal): Pengeluaran {
            $locked = Pengeluaran::query()
                ->with(['details.barang'])
                ->whereKey($pengeluaran->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ((int) $locked->unit_bisnis_id !== (int) $unit->id
                || ! in_array((string) $locked->status, ['menunggu_rekonsiliasi', 'draft'], true)) {
                throw new InvalidArgumentException('Dokumen pengeluaran tidak valid untuk direkonsiliasi/diposting.');
            }

            $affectedBarangIds = [];

            foreach ($locked->details as $detail) {
                $override = $itemsOverride[$detail->id] ?? null;
                if (is_array($override)) {
                    $detail->update([
                        'qty' => isset($override['qty']) ? max(0.01, (float) $override['qty']) : $detail->qty,
                        'divisi_peminta_id' => array_key_exists('divisi_peminta_id', $override)
                            ? ($override['divisi_peminta_id'] !== '' && $override['divisi_peminta_id'] !== null ? (int) $override['divisi_peminta_id'] : null)
                            : $detail->divisi_peminta_id,
                        'kategori_penggunaan' => $override['kategori_penggunaan'] ?? $detail->kategori_penggunaan,
                    ]);
                    $detail->refresh();
                }

                if ($detail->barang instanceof Barang) {
                    $this->stockLedgerService->recordOutgoingStock(
                        unit: $unit,
                        barang: $detail->barang,
                        qty: (float) $detail->qty,
                        jenisMutasi: MutasiStok::JENIS_KELUAR,
                        tanggal: $tanggal,
                        referensiType: Pengeluaran::class,
                        referensiId: $locked->id,
                        catatan: "Pengeluaran GU ({$locked->nomor_pengeluaran})",
                        userId: $adminGu->id,
                        referensiDetailId: $detail->id,
                    );
                    $affectedBarangIds[] = $detail->barang->id;
                }
            }

            $locked->update([
                'status' => 'posted',
                'dicatat_oleh' => $adminGu->id,
                'posted_by' => $adminGu->id,
                'posted_at' => now(),
                'catatan' => $catatan !== null && trim($catatan) !== '' ? trim($catatan) : $locked->catatan,
            ]);

            foreach (array_unique($affectedBarangIds) as $barangId) {
                $this->dailyHppService->recalculateDailyBucket($unit, (int) $barangId, $tanggal, $adminGu->id);
            }

            return $locked->fresh(['details.barang', 'details.divisiPeminta']);
        });
    }

    public function rejectPengeluaranDraft(UnitBisnis $unit, User $adminGu, Pengeluaran $pengeluaran, string $alasan): Pengeluaran
    {
        return DB::transaction(function () use ($unit, $adminGu, $pengeluaran, $alasan): Pengeluaran {
            $locked = Pengeluaran::query()->whereKey($pengeluaran->id)->lockForUpdate()->firstOrFail();

            if ((int) $locked->unit_bisnis_id !== (int) $unit->id
                || ! in_array((string) $locked->status, ['menunggu_rekonsiliasi', 'draft'], true)) {
                throw new InvalidArgumentException('Hanya catatan menunggu rekonsiliasi/draft yang dapat ditolak.');
            }

            $locked->update([
                'status' => 'dibatalkan',
                'catatan' => trim(($locked->catatan ? $locked->catatan.' | ' : '')."Ditolak {$adminGu->name}: ".trim($alasan)),
            ]);

            return $locked;
        });
    }

    public function recordKwh(UnitBisnis $unit, User $adminGu, array $validated): KwhRecord
    {
        $tanggal = Carbon::parse((string) $validated['tanggal_catat'])->toDateString();
        $this->dailyHppService->assertPeriodOpen($unit->id, $tanggal);

        return DB::transaction(function () use ($unit, $adminGu, $validated, $tanggal): KwhRecord {
            $previous = KwhRecord::query()
                ->where('unit_bisnis_id', $unit->id)
                ->whereDate('tanggal_catat', '<', $tanggal)
                ->orderByDesc('tanggal_catat')
                ->first();

            $meterLwbp = (float) $validated['meter_lwbp'];
            $meterWbp = (float) $validated['meter_wbp'];
            $ct = (float) ($validated['ct_factor'] ?? 1);
            $tarifLwbp = (float) ($validated['tarif_lwbp'] ?? 0);
            $tarifWbp = (float) ($validated['tarif_wbp'] ?? 0);

            $selisihLwbp = $previous instanceof KwhRecord ? max(0.0, ($meterLwbp - (float) $previous->meter_lwbp) * $ct) : 0.0;
            $selisihWbp = $previous instanceof KwhRecord ? max(0.0, ($meterWbp - (float) $previous->meter_wbp) * $ct) : 0.0;
            $nominalLwbp = isset($validated['nominal_lwbp']) ? (float) $validated['nominal_lwbp'] : round($selisihLwbp * $tarifLwbp, 4);
            $nominalWbp = isset($validated['nominal_wbp']) ? (float) $validated['nominal_wbp'] : round($selisihWbp * $tarifWbp, 4);
            $totalBiaya = isset($validated['total_biaya']) ? (float) $validated['total_biaya'] : round($nominalLwbp + $nominalWbp, 4);

            return KwhRecord::query()->updateOrCreate(
                [
                    'unit_bisnis_id' => $unit->id,
                    'tanggal_catat' => $tanggal,
                ],
                [
                    'meter_lwbp' => $meterLwbp,
                    'selisih_lwbp' => $selisihLwbp,
                    'meter_wbp' => $meterWbp,
                    'selisih_wbp' => $selisihWbp,
                    'ct_factor' => $ct,
                    'tarif_lwbp' => $tarifLwbp,
                    'tarif_wbp' => $tarifWbp,
                    'nominal_lwbp' => $nominalLwbp,
                    'nominal_wbp' => $nominalWbp,
                    'total_biaya' => $totalBiaya,
                    'keterangan' => $validated['keterangan'] ?? null,
                    'dicatat_oleh' => $adminGu->id,
                    'status' => 'posted',
                    'posted_by' => $adminGu->id,
                    'posted_at' => now(),
                ],
            );
        });
    }

    private function assertValidPelaksana(UnitBisnis $unit, mixed $pelaksanaFisikId): void
    {
        if (empty($pelaksanaFisikId)) {
            return;
        }

        $exists = User::query()
            ->whereKey((int) $pelaksanaFisikId)
            ->where('is_aktif', true)
            ->whereHas('unitBisnis', static fn ($q) => $q->where('unit_bisnis.id', $unit->id))
            ->exists();

        if (! $exists) {
            throw new InvalidArgumentException('Pelaksana fisik tidak terdaftar atau tidak aktif pada unit bisnis ini.');
        }
    }

    private function syncPembelianFulfillment(int $pembelianId, Collection $receiptDetails): void
    {
        $pembelian = Pembelian::query()
            ->with('details')
            ->whereKey($pembelianId)
            ->lockForUpdate()
            ->first();

        if (! $pembelian instanceof Pembelian) {
            return;
        }

        foreach ($receiptDetails as $receiptDetail) {

            $poDetail = $pembelian->details->firstWhere('barang_id', $receiptDetail->barang_id);
            if ($poDetail instanceof DetailPembelian) {
                $poDetail->update([
                    'qty_diterima' => round((float) $poDetail->qty_diterima + (float) $receiptDetail->qty_real, 4),
                ]);
            }
        }

        $pembelian->refresh()->load('details');
        $allFulfilled = $pembelian->details->every(
            static fn (DetailPembelian $detail): bool => (float) $detail->qty_diterima + 0.0001 >= (float) $detail->qty_diminta
        );
        $anyFulfilled = $pembelian->details->contains(
            static fn (DetailPembelian $detail): bool => (float) $detail->qty_diterima > 0
        );

        if ($anyFulfilled) {
            $pembelian->update([
                'status' => $allFulfilled ? 'SELESAI' : 'SEBAGIAN_DITERIMA',
            ]);
        }
    }
}
