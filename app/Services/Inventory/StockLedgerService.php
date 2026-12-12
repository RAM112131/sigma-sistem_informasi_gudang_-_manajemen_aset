<?php

declare(strict_types=1);

namespace App\Services\Inventory;

use App\Models\Barang;
use App\Models\HppHistory;
use App\Models\LokasiPenyimpanan;
use App\Models\MutasiStok;
use App\Models\Stok;
use App\Models\UnitBisnis;
use App\Services\Store\StokService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Single posting engine for the stock ledger (PRD §6).
 *
 * Responsibilities:
 * - keep `stoks` as the balance cache per unit + barang + lokasi
 * - append immutable `mutasi_stoks` rows with quantity and value
 * - recalculate moving weighted average and snapshot it in `hpp_histories`
 * - reject negative stock unless explicitly allowed
 *
 * Every caller (Store or Gudang Umum) must go through this service; nothing
 * else may update `stoks` or insert `mutasi_stoks`.
 */
final readonly class StockLedgerService
{
    private const int QTY_SCALE = 4;

    private const int VALUE_SCALE = 4;

    private const int HPP_SCALE = 6;

    public function findScopedBarang(int $barangId, string $scope): Barang
    {
        return Barang::query()
            ->whereKey($barangId)
            ->where('scope', $scope)
            ->firstOrFail();
    }

    public function recordInitialStock(
        UnitBisnis $unit,
        Barang $barang,
        float $qty,
        float $hargaAwal,
        string $tanggalAcuan,
        ?int $lokasiId = null,
        ?float $minimumStok = null,
        ?string $catatan = null,
        ?int $userId = null,
        string $sumber = 'manual',
    ): Stok {
        $stok = DB::transaction(function () use (
            $unit,
            $barang,
            $qty,
            $hargaAwal,
            $tanggalAcuan,
            $lokasiId,
            $minimumStok,
            $catatan,
            $userId,
            $sumber,
        ): Stok {
            $alreadyRecorded = MutasiStok::query()
                ->where('unit_bisnis_id', $unit->id)
                ->where('barang_id', $barang->id)
                ->where('jenis_mutasi', MutasiStok::JENIS_STOK_AWAL)
                ->exists();

            if ($alreadyRecorded) {
                throw ValidationException::withMessages([
                    'barang_id' => "Stok awal untuk barang '{$barang->nama}' di {$unit->nama} sudah pernah dicatat.",
                ]);
            }

            $notePrefix = $sumber === 'import' ? '[Import] ' : '';
            $resolvedNote = $notePrefix.(trim((string) $catatan) !== '' ? trim((string) $catatan) : 'Stok awal');

            return $this->applyMovement(
                unit: $unit,
                barang: $barang,
                deltaQty: abs($qty),
                jenisMutasi: MutasiStok::JENIS_STOK_AWAL,
                tanggal: $tanggalAcuan,
                lokasiId: $lokasiId,
                hargaSatuan: $hargaAwal > 0 ? $hargaAwal : null,
                minimumStok: $minimumStok,
                catatan: $resolvedNote,
                userId: $userId,
            );
        });

        StokService::clearWarehouseCache((string) ($barang->scope ?: 'store'), $unit->id);

        return $stok;
    }

    public function recordIncomingReceipt(
        UnitBisnis $unit,
        Barang $barang,
        float $qty,
        float $hargaSatuan,
        Carbon|string $tanggal,
        ?int $lokasiId = null,
        ?string $referensiType = null,
        ?int $referensiId = null,
        ?int $sumberDetailId = null,
        ?string $catatan = null,
        ?int $userId = null,
        ?string $jenisMutasi = null,
    ): Stok {
        $stok = DB::transaction(fn (): Stok => $this->applyMovement(
            unit: $unit,
            barang: $barang,
            deltaQty: abs($qty),
            jenisMutasi: $jenisMutasi ?? MutasiStok::JENIS_MASUK,
            tanggal: Carbon::parse($tanggal)->toDateString(),
            lokasiId: $lokasiId,
            hargaSatuan: $hargaSatuan > 0 ? $hargaSatuan : null,
            referensiType: $referensiType,
            referensiId: $referensiId,
            sumberDetailId: $sumberDetailId,
            catatan: $catatan ?? 'Penerimaan barang',
            userId: $userId,
        ));

        StokService::clearWarehouseCache((string) ($barang->scope ?: 'store'), $unit->id);

        return $stok;
    }

    public function recordOutgoingStock(
        UnitBisnis $unit,
        Barang $barang,
        float $qty,
        string $jenisMutasi,
        Carbon|string $tanggal,
        ?string $referensiType = null,
        ?int $referensiId = null,
        ?string $catatan = null,
        ?int $userId = null,
        ?int $lokasiId = null,
        ?bool $allowNegative = null,
        ?int $sumberDetailId = null,
    ): Stok {
        $stok = DB::transaction(fn (): Stok => $this->applyMovement(
            unit: $unit,
            barang: $barang,
            deltaQty: -abs($qty),
            jenisMutasi: $jenisMutasi,
            tanggal: Carbon::parse($tanggal)->toDateString(),
            lokasiId: $lokasiId,
            referensiType: $referensiType,
            referensiId: $referensiId,
            sumberDetailId: $sumberDetailId,
            catatan: $catatan ?? 'Pengeluaran / pemindahan barang',
            userId: $userId,
            allowNegative: $allowNegative ?? false,
        ));

        StokService::clearWarehouseCache((string) ($barang->scope ?: 'store'), $unit->id);

        return $stok;
    }

    public function recordReturn(
        UnitBisnis $unit,
        Barang $barang,
        float $qty,
        float $hargaSatuan,
        Carbon|string $tanggal,
        ?int $lokasiId = null,
        ?string $referensiType = null,
        ?int $referensiId = null,
        ?string $catatan = null,
        ?int $userId = null,
    ): Stok {
        $stok = DB::transaction(fn (): Stok => $this->applyMovement(
            unit: $unit,
            barang: $barang,
            deltaQty: abs($qty),
            jenisMutasi: MutasiStok::JENIS_RETUR,
            tanggal: Carbon::parse($tanggal)->toDateString(),
            lokasiId: $lokasiId,
            hargaSatuan: $hargaSatuan > 0 ? $hargaSatuan : null,
            referensiType: $referensiType,
            referensiId: $referensiId,
            catatan: $catatan ?? 'Pengembalian barang',
            userId: $userId,
        ));

        StokService::clearWarehouseCache((string) ($barang->scope ?: 'store'), $unit->id);

        return $stok;
    }

    /**
     * Post a signed stock correction (opname, reconciliation adjustment).
     */
    public function recordAdjustment(
        UnitBisnis $unit,
        Barang $barang,
        float $deltaQty,
        float $hargaSatuan,
        Carbon|string $tanggal,
        ?int $lokasiId = null,
        ?string $referensiType = null,
        ?int $referensiId = null,
        ?int $sumberDetailId = null,
        ?string $catatan = null,
        ?int $userId = null,
    ): Stok {
        $stok = DB::transaction(fn (): Stok => $this->applyMovement(
            unit: $unit,
            barang: $barang,
            deltaQty: $deltaQty,
            jenisMutasi: MutasiStok::JENIS_OPNAME,
            tanggal: Carbon::parse($tanggal)->toDateString(),
            lokasiId: $lokasiId,
            hargaSatuan: $deltaQty > 0 && $hargaSatuan > 0 ? $hargaSatuan : null,
            referensiType: $referensiType,
            referensiId: $referensiId,
            sumberDetailId: $sumberDetailId,
            catatan: $catatan ?? 'Penyesuaian stok',
            userId: $userId,
            allowNegative: true,
        ));

        StokService::clearWarehouseCache((string) ($barang->scope ?: 'store'), $unit->id);

        return $stok;
    }

    /**
     * Reverse a posted movement instead of deleting it (PRD §10.4).
     */
    public function reverseMovement(MutasiStok $mutasi, ?int $userId = null, ?string $alasan = null): MutasiStok
    {
        if ($mutasi->status === MutasiStok::STATUS_REVERSED) {
            throw ValidationException::withMessages([
                'mutasi' => 'Mutasi ini sudah pernah dibalik.',
            ]);
        }

        $unit = $mutasi->unitBisnis;
        $barang = $mutasi->barang;
        $lokasi = $mutasi->lokasi;

        if (! $unit instanceof UnitBisnis || ! $barang instanceof Barang) {
            throw ValidationException::withMessages([
                'mutasi' => 'Mutasi tidak memiliki unit atau barang yang valid.',
            ]);
        }

        return DB::transaction(function () use ($mutasi, $unit, $barang, $lokasi, $userId, $alasan): MutasiStok {
            $qty = (float) $mutasi->qty_perubahan;

            $this->applyMovement(
                unit: $unit,
                barang: $barang,
                deltaQty: -$qty,
                jenisMutasi: MutasiStok::JENIS_REVERSAL,
                tanggal: now()->toDateString(),
                lokasiId: $lokasi?->id,
                hargaSatuan: (float) $mutasi->harga_satuan > 0 ? (float) $mutasi->harga_satuan : null,
                referensiType: $mutasi->referensi_type,
                referensiId: $mutasi->referensi_id,
                sumberDetailId: $mutasi->sumber_detail_id,
                catatan: $alasan ?? "Reversal mutasi #{$mutasi->id}",
                userId: $userId,
                allowNegative: true,
            );

            $mutasi->update(['status' => MutasiStok::STATUS_REVERSED]);

            return $mutasi->fresh();
        });
    }

    public function updateStoreLocationAndMinimum(
        UnitBisnis $unit,
        Barang $barang,
        ?int $lokasiId,
        ?float $minimumStok,
        int $userId,
        ?float $hppTerakhir = null,
    ): Stok {
        return $this->updateWarehouseParameters(
            unit: $unit,
            barang: $barang,
            lokasiId: $lokasiId,
            minimumStok: $minimumStok,
            userId: $userId,
            hppTerakhir: $hppTerakhir,
            scope: 'store',
        );
    }

    /**
     * Update the bin / thresholds of an item.
     *
     * Moving an item to another bin is a real stock transfer: quantity and
     * value move between two balance rows and both sides are journaled.
     */
    public function updateWarehouseParameters(
        UnitBisnis $unit,
        Barang $barang,
        ?int $lokasiId,
        ?float $minimumStok,
        int $userId,
        ?float $hppTerakhir = null,
        string $scope = 'store',
    ): Stok {
        $stok = DB::transaction(function () use (
            $unit,
            $barang,
            $lokasiId,
            $minimumStok,
            $userId,
            $hppTerakhir,
        ): Stok {
            $targetLokasi = $this->resolveActiveLokasi($unit, $lokasiId, 'Lokasi penyimpanan tidak ditemukan pada unit bisnis aktif.');
            $targetLokasiId = $targetLokasi?->id ?? LokasiPenyimpanan::defaultForUnit($unit->id)->id;

            $current = Stok::query()
                ->where('unit_bisnis_id', $unit->id)
                ->where('barang_id', $barang->id)
                ->orderByDesc('qty')
                ->orderBy('id')
                ->lockForUpdate()
                ->first();

            if ($current instanceof Stok && (int) $current->lokasi_id !== $targetLokasiId) {
                $movedQty = (float) $current->qty;
                $movedValue = (float) $current->nilai_persediaan;
                $hpp = (float) $current->hpp_berjalan;

                $target = $this->lockBalanceRow($unit, $barang, $targetLokasiId);
                $targetQty = ($target instanceof Stok ? (float) $target->qty : 0.0) + $movedQty;
                $targetValue = ($target instanceof Stok ? (float) $target->nilai_persediaan : 0.0) + $movedValue;

                $this->persistBalance($unit, $barang, $targetLokasiId, $target, $targetQty, $targetValue, $hpp, [
                    'minimum_stok' => $minimumStok ?? ($target?->minimum_stok ?? $current->minimum_stok),
                    'hpp_fallback' => $hppTerakhir,
                ]);

                $this->persistBalance($unit, $barang, (int) $current->lokasi_id, $current, 0.0, 0.0, $hpp, [
                    'minimum_stok' => $current->minimum_stok,
                ]);

                $this->writeLocationTransferMutations(
                    unit: $unit,
                    barang: $barang,
                    fromLokasiId: (int) $current->lokasi_id,
                    toLokasiId: $targetLokasiId,
                    qty: $movedQty,
                    value: $movedValue,
                    hpp: $hpp,
                    userId: $userId,
                );

                $stok = $this->lockBalanceRow($unit, $barang, $targetLokasiId);
            } elseif ($current instanceof Stok) {
                $current->update([
                    'minimum_stok' => $minimumStok ?? $current->minimum_stok,
                    'hpp_terakhir' => $hppTerakhir ?? $current->hpp_terakhir,
                ]);

                $stok = $current;
            } else {
                $stok = Stok::query()->create([
                    'unit_bisnis_id' => $unit->id,
                    'barang_id' => $barang->id,
                    'lokasi_id' => $targetLokasiId,
                    'qty' => 0,
                    'nilai_persediaan' => 0,
                    'hpp_berjalan' => $hppTerakhir ?? (float) ($barang->harga_satuan ?? 0),
                    'hpp_terakhir' => $hppTerakhir ?? (float) ($barang->harga_satuan ?? 0),
                    'minimum_stok' => $minimumStok ?? (float) ($barang->minimum_stok ?? 0),
                    'is_aktif' => true,
                    'status' => 'aktif',
                ]);
            }

            return $stok;
        });

        StokService::clearWarehouseCache($scope, $unit->id);

        return $stok;
    }

    private function applyMovement(
        UnitBisnis $unit,
        Barang $barang,
        float $deltaQty,
        string $jenisMutasi,
        string $tanggal,
        ?int $lokasiId = null,
        ?float $hargaSatuan = null,
        ?float $minimumStok = null,
        ?string $referensiType = null,
        ?int $referensiId = null,
        ?int $sumberDetailId = null,
        ?string $catatan = null,
        ?int $userId = null,
        bool $allowNegative = false,
    ): Stok {
        $deltaQty = round($deltaQty, self::QTY_SCALE);

        if ($deltaQty === 0.0) {
            throw ValidationException::withMessages([
                'qty' => 'Jumlah mutasi stok tidak boleh nol.',
            ]);
        }

        $this->adoptUnassignedBalances($unit, $barang);

        $lokasi = $this->resolveActiveLokasi($unit, $lokasiId, 'Lokasi rak tidak valid atau tidak aktif pada unit bisnis ini.');
        $resolvedLokasiId = $lokasi?->id ?? $this->resolveMovementLocationId($unit, $barang, $deltaQty, $lokasiId);

        $stok = $this->lockBalanceRow($unit, $barang, $resolvedLokasiId);

        $qtySebelum = $stok instanceof Stok ? round((float) $stok->qty, self::QTY_SCALE) : 0.0;
        $nilaiSebelum = $stok instanceof Stok ? round((float) $stok->nilai_persediaan, self::VALUE_SCALE) : 0.0;
        $hppSebelum = $stok instanceof Stok && (float) $stok->hpp_berjalan > 0
            ? round((float) $stok->hpp_berjalan, self::HPP_SCALE)
            : $this->fallbackHpp($barang, $hargaSatuan);

        if ($deltaQty < 0 && ! $allowNegative && $qtySebelum + $deltaQty < 0) {
            throw ValidationException::withMessages([
                'qty' => sprintf(
                    "Stok '%s' di %s tidak cukup: tersedia %s, diminta %s.",
                    $barang->nama,
                    $unit->nama,
                    $this->formatQty($qtySebelum),
                    $this->formatQty(abs($deltaQty)),
                ),
            ]);
        }

        $qtySesudah = round(max(0.0, $qtySebelum + $deltaQty), self::QTY_SCALE);
        $nilaiMasuk = 0.0;
        $nilaiMutasi = 0.0;
        $hppSesudah = $hppSebelum;

        if ($deltaQty > 0) {
            $hargaMasuk = $hargaSatuan !== null && $hargaSatuan > 0
                ? round($hargaSatuan, self::HPP_SCALE)
                : $hppSebelum;

            $nilaiMasuk = round($deltaQty * $hargaMasuk, self::VALUE_SCALE);
            $nilaiMutasi = $nilaiMasuk;
            $nilaiSesudah = round($nilaiSebelum + $nilaiMasuk, self::VALUE_SCALE);
            $hppSesudah = $qtySesudah > 0
                ? round($nilaiSesudah / $qtySesudah, self::HPP_SCALE)
                : $hargaMasuk;
        } else {
            $nilaiKeluar = round(abs($deltaQty) * $hppSebelum, self::VALUE_SCALE);
            $nilaiMutasi = $nilaiKeluar;
            $nilaiSesudah = round(max(0.0, $nilaiSebelum - $nilaiKeluar), self::VALUE_SCALE);

            if ($qtySesudah === 0.0) {
                $nilaiSesudah = 0.0;
            }
        }

        $stok = $this->persistBalance($unit, $barang, $resolvedLokasiId, $stok, $qtySesudah, $nilaiSesudah, $hppSesudah, [
            'minimum_stok' => $minimumStok,
            'hpp_fallback' => $hargaSatuan,
        ]);

        $arah = $deltaQty > 0
            ? MutasiStok::ARAH_MASUK
            : MutasiStok::ARAH_KELUAR;

        $mutasi = MutasiStok::query()->create([
            'unit_bisnis_id' => $unit->id,
            'barang_id' => $barang->id,
            'lokasi_id' => $resolvedLokasiId,
            'tanggal' => $tanggal,
            'jenis_mutasi' => $jenisMutasi,
            'arah' => $arah,
            'referensi_type' => $referensiType ?? Stok::class,
            'referensi_id' => $referensiId ?? $stok->id,
            'sumber_detail_id' => $sumberDetailId,
            'qty_perubahan' => $deltaQty,
            'nilai_mutasi' => $nilaiMutasi,
            'saldo_sebelum' => $qtySebelum,
            'saldo_sesudah' => $qtySesudah,
            'saldo_nilai_setelah' => $nilaiSesudah,
            'harga_satuan' => $hppSesudah,
            'keterangan' => trim((string) $catatan) !== '' ? trim((string) $catatan) : $jenisMutasi,
            'status' => MutasiStok::STATUS_POSTED,
            'posted_at' => now(),
            'created_by' => $userId,
        ]);

        if ($deltaQty > 0) {
            HppHistory::query()->create([
                'unit_bisnis_id' => $unit->id,
                'barang_id' => $barang->id,
                'mutasi_stok_id' => $mutasi->id,
                'tanggal_efektif' => Carbon::parse($tanggal)->startOfDay(),
                'qty_sebelum' => $qtySebelum,
                'nilai_sebelum' => $nilaiSebelum,
                'qty_masuk' => $deltaQty,
                'nilai_masuk' => $nilaiMasuk,
                'hpp_sebelum' => $hppSebelum,
                'hpp_sesudah' => $hppSesudah,
                'qty_sesudah' => $qtySesudah,
                'nilai_sesudah' => $nilaiSesudah,
            ]);
        }

        return $stok->fresh(['lokasi', 'barang']);
    }

    /**
     * @param  array{minimum_stok?: ?float, hpp_fallback?: ?float}  $options
     */
    private function persistBalance(
        UnitBisnis $unit,
        Barang $barang,
        int $lokasiId,
        ?Stok $stok,
        float $qty,
        float $nilai,
        float $hpp,
        array $options = [],
    ): Stok {
        $attributes = [
            'qty' => $qty,
            'nilai_persediaan' => $nilai,
            'hpp_berjalan' => $hpp,
            'hpp_terakhir' => $hpp,
            'is_aktif' => true,
            'status' => 'aktif',
        ];

        if (array_key_exists('minimum_stok', $options) && $options['minimum_stok'] !== null) {
            $attributes['minimum_stok'] = $options['minimum_stok'];
        }

        if ($stok instanceof Stok) {
            $stok->update($attributes);

            return $stok;
        }

        return Stok::query()->create([
            'unit_bisnis_id' => $unit->id,
            'barang_id' => $barang->id,
            'lokasi_id' => $lokasiId,
            'minimum_stok' => $options['minimum_stok'] ?? (float) ($barang->minimum_stok ?? 0),
            ...$attributes,
        ]);
    }

    private function lockBalanceRow(UnitBisnis $unit, Barang $barang, int $lokasiId): ?Stok
    {
        return Stok::query()
            ->where('unit_bisnis_id', $unit->id)
            ->where('barang_id', $barang->id)
            ->where('lokasi_id', $lokasiId)
            ->lockForUpdate()
            ->first();
    }

    /**
     * Outgoing movements without an explicit bin consume the fullest bin first
     * so legacy callers keep working while balances become per bin.
     */
    private function resolveMovementLocationId(UnitBisnis $unit, Barang $barang, float $deltaQty, ?int $requestedLokasiId): int
    {
        if ($requestedLokasiId !== null) {
            return $requestedLokasiId;
        }

        if ($deltaQty < 0) {
            $candidate = Stok::query()
                ->where('unit_bisnis_id', $unit->id)
                ->where('barang_id', $barang->id)
                ->whereNotNull('lokasi_id')
                ->where('qty', '>', 0)
                ->orderByDesc('qty')
                ->orderBy('id')
                ->first(['lokasi_id']);

            if ($candidate instanceof Stok) {
                return (int) $candidate->lokasi_id;
            }
        }

        return LokasiPenyimpanan::defaultForUnit($unit->id)->id;
    }

    /**
     * Fold legacy rows without a bin into the unit's default bin so the
     * per-location balance key stays consistent.
     */
    private function adoptUnassignedBalances(UnitBisnis $unit, Barang $barang): void
    {
        $rows = Stok::query()
            ->where('unit_bisnis_id', $unit->id)
            ->where('barang_id', $barang->id)
            ->whereNull('lokasi_id')
            ->where('qty', '<>', 0)
            ->lockForUpdate()
            ->get();

        if ($rows->isEmpty()) {
            return;
        }

        $defaultLokasiId = LokasiPenyimpanan::defaultForUnit($unit->id)->id;

        foreach ($rows as $row) {
            $target = $this->lockBalanceRow($unit, $barang, $defaultLokasiId);
            $targetQty = round(($target instanceof Stok ? (float) $target->qty : 0.0) + (float) $row->qty, self::QTY_SCALE);
            $targetValue = round(($target instanceof Stok ? (float) $target->nilai_persediaan : 0.0) + (float) $row->nilai_persediaan, self::VALUE_SCALE);
            $hpp = $targetQty > 0 && $targetValue > 0
                ? round($targetValue / $targetQty, self::HPP_SCALE)
                : max((float) $row->hpp_berjalan, (float) ($target?->hpp_berjalan ?? 0));

            $this->persistBalance($unit, $barang, $defaultLokasiId, $target, $targetQty, $targetValue, $hpp, [
                'minimum_stok' => $target?->minimum_stok ?? $row->minimum_stok,
            ]);

            $this->persistBalance($unit, $barang, 0, $row, 0.0, 0.0, $hpp, [
                'minimum_stok' => $row->minimum_stok,
            ]);

            $row->update(['lokasi_id' => null, 'status' => 'digabung']);
        }
    }

    private function writeLocationTransferMutations(
        UnitBisnis $unit,
        Barang $barang,
        int $fromLokasiId,
        int $toLokasiId,
        float $qty,
        float $value,
        float $hpp,
        int $userId,
    ): void {
        if ($qty <= 0) {
            return;
        }

        $timestamp = now();

        foreach ([
            [$fromLokasiId, -$qty, MutasiStok::ARAH_KELUAR],
            [$toLokasiId, $qty, MutasiStok::ARAH_MASUK],
        ] as [$lokasiId, $signedQty, $arah]) {
            MutasiStok::query()->create([
                'unit_bisnis_id' => $unit->id,
                'barang_id' => $barang->id,
                'lokasi_id' => $lokasiId,
                'tanggal' => $timestamp->toDateString(),
                'jenis_mutasi' => MutasiStok::JENIS_PINDAH_LOKASI,
                'arah' => $arah,
                'referensi_type' => Stok::class,
                'referensi_id' => null,
                'qty_perubahan' => $signedQty,
                'nilai_mutasi' => $value,
                'saldo_sebelum' => null,
                'saldo_sesudah' => null,
                'saldo_nilai_setelah' => null,
                'harga_satuan' => $hpp,
                'keterangan' => 'Pindah rak penyimpanan',
                'status' => MutasiStok::STATUS_POSTED,
                'posted_at' => $timestamp,
                'created_by' => $userId,
            ]);
        }
    }

    private function resolveActiveLokasi(UnitBisnis $unit, ?int $lokasiId, string $errorMessage): ?LokasiPenyimpanan
    {
        if ($lokasiId === null) {
            return null;
        }

        $lokasi = LokasiPenyimpanan::query()
            ->whereKey($lokasiId)
            ->where('unit_bisnis_id', $unit->id)
            ->where('is_aktif', true)
            ->first();

        if (! $lokasi instanceof LokasiPenyimpanan) {
            throw ValidationException::withMessages([
                'lokasi_id' => $errorMessage,
            ]);
        }

        return $lokasi;
    }

    private function fallbackHpp(Barang $barang, ?float $hargaSatuan): float
    {
        if ($hargaSatuan !== null && $hargaSatuan > 0) {
            return round($hargaSatuan, self::HPP_SCALE);
        }

        return round((float) ($barang->harga_satuan ?? 0), self::HPP_SCALE);
    }

    private function formatQty(float $qty): string
    {
        return rtrim(rtrim(number_format($qty, self::QTY_SCALE, ',', '.'), '0'), ',');
    }
}
