<?php

declare(strict_types=1);

namespace App\Services\Inventory;

use App\Models\Barang;
use App\Models\LokasiPenyimpanan;
use App\Models\MutasiStok;
use App\Models\Stok;
use App\Models\UnitBisnis;
use App\Services\Store\StokService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final readonly class StockLedgerService
{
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
                deltaQty: $qty,
                jenisMutasi: MutasiStok::JENIS_STOK_AWAL,
                tanggal: Carbon::parse($tanggalAcuan)->toDateString(),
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
        ?string $catatan = null,
        ?int $userId = null,
    ): Stok {
        $stok = DB::transaction(fn (): Stok => $this->applyMovement(
            unit: $unit,
            barang: $barang,
            deltaQty: abs($qty),
            jenisMutasi: MutasiStok::JENIS_MASUK,
            tanggal: Carbon::parse($tanggal)->toDateString(),
            lokasiId: $lokasiId,
            hargaSatuan: $hargaSatuan > 0 ? $hargaSatuan : null,
            referensiType: $referensiType,
            referensiId: $referensiId,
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
    ): Stok {
        $stok = DB::transaction(fn (): Stok => $this->applyMovement(
            unit: $unit,
            barang: $barang,
            deltaQty: -abs($qty),
            jenisMutasi: $jenisMutasi,
            tanggal: Carbon::parse($tanggal)->toDateString(),
            referensiType: $referensiType,
            referensiId: $referensiId,
            catatan: $catatan ?? 'Pengeluaran / pemindahan barang',
            userId: $userId,
        ));

        StokService::clearWarehouseCache((string) ($barang->scope ?: 'store'), $unit->id);

        return $stok;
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

    public function updateWarehouseParameters(
        UnitBisnis $unit,
        Barang $barang,
        ?int $lokasiId,
        ?float $minimumStok,
        int $userId,
        ?float $hppTerakhir = null,
        string $scope = 'store',
    ): Stok {
        $stok = DB::transaction(function () use ($unit, $barang, $lokasiId, $minimumStok, $userId, $hppTerakhir): Stok {
            $lokasi = $this->resolveActiveLokasi($unit, $lokasiId, 'Lokasi penyimpanan tidak ditemukan pada unit bisnis aktif.');

            $stok = Stok::query()
                ->where('unit_bisnis_id', $unit->id)
                ->where('barang_id', $barang->id)
                ->lockForUpdate()
                ->first();

            $created = false;
            $previousLokasiId = $stok?->lokasi_id;

            if (! $stok instanceof Stok) {
                $created = true;
                $stok = Stok::query()->create([
                    'unit_bisnis_id' => $unit->id,
                    'barang_id' => $barang->id,
                    'lokasi_id' => $lokasiId,
                    'qty' => 0,
                    'minimum_stok' => $minimumStok ?? (float) ($barang->minimum_stok ?? 0),
                    'hpp_terakhir' => $hppTerakhir ?? (float) ($barang->harga_satuan ?? 0),
                    'is_aktif' => true,
                ]);
            } else {
                $stok->update([
                    'lokasi_id' => $lokasiId,
                    'minimum_stok' => $minimumStok ?? $stok->minimum_stok,
                    'hpp_terakhir' => $hppTerakhir ?? $stok->hpp_terakhir,
                ]);
            }

            if ($previousLokasiId !== $lokasiId && (! $created || $lokasiId !== null)) {
                $label = $lokasi instanceof LokasiPenyimpanan ? "{$lokasi->kode} ({$lokasi->nama})" : 'Belum diatur rak';
                MutasiStok::query()->create([
                    'unit_bisnis_id' => $unit->id,
                    'barang_id' => $barang->id,
                    'lokasi_id' => $lokasiId,
                    'tanggal' => now()->toDateString(),
                    'jenis_mutasi' => MutasiStok::JENIS_PINDAH_LOKASI,
                    'referensi_type' => Stok::class,
                    'referensi_id' => $stok->id,
                    'qty_perubahan' => 0,
                    'saldo_sebelum' => $stok->qty,
                    'saldo_sesudah' => $stok->qty,
                    'harga_satuan' => $stok->hpp_terakhir,
                    'keterangan' => "Penyesuaian rak penyimpanan: {$label}",
                    'created_by' => $userId,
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
        ?string $catatan = null,
        ?int $userId = null,
    ): Stok {
        $this->resolveActiveLokasi($unit, $lokasiId, 'Lokasi rak tidak valid atau tidak aktif pada unit bisnis ini.');

        $stok = Stok::query()
            ->where('unit_bisnis_id', $unit->id)
            ->where('barang_id', $barang->id)
            ->lockForUpdate()
            ->first();

        $saldoSebelum = $stok instanceof Stok ? (float) $stok->qty : 0.0;
        $saldoSesudah = max(0.0, round($saldoSebelum + $deltaQty, 3));
        $effectiveMinStok = $this->resolveEffectiveMinimumStok($minimumStok, $stok, $barang);
        $effectiveHarga = $this->resolveEffectiveHarga($hargaSatuan, $stok, $barang);

        if ($stok instanceof Stok) {
            $stok->update([
                'lokasi_id' => $lokasiId ?? $stok->lokasi_id,
                'qty' => $saldoSesudah,
                'minimum_stok' => $effectiveMinStok,
                'hpp_terakhir' => $effectiveHarga,
                'is_aktif' => true,
            ]);
        } else {
            $stok = Stok::query()->create([
                'unit_bisnis_id' => $unit->id,
                'barang_id' => $barang->id,
                'lokasi_id' => $lokasiId,
                'qty' => $saldoSesudah,
                'minimum_stok' => $effectiveMinStok,
                'hpp_terakhir' => $effectiveHarga,
                'is_aktif' => true,
            ]);
        }

        MutasiStok::query()->create([
            'unit_bisnis_id' => $unit->id,
            'barang_id' => $barang->id,
            'lokasi_id' => $stok->lokasi_id,
            'tanggal' => $tanggal,
            'jenis_mutasi' => $jenisMutasi,
            'referensi_type' => $referensiType ?? Stok::class,
            'referensi_id' => $referensiId ?? $stok->id,
            'qty_perubahan' => $deltaQty,
            'saldo_sebelum' => $saldoSebelum,
            'saldo_sesudah' => $saldoSesudah,
            'harga_satuan' => $effectiveHarga,
            'keterangan' => trim((string) $catatan) !== '' ? trim((string) $catatan) : $jenisMutasi,
            'created_by' => $userId,
        ]);

        return $stok->fresh(['lokasi', 'barang']);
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

    private function resolveEffectiveMinimumStok(?float $minimumStok, ?Stok $stok, Barang $barang): float
    {
        if ($minimumStok !== null) {
            return $minimumStok;
        }

        if ($stok instanceof Stok) {
            return (float) $stok->minimum_stok;
        }

        return (float) ($barang->minimum_stok ?? 0);
    }

    private function resolveEffectiveHarga(?float $hargaSatuan, ?Stok $stok, Barang $barang): float
    {
        if ($hargaSatuan !== null) {
            return $hargaSatuan;
        }

        if ($stok instanceof Stok && (float) $stok->hpp_terakhir > 0) {
            return (float) $stok->hpp_terakhir;
        }

        return (float) ($barang->harga_satuan ?? 0);
    }
}
