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
    public function findBarangForUnitInitialStock(int $barangId, UnitBisnis $unit): Barang
    {
        $barang = Barang::query()
            ->whereKey($barangId)
            ->where('is_aktif', true)
            ->firstOrFail();

        $hasActiveAccess = Stok::query()
            ->where('unit_bisnis_id', $unit->id)
            ->where('barang_id', $barang->id)
            ->where('is_aktif', true)
            ->exists();

        if (! $hasActiveAccess) {
            throw ValidationException::withMessages([
                'barang_id' => "Barang '{$barang->nama}' belum terhubung ke {$unit->nama}. Tambahkan akses barang melalui Master Barang atau quick-add terlebih dahulu.",
            ]);
        }

        return $barang;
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

            $existingStok = Stok::query()
                ->where('unit_bisnis_id', $unit->id)
                ->where('barang_id', $barang->id)
                ->lockForUpdate()
                ->first();
            $hasPostedMovement = MutasiStok::query()
                ->where('unit_bisnis_id', $unit->id)
                ->where('barang_id', $barang->id)
                ->where('status', 'posted')
                ->where('jenis_mutasi', '!=', MutasiStok::JENIS_STOK_AWAL)
                ->where('qty_perubahan', '!=', 0)
                ->exists();

            if (($existingStok instanceof Stok && (float) $existingStok->qty > 0) || $hasPostedMovement) {
                throw ValidationException::withMessages([
                    'barang_id' => "Saldo atau riwayat mutasi '{$barang->nama}' di {$unit->nama} sudah ada. Stok awal hanya dapat dicatat sebelum transaksi berjalan.",
                ]);
            }

            if ($existingStok instanceof Stok) {
                $existingStok->update(['nilai_persediaan' => 0]);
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
                hargaSatuan: $hargaAwal,
                minimumStok: $minimumStok,
                catatan: $resolvedNote,
                userId: $userId,
            );
        });

        StokService::clearWarehouseCache($this->resolveUnitCacheScope($unit), $unit->id);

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
        ?int $referensiDetailId = null,
        string $jenisMutasi = MutasiStok::JENIS_MASUK,
    ): Stok {
        $this->assertMasterDataComplete($barang);

        $stok = DB::transaction(fn (): Stok => $this->applyMovement(
            unit: $unit,
            barang: $barang,
            deltaQty: abs($qty),
            jenisMutasi: $jenisMutasi,
            tanggal: Carbon::parse($tanggal)->toDateString(),
            lokasiId: $lokasiId,
            hargaSatuan: $hargaSatuan > 0 ? $hargaSatuan : null,
            referensiType: $referensiType,
            referensiId: $referensiId,
            referensiDetailId: $referensiDetailId,
            catatan: $catatan ?? 'Penerimaan barang',
            userId: $userId,
        ));

        StokService::clearWarehouseCache($this->resolveUnitCacheScope($unit), $unit->id);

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
        ?int $referensiDetailId = null,
    ): Stok {
        $this->assertMasterDataComplete($barang);

        $stok = DB::transaction(fn (): Stok => $this->applyMovement(
            unit: $unit,
            barang: $barang,
            deltaQty: -abs($qty),
            jenisMutasi: $jenisMutasi,
            tanggal: Carbon::parse($tanggal)->toDateString(),
            referensiType: $referensiType,
            referensiId: $referensiId,
            referensiDetailId: $referensiDetailId,
            catatan: $catatan ?? 'Pengeluaran / pemindahan barang',
            userId: $userId,
        ));

        StokService::clearWarehouseCache($this->resolveUnitCacheScope($unit), $unit->id);

        return $stok;
    }

    private function assertMasterDataComplete(Barang $barang): void
    {
        if (! $barang->needsMasterCompletion()) {
            return;
        }

        throw ValidationException::withMessages([
            'items' => "Barang '{$barang->nama}' ({$barang->kode}) belum memiliki Kategori dan/atau Satuan asli. Lengkapi terlebih dahulu di Master Barang sebelum melakukan transaksi.",
        ]);
    }

    public function recordAdjustment(
        UnitBisnis $unit,
        Barang $barang,
        float $deltaQty,
        string $jenisMutasi,
        Carbon|string $tanggal,
        ?string $referensiType = null,
        ?int $referensiId = null,
        ?int $referensiDetailId = null,
        ?string $catatan = null,
        ?int $userId = null,
        ?int $lokasiId = null,
        ?float $hargaSatuan = null,
        ?int $reversalOfId = null,
    ): Stok {
        $stok = DB::transaction(fn (): Stok => $this->applyMovement(
            unit: $unit,
            barang: $barang,
            deltaQty: $deltaQty,
            jenisMutasi: $jenisMutasi,
            tanggal: Carbon::parse($tanggal)->toDateString(),
            lokasiId: $lokasiId,
            hargaSatuan: $hargaSatuan,
            referensiType: $referensiType,
            referensiId: $referensiId,
            referensiDetailId: $referensiDetailId,
            reversalOfId: $reversalOfId,
            catatan: $catatan ?? 'Penyesuaian stok',
            userId: $userId,
        ));

        StokService::clearWarehouseCache($this->resolveUnitCacheScope($unit), $unit->id);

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

            if ($stok instanceof Stok && ! $stok->is_aktif) {
                throw ValidationException::withMessages([
                    'barang_id' => "Akses barang '{$barang->nama}' di {$unit->nama} sedang nonaktif. Aktifkan kembali akses unit sebelum mengubah parameter stok.",
                ]);
            }

            $created = false;
            $previousLokasiId = $stok?->lokasi_id;

            if (! $stok instanceof Stok) {
                $created = true;
                $resolvedHpp = $hppTerakhir ?? 0.0;
                $stok = Stok::query()->create([
                    'unit_bisnis_id' => $unit->id,
                    'barang_id' => $barang->id,
                    'lokasi_id' => $lokasiId,
                    'qty' => 0,
                    'nilai_persediaan' => 0,
                    'minimum_stok' => $minimumStok ?? (float) ($barang->minimum_stok ?? 0),
                    'hpp_terakhir' => $resolvedHpp,
                    'is_aktif' => true,
                ]);
            } else {
                $resolvedHpp = $hppTerakhir ?? (float) $stok->hpp_terakhir;
                $nilaiPersediaan = $hppTerakhir !== null
                    ? round((float) $stok->qty * $resolvedHpp, 4)
                    : (float) ($stok->nilai_persediaan ?? 0);

                $stok->update([
                    'lokasi_id' => $lokasiId,
                    'minimum_stok' => $minimumStok ?? $stok->minimum_stok,
                    'hpp_terakhir' => $resolvedHpp,
                    'nilai_persediaan' => $nilaiPersediaan,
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
                    'arah' => 'penyesuaian',
                    'referensi_type' => Stok::class,
                    'referensi_id' => $stok->id,
                    'qty_perubahan' => 0,
                    'saldo_sebelum' => $stok->qty,
                    'saldo_sesudah' => $stok->qty,
                    'harga_satuan' => $stok->hpp_terakhir,
                    'nilai_mutasi' => 0,
                    'saldo_nilai_setelah' => $stok->nilai_persediaan ?? 0,
                    'keterangan' => "Penyesuaian rak penyimpanan: {$label}",
                    'created_by' => $userId,
                    'posted_at' => now(),
                    'status' => 'posted',
                ]);
            }

            return $stok;
        });

        StokService::clearWarehouseCache($this->resolveUnitCacheScope($unit), $unit->id);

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
        ?int $referensiDetailId = null,
        ?int $reversalOfId = null,
    ): Stok {
        $this->resolveActiveLokasi($unit, $lokasiId, 'Lokasi rak tidak valid atau tidak aktif pada unit bisnis ini.');

        $stok = Stok::query()
            ->where('unit_bisnis_id', $unit->id)
            ->where('barang_id', $barang->id)
            ->lockForUpdate()
            ->first();

        if ($stok instanceof Stok && ! $stok->is_aktif) {
            throw ValidationException::withMessages([
                'barang_id' => "Akses barang '{$barang->nama}' di {$unit->nama} sedang nonaktif. Aktifkan kembali akses unit sebelum mencatat transaksi.",
            ]);
        }

        $saldoSebelum = $stok instanceof Stok ? (float) $stok->qty : 0.0;
        $rawSaldoSesudah = round($saldoSebelum + $deltaQty, 4);

        if ($deltaQty < 0 && $rawSaldoSesudah < 0) {
            throw ValidationException::withMessages([
                'qty' => "Stok '{$barang->nama}' di {$unit->nama} tidak mencukupi (tersedia {$saldoSebelum}, diminta ".abs($deltaQty).').',
            ]);
        }

        $saldoSesudah = max(0.0, $rawSaldoSesudah);
        $effectiveMinStok = $this->resolveEffectiveMinimumStok($minimumStok, $stok, $barang);
        $effectiveHarga = $this->resolveEffectiveHarga($hargaSatuan, $stok, $barang);
        $nilaiSebelum = $stok instanceof Stok ? (float) $stok->nilai_persediaan : 0.0;
        $nilaiMutasi = round($deltaQty * $effectiveHarga, 4);
        $nilaiSesudah = max(0.0, round($nilaiSebelum + $nilaiMutasi, 4));
        $hppBaru = $deltaQty > 0 && $saldoSesudah > 0
            ? round($nilaiSesudah / $saldoSesudah, 6)
            : $effectiveHarga;

        if ($stok instanceof Stok) {
            $stok->update([
                'lokasi_id' => $lokasiId ?? $stok->lokasi_id,
                'qty' => $saldoSesudah,
                'nilai_persediaan' => $nilaiSesudah,
                'minimum_stok' => $effectiveMinStok,
                'hpp_terakhir' => $hppBaru,
            ]);
        } else {
            $stok = Stok::query()->create([
                'unit_bisnis_id' => $unit->id,
                'barang_id' => $barang->id,
                'lokasi_id' => $lokasiId,
                'qty' => $saldoSesudah,
                'nilai_persediaan' => $nilaiSesudah,
                'minimum_stok' => $effectiveMinStok,
                'hpp_terakhir' => $hppBaru,
                'is_aktif' => true,
            ]);
        }

        $arah = match (true) {
            $jenisMutasi === MutasiStok::JENIS_OPNAME || $jenisMutasi === MutasiStok::JENIS_PINDAH_LOKASI => 'penyesuaian',
            $deltaQty < 0 => 'keluar',
            default => 'masuk',
        };

        MutasiStok::query()->create([
            'unit_bisnis_id' => $unit->id,
            'barang_id' => $barang->id,
            'lokasi_id' => $stok->lokasi_id,
            'tanggal' => $tanggal,
            'jenis_mutasi' => $jenisMutasi,
            'arah' => $arah,
            'referensi_type' => $referensiType ?? Stok::class,
            'referensi_id' => $referensiId ?? $stok->id,
            'referensi_detail_id' => $referensiDetailId,
            'reversal_of_id' => $reversalOfId,
            'qty_perubahan' => $deltaQty,
            'saldo_sebelum' => $saldoSebelum,
            'saldo_sesudah' => $saldoSesudah,
            'harga_satuan' => $effectiveHarga,
            'nilai_mutasi' => $nilaiMutasi,
            'saldo_nilai_setelah' => $nilaiSesudah,
            'keterangan' => trim((string) $catatan) !== '' ? trim((string) $catatan) : $jenisMutasi,
            'created_by' => $userId,
            'posted_at' => now(),
            'status' => 'posted',
        ]);

        return $stok->fresh(['lokasi', 'barang']);
    }

    private function resolveUnitCacheScope(UnitBisnis $unit): string
    {
        return str_contains(strtolower((string) $unit->nama), 'store') ? 'store' : 'unit_bisnis';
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

        return 0.0;
    }
}
