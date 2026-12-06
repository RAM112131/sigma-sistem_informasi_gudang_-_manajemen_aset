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

            if ($lokasiId !== null) {
                $validLokasi = LokasiPenyimpanan::query()
                    ->whereKey($lokasiId)
                    ->where('unit_bisnis_id', $unit->id)
                    ->where('is_aktif', true)
                    ->exists();

                if (! $validLokasi) {
                    throw ValidationException::withMessages([
                        'lokasi_id' => 'Lokasi rak tidak valid atau tidak aktif pada unit bisnis ini.',
                    ]);
                }
            }

            $stok = Stok::query()
                ->where('unit_bisnis_id', $unit->id)
                ->where('barang_id', $barang->id)
                ->lockForUpdate()
                ->first();

            $saldoSebelum = $stok instanceof Stok ? (float) $stok->qty : 0.0;
            $saldoSesudah = round($saldoSebelum + $qty, 3);
            $effectiveMinStok = $minimumStok ?? ($stok instanceof Stok ? (float) $stok->minimum_stok : (float) ($barang->minimum_stok ?? 0));
            $effectiveHarga = $hargaAwal > 0
                ? $hargaAwal
                : ($stok instanceof Stok && (float) $stok->hpp_terakhir > 0
                    ? (float) $stok->hpp_terakhir
                    : (float) ($barang->harga_satuan ?? 0));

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

            $notePrefix = $sumber === 'import' ? '[Import] ' : '';

            MutasiStok::query()->create([
                'unit_bisnis_id' => $unit->id,
                'barang_id' => $barang->id,
                'lokasi_id' => $stok->lokasi_id,
                'tanggal' => Carbon::parse($tanggalAcuan)->toDateString(),
                'jenis_mutasi' => MutasiStok::JENIS_STOK_AWAL,
                'referensi_type' => Stok::class,
                'referensi_id' => $stok->id,
                'qty_perubahan' => $qty,
                'saldo_sebelum' => $saldoSebelum,
                'saldo_sesudah' => $saldoSesudah,
                'harga_satuan' => $effectiveHarga,
                'keterangan' => $notePrefix.(trim((string) $catatan) !== '' ? trim((string) $catatan) : 'Stok awal'),
                'created_by' => $userId,
            ]);

            return $stok->fresh(['lokasi', 'barang']);
        });

        StokService::clearWarehouseCache((string) ($barang->scope ?: 'store'), $unit->id);

        return $stok;
    }

    public function updateStoreLocationAndMinimum(
        UnitBisnis $unit,
        Barang $barang,
        ?int $lokasiId,
        ?float $minimumStok,
        int $userId,
    ): Stok {
        $stok = DB::transaction(function () use ($unit, $barang, $lokasiId, $minimumStok, $userId): Stok {
            $lokasi = null;
            if ($lokasiId !== null) {
                $lokasi = LokasiPenyimpanan::query()
                    ->whereKey($lokasiId)
                    ->where('unit_bisnis_id', $unit->id)
                    ->first();

                if (! $lokasi instanceof LokasiPenyimpanan) {
                    throw ValidationException::withMessages([
                        'lokasi_id' => 'Lokasi penyimpanan tidak ditemukan pada gudang Store.',
                    ]);
                }
            }

            $stok = Stok::query()
                ->where('unit_bisnis_id', $unit->id)
                ->where('barang_id', $barang->id)
                ->lockForUpdate()
                ->first();

            if (! $stok instanceof Stok) {
                $stok = Stok::query()->create([
                    'unit_bisnis_id' => $unit->id,
                    'barang_id' => $barang->id,
                    'lokasi_id' => $lokasiId,
                    'qty' => 0,
                    'minimum_stok' => $minimumStok ?? (float) ($barang->minimum_stok ?? 0),
                    'hpp_terakhir' => (float) ($barang->harga_satuan ?? 0),
                    'is_aktif' => true,
                ]);
            } else {
                $previousLokasiId = $stok->lokasi_id;
                $stok->update([
                    'lokasi_id' => $lokasiId,
                    'minimum_stok' => $minimumStok ?? $stok->minimum_stok,
                ]);

                if ($previousLokasiId !== $lokasiId) {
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
            }

            return $stok;
        });

        StokService::clearWarehouseCache('store', $unit->id);

        return $stok;
    }
}
