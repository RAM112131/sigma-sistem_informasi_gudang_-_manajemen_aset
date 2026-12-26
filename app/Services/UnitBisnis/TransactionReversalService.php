<?php

declare(strict_types=1);

namespace App\Services\UnitBisnis;

use App\Models\MutasiStok;
use App\Models\Penerimaan;
use App\Models\Pengeluaran;
use App\Models\Pengembalian;
use App\Models\UnitBisnis;
use App\Models\User;
use App\Services\Inventory\StockLedgerService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class TransactionReversalService
{
    public function __construct(
        private readonly StockLedgerService $stockLedgerService,
        private readonly DailyHppCalculationService $dailyHppService,
    ) {}

    public function reverseReceipt(
        UnitBisnis $unit,
        User $actor,
        Penerimaan $penerimaan,
        string $reason,
    ): Penerimaan {
        if ($penerimaan->sumber_penerimaan === 'store' || $penerimaan->pengeluaran_store_id !== null) {
            throw ValidationException::withMessages([
                'transaksi' => 'Penerimaan dari Store tidak dapat dibalik dari Gudang Umum karena mutasi Store pasangannya harus diselesaikan bersama.',
            ]);
        }

        /** @var Penerimaan */
        return $this->reverseDocument($unit, $actor, $penerimaan, $reason);
    }

    public function reverseIssue(
        UnitBisnis $unit,
        User $actor,
        Pengeluaran $pengeluaran,
        string $reason,
    ): Pengeluaran {
        if (Pengembalian::query()
            ->where('pengeluaran_asal_id', $pengeluaran->getKey())
            ->whereIn('status', ['draft', 'diperiksa', 'posted'])
            ->exists()) {
            throw ValidationException::withMessages([
                'transaksi' => 'Pengeluaran ini memiliki pengembalian yang sudah diperiksa atau diposting dan tidak dapat direversal.',
            ]);
        }

        /** @var Pengeluaran */
        return $this->reverseDocument($unit, $actor, $pengeluaran, $reason);
    }

    private function reverseDocument(
        UnitBisnis $unit,
        User $actor,
        Penerimaan|Pengeluaran $document,
        string $reason,
    ): Penerimaan|Pengeluaran {
        $today = now()->toDateString();

        return DB::transaction(function () use ($unit, $actor, $document, $reason, $today): Penerimaan|Pengeluaran {
            /** @var Penerimaan|Pengeluaran $locked */
            $locked = $document::query()
                ->whereKey($document->getKey())
                ->where('unit_bisnis_id', $unit->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->status !== 'posted') {
                throw ValidationException::withMessages([
                    'transaksi' => 'Hanya transaksi berstatus posted yang dapat direversal.',
                ]);
            }

            $this->dailyHppService->assertPeriodOpen((int) $unit->getKey(), $today);

            $mutations = MutasiStok::query()
                ->with('barang')
                ->where('unit_bisnis_id', $unit->getKey())
                ->where('referensi_type', $locked::class)
                ->where('referensi_id', $locked->getKey())
                ->where('status', 'posted')
                ->whereNull('reversal_of_id')
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            if ($mutations->isEmpty()) {
                throw ValidationException::withMessages([
                    'transaksi' => 'Mutasi stok sumber tidak ditemukan; reversal dibatalkan agar saldo tidak berubah sebagian.',
                ]);
            }

            $locked->forceFill([
                'status' => 'reversed',
                'reversed_by' => $actor->getKey(),
                'reversed_at' => now(),
                'reversal_reason' => trim($reason),
            ])->save();

            foreach ($mutations as $mutation) {
                $this->stockLedgerService->recordAdjustment(
                    unit: $unit,
                    barang: $mutation->barang,
                    deltaQty: -1 * (float) $mutation->qty_perubahan,
                    jenisMutasi: MutasiStok::JENIS_REVERSAL,
                    tanggal: $today,
                    referensiType: $locked::class,
                    referensiId: (int) $locked->getKey(),
                    referensiDetailId: $mutation->referensi_detail_id,
                    catatan: "Reversal {$locked->getAttribute($document instanceof Penerimaan ? 'nomor_penerimaan' : 'nomor_pengeluaran')}: ".trim($reason),
                    userId: (int) $actor->getKey(),
                    hargaSatuan: (float) ($mutation->harga_satuan ?? 0),
                    reversalOfId: (int) $mutation->getKey(),
                );
            }

            foreach ($mutations->pluck('barang_id')->unique() as $barangId) {
                $this->dailyHppService->recalculateDailyBucket(
                    $unit,
                    (int) $barangId,
                    $today,
                    (int) $actor->getKey(),
                );
            }

            return $locked->fresh();
        }, attempts: 3);
    }
}
