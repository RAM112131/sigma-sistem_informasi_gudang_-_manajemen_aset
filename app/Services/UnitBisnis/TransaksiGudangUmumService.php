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
use App\Services\Inventory\ReceiptQuantityCalculator;
use App\Services\Inventory\StockLedgerService;
use App\Services\Shared\UnitBisnisContextResolver;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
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
                'details.satuan:id_satuan,nama',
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

        $rows = DetailPenerimaan::query()
            ->join('penerimaans as p', 'p.id', '=', 'detail_penerimaans.penerimaan_id')
            ->whereIn('p.pengeluaran_store_id', $pengeluarans->modelKeys())
            ->whereIn('p.status', ['draft', 'posted'])
            ->whereNotNull('detail_penerimaans.detail_pengeluaran_id')
            ->selectRaw('detail_penerimaans.detail_pengeluaran_id, p.status, SUM(detail_penerimaans.qty_real) AS total_real, SUM(detail_penerimaans.qty_return) AS total_return')
            ->groupBy('detail_penerimaans.detail_pengeluaran_id', 'p.status')
            ->get();

        $postedRealByDetail = [];
        $draftRealByDetail = [];
        $returnByDetail = [];

        foreach ($rows as $row) {
            $detailId = (int) $row->detail_pengeluaran_id;
            $returnByDetail[$detailId] = ($returnByDetail[$detailId] ?? 0.0) + (float) ($row->total_return ?? 0);

            if ($row->status === 'posted') {
                $postedRealByDetail[$detailId] = ($postedRealByDetail[$detailId] ?? 0.0) + (float) ($row->total_real ?? 0);
            } elseif ($row->status === 'draft') {
                $draftRealByDetail[$detailId] = ($draftRealByDetail[$detailId] ?? 0.0) + (float) ($row->total_real ?? 0);
            }
        }

        return $pengeluarans
            ->each(static function (Pengeluaran $pengeluaran) use ($postedRealByDetail, $draftRealByDetail, $returnByDetail): void {
                $hasRemaining = false;
                $hasZeroCost = false;

                foreach ($pengeluaran->details as $detail) {
                    $detailId = (int) $detail->id;
                    $postedReal = (float) ($postedRealByDetail[$detailId] ?? 0);
                    $draftReal = (float) ($draftRealByDetail[$detailId] ?? 0);
                    $totalReturn = (float) ($returnByDetail[$detailId] ?? 0);
                    $remaining = max(0.0, round((float) $detail->qty - $postedReal - $draftReal - $totalReturn, 4));
                    $costSnapshot = (float) ($detail->hpp_unit_snapshot ?? $detail->hpp_unit_saat_transaksi ?? 0);

                    $detail->setAttribute('qty_diterima', $postedReal);
                    $detail->setAttribute('qty_draft', $draftReal);
                    $detail->setAttribute('qty_return', $totalReturn);
                    $detail->setAttribute('qty_sisa', $remaining);
                    $detail->setAttribute('cost_snapshot', $costSnapshot);

                    if ($remaining > 0) {
                        $hasRemaining = true;
                        if ($costSnapshot <= 0) {
                            $hasZeroCost = true;
                        }
                    }
                }

                $pengeluaran->setAttribute('has_remaining', $hasRemaining);
                $pengeluaran->setAttribute('has_zero_cost', $hasZeroCost);
            })
            ->filter(static fn (Pengeluaran $pengeluaran): bool => (bool) $pengeluaran->getAttribute('has_remaining'))
            ->values();
    }

    public function previewNomorPenerimaan(UnitBisnis $unit, ?Carbon $date = null): string
    {
        $targetDate = $date ?? now();
        $datePrefix = $this->nomorPenerimaanDatePrefix($unit, $targetDate);
        $nextSequence = $this->nextNomorPenerimaanSequence($unit->id, $datePrefix, lock: false);
        $token = str_pad((string) random_int(0, 999), 3, '0', STR_PAD_LEFT);

        return $datePrefix.$token.'-'.str_pad((string) $nextSequence, 3, '0', STR_PAD_LEFT);
    }

    public function abbreviateUnitCode(UnitBisnis $unit): string
    {
        $nama = strtoupper(trim((string) $unit->nama));
        $kode = strtoupper(trim((string) $unit->kode));

        if (str_contains($nama, 'STORE') || $kode === 'STR' || $kode === 'STORE') {
            return 'STR';
        }

        if (str_contains($nama, 'SUKAHATI') || $kode === 'SHT' || str_contains($kode, 'SHT')) {
            return 'SHT';
        }

        $cleanKode = (string) preg_replace('/[^A-Z0-9]/', '', $kode);
        if ($cleanKode !== '' && strlen($cleanKode) >= 2 && strlen($cleanKode) <= 4 && ctype_alpha($cleanKode)) {
            return $cleanKode;
        }

        $stripped = (string) preg_replace('/\b(GUDANG|UNIT|BISNIS|UMUM|PT|CV|TOKO|TEST)\b/u', ' ', $nama);
        $words = array_values(array_filter(preg_split('/[^A-Z0-9]+/', $stripped) ?: []));

        if (count($words) >= 2) {
            $initials = '';
            foreach ($words as $word) {
                $initials .= $word[0];
                if (strlen($initials) >= 3) {
                    break;
                }
            }

            return $initials;
        }

        $single = $words[0] ?? $cleanKode;
        if ($single === '') {
            return 'UB'.$unit->id;
        }

        $consonants = $single[0].(string) preg_replace('/[AEIOU]/', '', substr($single, 1));
        $candidate = strlen($consonants) >= 3 ? substr($consonants, 0, 3) : substr($single, 0, 3);

        return strtoupper($candidate);
    }

    private function reserveNomorPenerimaan(UnitBisnis $unit, Carbon $date): string
    {
        if (DB::connection()->getDriverName() === 'pgsql') {
            DB::statement('SELECT pg_advisory_xact_lock(?)', [
                crc32('penerimaan_nomor_'.$unit->id.'_'.$date->toDateString()),
            ]);
        }

        $datePrefix = $this->nomorPenerimaanDatePrefix($unit, $date);
        $nextSequence = $this->nextNomorPenerimaanSequence($unit->id, $datePrefix, lock: true);
        $token = str_pad((string) random_int(0, 999), 3, '0', STR_PAD_LEFT);

        return $datePrefix.$token.'-'.str_pad((string) $nextSequence, 3, '0', STR_PAD_LEFT);
    }

    private function nextNomorPenerimaanSequence(int $unitId, string $datePrefix, bool $lock = false): int
    {
        $query = Penerimaan::query()
            ->where('unit_bisnis_id', $unitId)
            ->where('nomor_penerimaan', 'like', $datePrefix.'%');

        if ($lock) {
            $query->lockForUpdate();
        }

        $numbers = $query->pluck('nomor_penerimaan');
        $maxSequence = 0;
        $pattern = '/^'.preg_quote($datePrefix, '/').'(?:\d{3})?-(\d+)$/';

        foreach ($numbers as $number) {
            if (preg_match($pattern, (string) $number, $matches) === 1) {
                $maxSequence = max($maxSequence, (int) $matches[1]);
            }
        }

        return $maxSequence + 1;
    }

    private function nomorPenerimaanDatePrefix(UnitBisnis $unit, Carbon $date): string
    {
        return 'REC-'.$this->abbreviateUnitCode($unit).'-'.$date->format('dmY');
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

            $mappedStore = $this->mapStoreReceiptItemsDetailed($pengeluaran, $validated['items'] ?? []);

            return $this->receiveStorePengeluaranFromStore(
                $unit,
                $adminGu,
                $pengeluaran,
                isset($validated['pelaksana_fisik_id']) ? (int) $validated['pelaksana_fisik_id'] : null,
                $tanggal,
                $mappedStore['received'],
                $validated['catatan'] ?? null,
                $mappedStore['returned'],
                $mappedStore['notes'],
                $mappedStore['dispositions'],
                $mappedStore['conditions'],
            );
        }

        $status = (string) ($validated['status'] ?? 'posted');
        $shouldPost = $status === 'posted';

        if ($shouldPost) {
            $this->dailyHppService->assertPeriodOpen($unit->id, $tanggal);
        }

        $attempt = 0;
        while (true) {
            $attempt++;

            try {
                $penerimaan = DB::transaction(function () use ($unit, $adminGu, $validated, $tanggal, $status, $shouldPost): Penerimaan {
                    $this->assertValidPelaksana($unit, $validated['pelaksana_fisik_id'] ?? null);

                    $nomor = ! empty($validated['nomor_penerimaan'])
                        ? (string) $validated['nomor_penerimaan']
                        : $this->reserveNomorPenerimaan($unit, now());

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
                    $calculator = app(ReceiptQuantityCalculator::class);

                    foreach ($validated['items'] as $index => $item) {
                        $barang = Barang::query()->whereKey((int) $item['barang_id'])->where('is_aktif', true)->firstOrFail();
                        $rawQtyReal = (float) ($item['qty_real'] ?? 0);
                        $qtyReceipt = isset($item['qty_receipt']) && $item['qty_receipt'] !== '' ? (float) $item['qty_receipt'] : $rawQtyReal;
                        $qtyFisik = isset($item['qty_fisik']) && $item['qty_fisik'] !== '' ? (float) $item['qty_fisik'] : $rawQtyReal;
                        $qtyRusak = (float) ($item['qty_rusak'] ?? 0);
                        $calc = $calculator->calculate($qtyReceipt, $qtyFisik, $qtyRusak);

                        $qtyMasukStok = $calc['qty_masuk_stok'];
                        $qtyReturn = (float) ($item['qty_return'] ?? 0);
                        $cost = (float) $item['cost'];
                        $totalNetto = isset($item['total_netto']) ? (float) $item['total_netto'] : round($qtyMasukStok * $cost, 4);

                        $detail = DetailPenerimaan::query()->create([
                            'penerimaan_id' => $header->id,
                            'barang_id' => $barang->id,
                            'deskripsi_barang' => $item['deskripsi_barang'] ?? $barang->nama,
                            'qty_receipt' => $calc['qty_sj'],
                            'qty_fisik' => $calc['qty_fisik'],
                            'qty_baik' => $calc['qty_baik'],
                            'qty_real' => $qtyMasukStok,
                            'qty_return' => $qtyReturn,
                            'kondisi' => $calc['kondisi'],
                            'qty_rusak' => $calc['qty_rusak'],
                            'qty_kurang' => $calc['qty_kurang'],
                            'qty_lebih' => $calc['qty_lebih'],
                            'qty_ditahan' => $calc['qty_ditahan'],
                            'qty_kurang_po' => $calc['qty_kurang_po'],
                            'satuan_id' => $item['satuan_id'] ?? $barang->satuan_id,
                            'cost' => $cost,
                            'total_netto' => $totalNetto,
                            'user_create_text' => $item['user_create_text'] ?? $adminGu->name,
                            'date_create_source' => $item['date_create_source'] ?? now(),
                            'catatan' => $item['catatan'] ?? null,
                            'urutan_sumber' => $index + 1,
                        ]);

                        if ($shouldPost && $qtyMasukStok > 0) {
                            $this->stockLedgerService->recordIncomingReceipt(
                                unit: $unit,
                                barang: $barang,
                                qty: $qtyMasukStok,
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

                break;
            } catch (UniqueConstraintViolationException $exception) {
                if (! empty($validated['nomor_penerimaan']) || $attempt >= 5) {
                    throw $exception;
                }
            }
        }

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
        array $returnedByDetailId = [],
        array $notesByDetailId = [],
        array $returnDispositionByDetailId = [],
        array $conditionsByDetailId = [],
    ): Penerimaan {
        $tanggal = Carbon::parse($tanggalPenerimaan ?? now()->toDateString())->toDateString();

        $attempt = 0;
        while (true) {
            $attempt++;

            try {
                return DB::transaction(function () use (
                    $unit,
                    $adminGu,
                    $pengeluaran,
                    $pelaksanaFisikId,
                    $tanggal,
                    $receivedByDetailId,
                    $catatan,
                    $returnedByDetailId,
                    $notesByDetailId,
                    $returnDispositionByDetailId,
                    $conditionsByDetailId,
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

                    $detailIds = array_map('intval', $locked->details->modelKeys());
                    $requestedIds = array_unique(array_merge(
                        array_keys($receivedByDetailId),
                        array_keys($returnedByDetailId),
                        array_keys($notesByDetailId),
                        array_keys($returnDispositionByDetailId),
                    ));
                    foreach ($requestedIds as $requestedDetailId) {
                        if (! in_array((int) $requestedDetailId, $detailIds, true)) {
                            throw new InvalidArgumentException('Detail pengeluaran Store yang akan diterima tidak ditemukan.');
                        }
                    }

                    $processedByDetail = DetailPenerimaan::query()
                        ->join('penerimaans as p', 'p.id', '=', 'detail_penerimaans.penerimaan_id')
                        ->where('p.pengeluaran_store_id', $locked->id)
                        ->whereIn('p.status', ['draft', 'posted'])
                        ->whereNotNull('detail_penerimaans.detail_pengeluaran_id')
                        ->selectRaw('detail_penerimaans.detail_pengeluaran_id, SUM(detail_penerimaans.qty_real + detail_penerimaans.qty_return) AS total')
                        ->groupBy('detail_penerimaans.detail_pengeluaran_id')
                        ->pluck('total', 'detail_pengeluaran_id');

                    $hasExplicitQuantities = $receivedByDetailId !== [] || $returnedByDetailId !== [];

                    $prepared = [];
                    foreach ($locked->details as $index => $detail) {
                        $alreadyProcessed = (float) ($processedByDetail[$detail->id] ?? 0);
                        $remaining = max(0.0, round((float) $detail->qty - $alreadyProcessed, 4));
                        if ($remaining <= 0) {
                            continue;
                        }

                        $qtyToReceive = ! $hasExplicitQuantities
                            ? $remaining
                            : (array_key_exists($detail->id, $receivedByDetailId)
                                ? max(0.0, (float) $receivedByDetailId[$detail->id])
                                : 0.0);

                        $qtyReturn = array_key_exists($detail->id, $returnedByDetailId)
                            ? max(0.0, (float) $returnedByDetailId[$detail->id])
                            : 0.0;

                        if ($qtyToReceive + $qtyReturn > $remaining + 0.0001) {
                            throw new InvalidArgumentException(
                                "Total qty diterima + ditolak untuk {$detail->barang?->nama} melebihi sisa pengeluaran Store ({$remaining})."
                            );
                        }

                        $qtyToReceive = round($qtyToReceive, 4);
                        $qtyReturn = round($qtyReturn, 4);

                        if ($qtyToReceive <= 0 && $qtyReturn <= 0) {
                            continue;
                        }

                        $itemNote = isset($notesByDetailId[$detail->id]) ? trim((string) $notesByDetailId[$detail->id]) : '';
                        $generalNote = trim((string) $catatan);
                        $disposition = null;
                        $alasanReturn = null;

                        if ($qtyReturn > 0) {
                            $rawDisposition = (string) ($returnDispositionByDetailId[$detail->id] ?? 'retur_store');
                            if (! in_array($rawDisposition, ['retur_store', 'berita_acara'], true)) {
                                throw new InvalidArgumentException(
                                    "Pilih tindak lanjut qty ditolak untuk {$detail->barang?->nama} (Retur ke Store atau Berita Acara)."
                                );
                            }

                            $disposition = $rawDisposition;
                            $alasanReturn = $itemNote !== '' ? $itemNote : ($generalNote !== '' ? $generalNote : null);

                            if ($disposition === 'berita_acara' && $alasanReturn === null) {
                                throw new InvalidArgumentException(
                                    "Berita acara rusak/hilang untuk {$detail->barang?->nama} wajib disertai alasan tertulis pada Catatan Umum."
                                );
                            }
                        }

                        $condition = $conditionsByDetailId[$detail->id] ?? [];
                        $rawFisik = isset($condition['qty_fisik']) && $condition['qty_fisik'] !== ''
                            ? (float) $condition['qty_fisik']
                            : $qtyToReceive;
                        $prepared[] = [
                            'detail' => $detail,
                            'qty_sj' => $remaining,
                            'qty_fisik' => $rawFisik,
                            'qty_real' => $qtyToReceive,
                            'qty_return' => $qtyReturn,
                            'kondisi' => (string) ($condition['kondisi'] ?? 'Baik'),
                            'qty_rusak' => (float) ($condition['qty_rusak'] ?? 0),
                            'qty_kurang' => (float) ($condition['qty_kurang'] ?? 0),
                            'qty_lebih' => (float) ($condition['qty_lebih'] ?? 0),
                            'tindak_lanjut_return' => $disposition,
                            'alasan_return' => $alasanReturn,
                            'catatan' => $itemNote !== '' ? $itemNote : $detail->keterangan_detail,
                            'index' => $index,
                        ];
                    }

                    if ($prepared === []) {
                        throw new InvalidArgumentException('Tidak ada item tersisa untuk diterima pada pengeluaran Store ini.');
                    }

                    $nomor = $this->reserveNomorPenerimaan($unit, now());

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

                    $calculator = app(ReceiptQuantityCalculator::class);

                    foreach ($prepared as $row) {
                        /** @var DetailPengeluaran $detail */
                        $detail = $row['detail'];
                        $barang = $detail->barang;
                        if (! $barang instanceof Barang) {
                            continue;
                        }

                        $calc = $calculator->calculate(
                            (float) ($row['qty_sj'] ?? $row['qty_real']),
                            (float) ($row['qty_fisik'] ?? $row['qty_real']),
                            (float) ($row['qty_rusak'] ?? 0),
                        );
                        $qtyMasukStok = $calc['qty_masuk_stok'];
                        $qtyReturn = (float) $row['qty_return'];
                        $cost = (float) ($detail->hpp_unit_snapshot ?? $detail->hpp_unit_saat_transaksi ?? 0);

                        DetailPenerimaan::query()->create([
                            'penerimaan_id' => $header->id,
                            'detail_pengeluaran_id' => $detail->id,
                            'barang_id' => $barang->id,
                            'deskripsi_barang' => $barang->nama,
                            'qty_receipt' => $calc['qty_sj'],
                            'qty_fisik' => $calc['qty_fisik'],
                            'qty_baik' => $calc['qty_baik'],
                            'qty_real' => $qtyMasukStok,
                            'qty_return' => $qtyReturn,
                            'kondisi' => $calc['kondisi'],
                            'qty_rusak' => $calc['qty_rusak'],
                            'qty_kurang' => $calc['qty_kurang'],
                            'qty_lebih' => $calc['qty_lebih'],
                            'qty_ditahan' => $calc['qty_ditahan'],
                            'qty_kurang_po' => $calc['qty_kurang_po'],
                            'tindak_lanjut_return' => $row['tindak_lanjut_return'],
                            'alasan_return' => $row['alasan_return'],
                            'satuan_id' => $detail->satuan_id ?? $barang->satuan_id,
                            'cost' => $cost,
                            'total_netto' => round($qtyMasukStok * $cost, 4),
                            'user_create_text' => $adminGu->name,
                            'date_create_source' => now(),
                            'catatan' => $row['catatan'],
                            'urutan_sumber' => ((int) $row['index']) + 1,
                        ]);
                    }

                    return $header->fresh(['details.barang']);
                });
            } catch (UniqueConstraintViolationException $exception) {
                if ($attempt >= 5) {
                    throw $exception;
                }
            }
        }
    }

    public function deleteDraftPenerimaan(UnitBisnis $unit, Penerimaan $penerimaan): void
    {
        DB::transaction(function () use ($unit, $penerimaan): void {
            $locked = Penerimaan::query()
                ->whereKey($penerimaan->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ((int) $locked->unit_bisnis_id !== (int) $unit->id || $locked->status !== 'draft') {
                throw new InvalidArgumentException('Hanya draft penerimaan milik unit ini yang dapat dihapus.');
            }

            $locked->details()->delete();
            $locked->delete();
        });
    }

    public function previewNomorPengeluaran(UnitBisnis $unit, ?Carbon $date = null): string
    {
        $targetDate = $date ?? now();
        $datePrefix = $this->nomorPengeluaranDatePrefix($unit, $targetDate);
        $nextSequence = $this->nextNomorPengeluaranSequence($unit->id, $datePrefix, lock: false);
        $token = str_pad((string) random_int(0, 999), 3, '0', STR_PAD_LEFT);

        return $datePrefix.$token.'-'.str_pad((string) $nextSequence, 3, '0', STR_PAD_LEFT);
    }

    private function reserveNomorPengeluaran(UnitBisnis $unit, Carbon $date): string
    {
        if (DB::connection()->getDriverName() === 'pgsql') {
            DB::statement('SELECT pg_advisory_xact_lock(?)', [
                crc32('pengeluaran_gu_nomor_'.$unit->id.'_'.$date->toDateString()),
            ]);
        }

        $datePrefix = $this->nomorPengeluaranDatePrefix($unit, $date);
        $nextSequence = $this->nextNomorPengeluaranSequence($unit->id, $datePrefix, lock: true);
        $token = str_pad((string) random_int(0, 999), 3, '0', STR_PAD_LEFT);

        return $datePrefix.$token.'-'.str_pad((string) $nextSequence, 3, '0', STR_PAD_LEFT);
    }

    private function nextNomorPengeluaranSequence(int $unitId, string $datePrefix, bool $lock = false): int
    {
        $query = Pengeluaran::query()
            ->where('unit_bisnis_id', $unitId)
            ->where('nomor_pengeluaran', 'like', $datePrefix.'%');

        if ($lock) {
            $query->lockForUpdate();
        }

        $numbers = $query->pluck('nomor_pengeluaran');
        $maxSequence = 0;
        $pattern = '/^'.preg_quote($datePrefix, '/').'(?:\d{3})?-(\d+)$/';

        foreach ($numbers as $number) {
            if (preg_match($pattern, (string) $number, $matches) === 1) {
                $maxSequence = max($maxSequence, (int) $matches[1]);
            }
        }

        return $maxSequence + 1;
    }

    private function nomorPengeluaranDatePrefix(UnitBisnis $unit, Carbon $date): string
    {
        return 'OUT-'.$this->abbreviateUnitCode($unit).'-'.$date->format('dmY');
    }

    public function recordPengeluaran(UnitBisnis $unit, User $adminGu, array $validated): Pengeluaran
    {
        $tanggal = Carbon::parse((string) $validated['tanggal_pengeluaran'])->toDateString();
        $status = (string) ($validated['status'] ?? 'posted');
        $shouldPost = $status === 'posted';
        $headerDivisiId = $validated['divisi_peminta_id'] ?? null;
        $headerKategori = (string) ($validated['kategori_penggunaan'] ?? 'belum_diklasifikasikan');

        foreach ($validated['items'] as $index => $item) {
            $this->assertValidPengeluaranDivisi(
                $unit,
                $item['divisi_peminta_id'] ?? $headerDivisiId,
                'Barang pada baris '.($index + 1),
            );
        }

        if ($shouldPost) {
            $this->dailyHppService->assertPeriodOpen($unit->id, $tanggal);
        }

        $attempt = 0;
        while (true) {
            $attempt++;

            try {
                $pengeluaran = DB::transaction(function () use ($unit, $adminGu, $validated, $tanggal, $status, $shouldPost, $headerDivisiId, $headerKategori): Pengeluaran {
                    $this->assertValidPelaksana($unit, $validated['pelaksana_fisik_id'] ?? null);

                    $nomor = $this->reserveNomorPengeluaran($unit, now());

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
                            'divisi_peminta_id' => $item['divisi_peminta_id'] ?? $headerDivisiId,
                            'keterangan_detail' => $item['catatan'] ?? null,
                            'kategori_penggunaan' => $item['kategori_penggunaan'] ?? $headerKategori,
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

                break;
            } catch (UniqueConstraintViolationException $exception) {
                if ($attempt >= 5) {
                    throw $exception;
                }
            }
        }

        if ($shouldPost) {
            $this->invalidateReports((int) $unit->id);
        }

        return $pengeluaran;
    }

    public function postDraftPenerimaan(
        UnitBisnis $unit,
        User $adminGu,
        Penerimaan $penerimaan,
        array $overrideCosts = [],
        bool $confirmZeroCost = false,
    ): Penerimaan {
        $posted = DB::transaction(function () use ($unit, $adminGu, $penerimaan, $overrideCosts, $confirmZeroCost): Penerimaan {
            $locked = Penerimaan::query()
                ->with(['details.barang', 'pengeluaranStore.unitBisnis'])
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

            $isStoreSource = $locked->sumber_penerimaan === 'store';
            $hasConfirmedZeroCost = false;
            $affectedBarangIds = [];

            // Guard HPP Rp 0 khusus penerimaan dari Store
            if ($isStoreSource) {
                foreach ($locked->details as $detail) {
                    $qtyReal = (float) $detail->qty_real;
                    if ($qtyReal <= 0) {
                        continue;
                    }

                    $currentCost = (float) ($detail->cost ?? 0);
                    $overrideCost = array_key_exists($detail->id, $overrideCosts)
                        ? (float) $overrideCosts[$detail->id]
                        : null;

                    if ($currentCost <= 0 && $overrideCost !== null && $overrideCost > 0) {
                        $detail->update([
                            'cost' => $overrideCost,
                            'total_netto' => round($qtyReal * $overrideCost, 4),
                        ]);
                        $detail->refresh();
                    } elseif ($currentCost <= 0) {
                        if (! $confirmZeroCost) {
                            throw new InvalidArgumentException(
                                "Barang '{$detail->barang?->nama}' dari Store memiliki HPP Rp 0. Isi harga acuan yang valid atau centang konfirmasi barang bonus/gratis sebelum Posting."
                            );
                        }
                        $hasConfirmedZeroCost = true;
                    }
                }
            }

            foreach ($locked->details as $detail) {
                if (! ($detail->barang instanceof Barang)) {
                    throw new InvalidArgumentException('Rincian barang pada draft penerimaan tidak valid atau sudah dihapus; dokumen tidak dapat diposting.');
                }

                $qtyReal = (float) $detail->qty_real;
                $cost = (float) ($detail->cost ?? 0);

                if ($qtyReal > 0) {
                    $this->stockLedgerService->recordIncomingReceipt(
                        unit: $unit,
                        barang: $detail->barang,
                        qty: $qtyReal,
                        hargaSatuan: $cost,
                        tanggal: $tanggal,
                        referensiType: Penerimaan::class,
                        referensiId: $locked->id,
                        catatan: "Penerimaan GU ({$locked->nomor_penerimaan})",
                        userId: $adminGu->id,
                        referensiDetailId: $detail->id,
                    );
                    $affectedBarangIds[] = $detail->barang->id;
                }

                // Tindak lanjut qty ditolak / rusak pada kiriman Store
                $qtyReturn = (float) ($detail->qty_return ?? 0);
                if ($isStoreSource && $qtyReturn > 0 && $detail->tindak_lanjut_return === 'retur_store') {
                    $storeUnit = $locked->pengeluaranStore?->unitBisnis;
                    if (! $storeUnit instanceof UnitBisnis) {
                        throw new InvalidArgumentException('Unit Store asal tidak ditemukan untuk memproses retur barang.');
                    }

                    $refNomor = (string) ($locked->pengeluaranStore?->nomor_pengeluaran ?? '-');
                    $alasanSuffix = filled($detail->alasan_return) ? " — {$detail->alasan_return}" : '';

                    $this->stockLedgerService->recordIncomingReceipt(
                        unit: $storeUnit,
                        barang: $detail->barang,
                        qty: $qtyReturn,
                        hargaSatuan: $cost,
                        tanggal: $tanggal,
                        referensiType: Penerimaan::class,
                        referensiId: $locked->id,
                        catatan: "Retur dari {$unit->nama} ({$locked->nomor_penerimaan}) ref. {$refNomor}{$alasanSuffix}",
                        userId: $adminGu->id,
                        referensiDetailId: $detail->id,
                        jenisMutasi: MutasiStok::JENIS_RETUR,
                    );
                }
            }

            $updatePayload = [
                'status' => 'posted',
                'posted_by' => $adminGu->id,
                'posted_at' => now(),
            ];
            if ($hasConfirmedZeroCost) {
                $updatePayload['zero_cost_confirmed_by'] = $adminGu->id;
                $updatePayload['zero_cost_confirmed_at'] = now();
            }

            $locked->update($updatePayload);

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

    /**
     * @return array{received: array<int, float>, returned: array<int, float>, notes: array<int, string>, dispositions: array<int, string>, conditions: array<int, array{kondisi: string, qty_rusak: float, qty_kurang: float, qty_lebih: float}>}
     */
    private function mapStoreReceiptItemsDetailed(Pengeluaran $pengeluaran, array $items): array
    {
        if ($items === []) {
            return [
                'received' => [],
                'returned' => [],
                'notes' => [],
                'dispositions' => [],
                'conditions' => [],
            ];
        }

        $detailsById = $pengeluaran->details->keyBy('id');
        $detailsByBarang = $pengeluaran->details->groupBy('barang_id');
        $received = [];
        $returned = [];
        $notes = [];
        $dispositions = [];
        $conditions = [];

        foreach ($items as $item) {
            if (! array_key_exists('qty_real', $item) || $item['qty_real'] === null || $item['qty_real'] === '') {
                throw new InvalidArgumentException('Setiap item penerimaan Store yang dikirim harus menyertakan qty_real.');
            }

            $qtyReal = (float) $item['qty_real'];
            $qtyReturn = isset($item['qty_return']) && $item['qty_return'] !== ''
                ? max(0.0, (float) $item['qty_return'])
                : 0.0;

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

            if (array_key_exists($detailId, $received)) {
                throw new InvalidArgumentException('Baris pengeluaran Store dikirim lebih dari satu kali pada daftar penerimaan.');
            }

            $received[$detailId] = $qtyReal;
            $returned[$detailId] = $qtyReturn;

            $note = isset($item['catatan']) ? trim((string) $item['catatan']) : '';
            if ($note !== '') {
                $notes[$detailId] = $note;
            }

            if ($qtyReturn > 0) {
                $dispositions[$detailId] = (string) ($item['tindak_lanjut_return'] ?? 'retur_store');
            }

            $conditions[$detailId] = [
                'kondisi' => (string) ($item['kondisi'] ?? 'Baik'),
                'qty_fisik' => isset($item['qty_fisik']) && $item['qty_fisik'] !== '' ? max(0.0, (float) $item['qty_fisik']) : null,
                'qty_rusak' => isset($item['qty_rusak']) && $item['qty_rusak'] !== '' ? max(0.0, (float) $item['qty_rusak']) : 0.0,
                'qty_kurang' => isset($item['qty_kurang']) && $item['qty_kurang'] !== '' ? max(0.0, (float) $item['qty_kurang']) : 0.0,
                'qty_lebih' => isset($item['qty_lebih']) && $item['qty_lebih'] !== '' ? max(0.0, (float) $item['qty_lebih']) : 0.0,
            ];
        }

        return [
            'received' => $received,
            'returned' => $returned,
            'notes' => $notes,
            'dispositions' => $dispositions,
            'conditions' => $conditions,
        ];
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
