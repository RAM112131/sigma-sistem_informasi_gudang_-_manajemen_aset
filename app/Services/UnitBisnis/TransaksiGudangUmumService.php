<?php

declare(strict_types=1);

namespace App\Services\UnitBisnis;

use App\Models\Barang;
use App\Models\DetailPenerimaan;
use App\Models\DetailPengeluaran;
use App\Models\DivisiPeminta;
use App\Models\MutasiStok;
use App\Models\Penerimaan;
use App\Models\Pengeluaran;
use App\Models\UnitBisnis;
use App\Models\User;
use App\Services\AdminGu\Reports\ReportCache;
use App\Services\Inventory\StockLedgerService;
use App\Services\Shared\UnitBisnisContextResolver;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

final class TransaksiGudangUmumService
{
    public function __construct(
        private readonly StockLedgerService $stockLedgerService,
        private readonly DailyHppCalculationService $dailyHppService,
        private readonly ?UnitBisnisContextResolver $unitResolver = null,
        private readonly ?ReportCache $reportCache = null,
    ) {}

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
            ->whereHas('unitBisnis', static fn (Builder $query): Builder => $query
                ->whereRaw("LOWER(nama) LIKE '%store%'"))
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

    public function recordPenerimaan(UnitBisnis $unit, User $adminGu, array $validated): Penerimaan
    {
        $tanggal = Carbon::parse((string) $validated['tanggal_penerimaan'])->toDateString();

        if (($validated['sumber_penerimaan'] ?? null) === 'store') {
            $pengeluaran = Pengeluaran::query()
                ->with(['details:id,pengeluaran_id,barang_id', 'unitBisnis:id,nama'])
                ->find($validated['pengeluaran_store_id'] ?? 0);
            if (! $pengeluaran instanceof Pengeluaran) {
                throw new InvalidArgumentException('Dokumen pengeluaran Store tidak ditemukan.');
            }

            $receivedByDetailId = $this->mapStoreReceiptItems($pengeluaran, $validated['items'] ?? []);

            return $this->receiveStorePengeluaranFromStore(
                $unit,
                $adminGu,
                $pengeluaran,
                isset($validated['pelaksana_fisik_id']) ? (int) $validated['pelaksana_fisik_id'] : null,
                $tanggal,
                $receivedByDetailId,
                $validated['catatan'] ?? null,
            );
        }

        $status = (string) ($validated['status'] ?? 'posted');
        $shouldPost = $status === 'posted';

        if ($shouldPost) {
            $this->dailyHppService->assertPeriodOpen($unit->id, $tanggal);
        }

        $penerimaan = DB::transaction(function () use ($unit, $adminGu, $validated, $tanggal, $status, $shouldPost): Penerimaan {
            $this->assertValidPelaksana($unit, $validated['pelaksana_fisik_id'] ?? null);

            $nomor = ! empty($validated['nomor_penerimaan'])
                ? (string) $validated['nomor_penerimaan']
                : sprintf('RCV-GU-%s-%s', now()->format('Ymd'), strtoupper(substr(bin2hex(random_bytes(3)), 0, 5)));

            $header = Penerimaan::query()->create([
                'nomor_penerimaan' => $nomor,
                'unit_bisnis_id' => $unit->id,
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

            foreach (array_unique($affectedBarangIds) as $barangId) {
                $this->dailyHppService->recalculateDailyBucket($unit, (int) $barangId, $tanggal, $adminGu->id);
            }

            return $header->fresh(['details.barang']);
        });

        if ($shouldPost) {
            $this->invalidateReports((int) $unit->id);
        }

        return $penerimaan;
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
                ->with(['unitBisnis:id,nama', 'details.barang', 'details.satuan'])
                ->whereKey($pengeluaran->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ((int) $locked->unit_tujuan_id !== (int) $unit->id
                || $locked->jenis_penerima !== 'unit_bisnis'
                || $locked->status !== 'posted'
                || ! str_contains(strtolower((string) $locked->unitBisnis?->nama), 'store')) {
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

                $qtyToReceive = $receivedByDetailId === []
                    ? $remaining
                    : (array_key_exists($detail->id, $receivedByDetailId)
                        ? max(0.0, (float) $receivedByDetailId[$detail->id])
                        : 0.0);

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
                'status' => 'draft',
                'catatan' => trim((string) $catatan) !== ''
                    ? trim((string) $catatan)
                    : "Penerimaan dari Pengeluaran Store ({$locked->nomor_pengeluaran})",
                'pelaksana_fisik_id' => $pelaksanaFisikId,
                'dicatat_oleh' => $adminGu->id,
            ]);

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

            }

            return $header->fresh(['details.barang']);
        });
    }

    public function recordPengeluaran(UnitBisnis $unit, User $adminGu, array $validated): Pengeluaran
    {
        $tanggal = Carbon::parse((string) $validated['tanggal_pengeluaran'])->toDateString();
        $status = (string) ($validated['status'] ?? 'posted');
        $shouldPost = $status === 'posted';

        foreach ($validated['items'] as $index => $item) {
            $this->assertValidPengeluaranDivisi(
                $unit,
                $item['divisi_peminta_id'] ?? null,
                'Barang pada baris '.($index + 1),
            );
        }

        if ($shouldPost) {
            $this->dailyHppService->assertPeriodOpen($unit->id, $tanggal);
        }

        $pengeluaran = DB::transaction(function () use ($unit, $adminGu, $validated, $tanggal, $status, $shouldPost): Pengeluaran {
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

        if ($shouldPost) {
            $this->invalidateReports((int) $unit->id);
        }

        return $pengeluaran;
    }

    public function postDraftPenerimaan(UnitBisnis $unit, User $adminGu, Penerimaan $penerimaan): Penerimaan
    {
        $posted = DB::transaction(function () use ($unit, $adminGu, $penerimaan): Penerimaan {
            $locked = Penerimaan::query()
                ->with(['details.barang'])
                ->whereKey($penerimaan->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ((int) $locked->unit_bisnis_id !== (int) $unit->id || $locked->status !== 'draft') {
                throw new InvalidArgumentException('Hanya draft penerimaan milik unit ini yang dapat diposting.');
            }

            if ($locked->details->isEmpty()) {
                throw new InvalidArgumentException('Draft penerimaan tidak memiliki rincian barang dan tidak dapat diposting.');
            }

            $tanggal = Carbon::parse((string) $locked->tanggal_penerimaan)->toDateString();
            $this->dailyHppService->assertPeriodOpen($unit->id, $tanggal);

            $affectedBarangIds = [];

            foreach ($locked->details as $detail) {
                if (! ($detail->barang instanceof Barang)) {
                    throw new InvalidArgumentException('Rincian barang pada draft penerimaan tidak valid atau sudah dihapus; dokumen tidak dapat diposting.');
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

            foreach (array_unique($affectedBarangIds) as $barangId) {
                $this->dailyHppService->recalculateDailyBucket($unit, (int) $barangId, $tanggal, $adminGu->id);
            }

            return $locked->fresh(['details.barang']);
        });

        $this->invalidateReports((int) $unit->id);

        return $posted;
    }

    public function reconcileAndPostPengeluaran(
        UnitBisnis $unit,
        User $adminGu,
        Pengeluaran $pengeluaran,
        array $itemsOverride = [],
        ?string $catatan = null,
    ): Pengeluaran {
        $posted = DB::transaction(function () use ($unit, $adminGu, $pengeluaran, $itemsOverride, $catatan): Pengeluaran {
            $locked = Pengeluaran::query()
                ->with(['details.barang'])
                ->whereKey($pengeluaran->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ((int) $locked->unit_bisnis_id !== (int) $unit->id
                || ! in_array((string) $locked->status, ['menunggu_rekonsiliasi', 'draft'], true)) {
                throw new InvalidArgumentException('Dokumen pengeluaran tidak valid untuk direkonsiliasi/diposting.');
            }

            if ($locked->details->isEmpty()) {
                throw new InvalidArgumentException('Draft pengeluaran tidak memiliki rincian barang dan tidak dapat diposting.');
            }

            $tanggal = Carbon::parse((string) $locked->tanggal_pengeluaran)->toDateString();
            $this->dailyHppService->assertPeriodOpen($unit->id, $tanggal);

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

                if (! ($detail->barang instanceof Barang)) {
                    throw new InvalidArgumentException('Rincian barang pada draft pengeluaran tidak valid atau sudah dihapus; dokumen tidak dapat diposting.');
                }

                $this->assertValidPengeluaranDivisi(
                    $unit,
                    $detail->divisi_peminta_id,
                    "Barang {$detail->barang->nama}",
                );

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

            $locked->update([
                'status' => 'posted',
                'posted_by' => $adminGu->id,
                'posted_at' => now(),
                'catatan' => $catatan !== null && trim($catatan) !== '' ? trim($catatan) : $locked->catatan,
            ]);

            foreach (array_unique($affectedBarangIds) as $barangId) {
                $this->dailyHppService->recalculateDailyBucket($unit, (int) $barangId, $tanggal, $adminGu->id);
            }

            return $locked->fresh(['details.barang', 'details.divisiPeminta']);
        });

        $this->invalidateReports((int) $unit->id);

        return $posted;
    }

    public function postDraftPengeluaran(
        UnitBisnis $unit,
        User $adminGu,
        Pengeluaran $pengeluaran,
    ): Pengeluaran {
        return $this->reconcileAndPostPengeluaran($unit, $adminGu, $pengeluaran);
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

    private function mapStoreReceiptItems(Pengeluaran $pengeluaran, array $items): array
    {
        if ($items === []) {
            return [];
        }

        $detailsById = $pengeluaran->details->keyBy('id');
        $detailsByBarang = $pengeluaran->details->groupBy('barang_id');
        $mapped = [];

        foreach ($items as $item) {
            if (! array_key_exists('qty_real', $item) || $item['qty_real'] === null || $item['qty_real'] === '') {
                throw new InvalidArgumentException('Setiap item penerimaan Store yang dikirim harus menyertakan qty_real.');
            }

            $qtyReal = (float) $item['qty_real'];
            if (! empty($item['detail_pengeluaran_id'])) {
                $detailId = (int) $item['detail_pengeluaran_id'];
                if (! $detailsById->has($detailId)) {
                    throw new InvalidArgumentException('Detail pengeluaran Store yang dipilih tidak cocok dengan dokumen sumber.');
                }
            } elseif (! empty($item['barang_id'])) {
                $matches = $detailsByBarang->get((int) $item['barang_id']);
                if ($matches === null || $matches->isEmpty()) {
                    throw new InvalidArgumentException('Barang pada daftar penerimaan tidak ditemukan pada pengeluaran Store sumber.');
                }
                if ($matches->count() > 1) {
                    throw new InvalidArgumentException('Dokumen Store memiliki beberapa baris untuk barang yang sama; kirim detail_pengeluaran_id agar tidak ambigu.');
                }
                $detailId = (int) $matches->first()->id;
            } else {
                throw new InvalidArgumentException('Setiap item penerimaan Store harus menyertakan detail_pengeluaran_id atau barang_id.');
            }

            if (array_key_exists($detailId, $mapped)) {
                throw new InvalidArgumentException('Baris pengeluaran Store dikirim lebih dari satu kali pada daftar penerimaan.');
            }

            $mapped[$detailId] = $qtyReal;
        }

        return $mapped;
    }

    private function invalidateReports(int $unitId): void
    {
        ($this->reportCache ?? app(ReportCache::class))->forgetForUnit($unitId);
    }

    private function assertValidPelaksana(UnitBisnis $unit, mixed $pelaksanaFisikId): void
    {
        if (empty($pelaksanaFisikId)) {
            return;
        }

        $pelaksana = User::query()
            ->with('roles:id,name')
            ->whereKey((int) $pelaksanaFisikId)
            ->where('is_aktif', true)
            ->first();

        $resolver = $this->unitResolver ?? app(UnitBisnisContextResolver::class);
        $hasGuRole = $pelaksana instanceof User
            && $pelaksana->hasAnyRole(['Recording Gudang Umum', 'Admin Gudang Umum']);
        $canAccessUnit = $pelaksana instanceof User
            && $resolver->userCanAccessUnit($pelaksana, (int) $unit->id, false);

        if (! $pelaksana instanceof User || ! $hasGuRole || ! $canAccessUnit) {
            throw ValidationException::withMessages([
                'pelaksana_fisik_id' => 'Pelaksana fisik harus berupa akun aktif Gudang Umum (Admin/Recording GU) yang ditugaskan pada unit bisnis ini.',
            ]);
        }
    }

    private function assertValidPengeluaranDivisi(UnitBisnis $unit, mixed $divisiId, string $context): void
    {
        if (empty($divisiId)) {
            throw new InvalidArgumentException("{$context} wajib memiliki divisi peminta.");
        }

        $exists = DivisiPeminta::query()
            ->where('id_divisi_peminta', (int) $divisiId)
            ->where('unit_bisnis_id', $unit->id)
            ->where('is_aktif', true)
            ->exists();

        if (! $exists) {
            throw new InvalidArgumentException("Divisi peminta untuk {$context} tidak aktif atau bukan milik unit ini.");
        }
    }
}
