<?php

declare(strict_types=1);

namespace App\Services\UnitBisnis;

use App\Models\AuditLog;
use App\Models\DetailPenerimaan;
use App\Models\DetailPengeluaran;
use App\Models\HppHistory;
use App\Models\MutasiStok;
use App\Models\Pengeluaran;
use App\Models\PeriodeStok;
use App\Models\Stok;
use App\Models\UnitBisnis;
use App\Models\User;
use App\Services\Inventory\StockLedgerService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class DailyHppCalculationService
{
    public function __construct(
        private readonly ?StockLedgerService $stockLedgerService = null,
    ) {}

    public function assertPeriodOpen(int $unitBisnisId, Carbon|string $tanggal): void
    {
        $dateString = Carbon::parse($tanggal)->toDateString();

        $closedPeriod = PeriodeStok::query()
            ->where('unit_bisnis_id', $unitBisnisId)
            ->whereDate('tanggal_mulai', '<=', $dateString)
            ->whereDate('tanggal_selesai', '>=', $dateString)
            ->whereRaw('LOWER(status) = ?', ['ditutup'])
            ->first();

        if ($closedPeriod instanceof PeriodeStok) {
            throw ValidationException::withMessages([
                'tanggal' => "Periode stok {$closedPeriod->kode_periode} ({$dateString}) sudah ditutup dan tidak dapat diubah.",
            ]);
        }
    }

    public function recalculateDailyBucket(
        UnitBisnis|int $unit,
        int $barangId,
        Carbon|string $tanggal,
        ?int $actorId = null,
    ): HppHistory {
        $unitId = $unit instanceof UnitBisnis ? (int) $unit->getKey() : $unit;
        $targetDate = Carbon::parse($tanggal)->toDateString();

        return DB::transaction(function () use ($unitId, $barangId, $targetDate, $actorId): HppHistory {
            $datesToRecalculate = $this->collectAffectedDates($unitId, $barangId, $targetDate);

            $primaryHistory = null;
            $latestHistory = null;

            foreach ($datesToRecalculate as $dateString) {
                $this->assertPeriodOpen($unitId, $dateString);
                $computed = $this->computeSingleBucket($unitId, $barangId, $dateString, $actorId);

                if ($dateString === $targetDate) {
                    $primaryHistory = $computed;
                }

                $latestHistory = $computed;
            }

            if ($latestHistory instanceof HppHistory) {
                Stok::query()
                    ->where('unit_bisnis_id', $unitId)
                    ->where('barang_id', $barangId)
                    ->update([
                        'qty' => $latestHistory->qty_akhir,
                        'hpp_terakhir' => $latestHistory->hpp_harian,
                        'nilai_persediaan' => $latestHistory->nilai_akhir,
                    ]);
            }

            ($this->stockLedgerService ?? app(StockLedgerService::class))
                ->replayRunningBalances($unitId, $barangId, $targetDate, syncStock: false);

            return $primaryHistory ?? $this->computeSingleBucket($unitId, $barangId, $targetDate, $actorId);
        });
    }

    public function recordDailyMovement(array $input): HppHistory
    {
        $unitBisnisId = (int) $input['unit_bisnis_id'];
        $barangId = (int) $input['barang_id'];
        $tanggal = Carbon::parse((string) $input['tanggal'])->toDateString();
        $actorId = isset($input['calculated_by']) ? (int) $input['calculated_by'] : null;

        return $this->recalculateDailyBucket($unitBisnisId, $barangId, $tanggal, $actorId);
    }

    /**
     * Backfill hpp_histories for active unit stock rows that already have posted mutations
     * but have never been calculated (for example legacy/seeded opening balances).
     *
     * @return array{synced: int, skipped: int, errors: array<int, string>}
     */
    public function syncMissingHistories(UnitBisnis|int $unit, ?int $actorId = null): array
    {
        $unitId = $unit instanceof UnitBisnis ? (int) $unit->getKey() : $unit;

        $candidates = DB::table('stoks as s')
            ->join('barangs as b', 'b.id', '=', 's.barang_id')
            ->where('s.unit_bisnis_id', $unitId)
            ->where('s.is_aktif', true)
            ->whereNotExists(static function ($query): void {
                $query->selectRaw('1')
                    ->from('hpp_histories as hh')
                    ->whereColumn('hh.unit_bisnis_id', 's.unit_bisnis_id')
                    ->whereColumn('hh.barang_id', 's.barang_id');
            })
            ->select([
                's.barang_id',
                'b.kode',
                'b.nama',
            ])
            ->selectSub(
                DB::table('mutasi_stoks as m')
                    ->selectRaw('MIN(m.tanggal)')
                    ->whereColumn('m.unit_bisnis_id', 's.unit_bisnis_id')
                    ->whereColumn('m.barang_id', 's.barang_id')
                    ->where('m.status', 'posted'),
                'first_mutation_date',
            )
            ->orderBy('b.kode')
            ->get();

        $synced = 0;
        $skipped = 0;
        $errors = [];

        foreach ($candidates as $candidate) {
            if ($candidate->first_mutation_date === null) {
                $skipped++;

                continue;
            }

            try {
                $earliestDate = Carbon::parse((string) $candidate->first_mutation_date)->toDateString();
                $this->recalculateDailyBucket($unitId, (int) $candidate->barang_id, $earliestDate, $actorId);
                $synced++;
            } catch (ValidationException $exception) {
                $message = collect($exception->errors())->flatten()->first() ?? $exception->getMessage();
                $errors[] = "{$candidate->kode} ({$candidate->nama}): {$message}";
            }
        }

        return [
            'synced' => $synced,
            'skipped' => $skipped,
            'errors' => $errors,
        ];
    }

    private function collectAffectedDates(int $unitId, int $barangId, string $fromDate): Collection
    {
        $historyDates = HppHistory::query()
            ->where('unit_bisnis_id', $unitId)
            ->where('barang_id', $barangId)
            ->whereDate('tanggal_efektif', '>=', $fromDate)
            ->pluck('tanggal_efektif')
            ->map(static fn ($date): string => Carbon::parse($date)->toDateString());

        $inboundDates = DetailPenerimaan::query()
            ->join('penerimaans', 'penerimaans.id', '=', 'detail_penerimaans.penerimaan_id')
            ->where('penerimaans.unit_bisnis_id', $unitId)
            ->where('detail_penerimaans.barang_id', $barangId)
            ->whereIn(DB::raw('LOWER(penerimaans.status)'), ['posted', 'reversed'])
            ->whereDate('penerimaans.tanggal_penerimaan', '>=', $fromDate)
            ->pluck('penerimaans.tanggal_penerimaan')
            ->map(static fn ($date): string => Carbon::parse($date)->toDateString());

        $outboundDates = DetailPengeluaran::query()
            ->join('pengeluarans', 'pengeluarans.id', '=', 'detail_pengeluarans.pengeluaran_id')
            ->where('pengeluarans.unit_bisnis_id', $unitId)
            ->where('detail_pengeluarans.barang_id', $barangId)
            ->whereIn(DB::raw('LOWER(pengeluarans.status)'), ['posted', 'reversed'])
            ->whereDate('pengeluarans.tanggal_pengeluaran', '>=', $fromDate)
            ->pluck('pengeluarans.tanggal_pengeluaran')
            ->map(static fn ($date): string => Carbon::parse($date)->toDateString());

        $adjustmentDates = MutasiStok::query()
            ->where('unit_bisnis_id', $unitId)
            ->where('barang_id', $barangId)
            ->where('status', 'posted')
            ->whereIn('jenis_mutasi', [
                MutasiStok::JENIS_OPNAME,
                MutasiStok::JENIS_RETUR,
                MutasiStok::JENIS_REVERSAL,
            ])
            ->whereDate('tanggal', '>=', $fromDate)
            ->pluck('tanggal')
            ->map(static fn ($date): string => Carbon::parse($date)->toDateString());

        return collect([$fromDate])
            ->merge($historyDates)
            ->merge($inboundDates)
            ->merge($outboundDates)
            ->merge($adjustmentDates)
            ->unique()
            ->sort()
            ->values();
    }

    private function computeSingleBucket(
        int $unitId,
        int $barangId,
        string $tanggal,
        ?int $actorId,
    ): HppHistory {
        [$qtyAwal, $hppAwal, $nilaiAwal] = $this->resolveOpeningBalance($unitId, $barangId, $tanggal);

        $inboundDetails = DetailPenerimaan::query()
            ->select('detail_penerimaans.*', 'penerimaans.status as penerimaan_status')
            ->join('penerimaans', 'penerimaans.id', '=', 'detail_penerimaans.penerimaan_id')
            ->where('penerimaans.unit_bisnis_id', $unitId)
            ->where('detail_penerimaans.barang_id', $barangId)
            ->whereIn(DB::raw('LOWER(penerimaans.status)'), ['posted', 'reversed'])
            ->whereDate('penerimaans.tanggal_penerimaan', $tanggal)
            ->orderBy('penerimaans.posted_at')
            ->orderBy('penerimaans.id')
            ->orderByRaw('COALESCE(detail_penerimaans.urutan_sumber, 999999) ASC')
            ->orderBy('detail_penerimaans.id')
            ->get();

        $activeInboundDetails = $inboundDetails
            ->filter(static fn (DetailPenerimaan $detail): bool => strtolower((string) $detail->getAttribute('penerimaan_status')) === 'posted')
            ->values();
        $reversedInboundDetails = $inboundDetails
            ->filter(static fn (DetailPenerimaan $detail): bool => strtolower((string) $detail->getAttribute('penerimaan_status')) === 'reversed')
            ->values();

        $qtyBeli = round((float) $inboundDetails->sum(static fn (DetailPenerimaan $detail): float => (float) $detail->qty_real), 4);
        $activeQtyBeli = round((float) $activeInboundDetails->sum(static fn (DetailPenerimaan $detail): float => (float) $detail->qty_real), 4);
        $firstCostRow = $activeInboundDetails->first();

        $costVlookup = $firstCostRow instanceof DetailPenerimaan ? round((float) $firstCostRow->cost, 6) : null;
        $costSourceDetailId = $firstCostRow instanceof DetailPenerimaan ? (int) $firstCostRow->getKey() : null;

        $distinctCosts = $activeInboundDetails
            ->map(static fn (DetailPenerimaan $detail): string => number_format((float) $detail->cost, 6, '.', ''))
            ->unique()
            ->count();

        $hasMultiCostWarning = $distinctCosts > 1;
        // Daily weighted average purchase value: always reconciles 100% with posted receipt documents.
        $activeNilaiBeli = round((float) $activeInboundDetails->sum(
            static fn (DetailPenerimaan $detail): float => (float) $detail->qty_real * (float) $detail->cost,
        ), 4);
        $costVlookup = $activeQtyBeli > 0
            ? round($activeNilaiBeli / $activeQtyBeli, 6)
            : $costVlookup;
        // Keep reversed receipt value at its own cost so chronological reversal on day T cancels it exactly without driving day T negative.
        $reversedNilaiBeli = round((float) $reversedInboundDetails->sum(
            static fn (DetailPenerimaan $detail): float => (float) $detail->qty_real * (float) $detail->cost,
        ), 4);
        $nilaiBeli = round($activeNilaiBeli + $reversedNilaiBeli, 4);

        $adjustmentMovements = MutasiStok::query()
            ->where('unit_bisnis_id', $unitId)
            ->where('barang_id', $barangId)
            ->where('status', 'posted')
            ->whereIn('jenis_mutasi', [
                MutasiStok::JENIS_OPNAME,
                MutasiStok::JENIS_RETUR,
                MutasiStok::JENIS_REVERSAL,
            ])
            ->whereDate('tanggal', $tanggal)
            ->orderBy('id')
            ->get(['qty_perubahan', 'nilai_mutasi']);
        $qtyKoreksi = round((float) $adjustmentMovements->sum('qty_perubahan'), 4);
        $nilaiKoreksi = round((float) $adjustmentMovements->sum('nilai_mutasi'), 4);
        $qtyTersedia = round($qtyAwal + $qtyBeli + $qtyKoreksi, 4);
        $nilaiTersedia = round($nilaiAwal + $nilaiBeli + $nilaiKoreksi, 4);

        if ($qtyTersedia < -0.0001) {
            throw ValidationException::withMessages([
                'qty' => "Saldo persediaan sebelum pengeluaran negatif pada tanggal {$tanggal}.",
            ]);
        }

        $qtyTersedia = max(0.0, $qtyTersedia);
        $hppHarian = $qtyTersedia > 0 ? round($nilaiTersedia / $qtyTersedia, 6) : 0.0;

        $outboundDetails = DetailPengeluaran::query()
            ->select('detail_pengeluarans.*')
            ->join('pengeluarans', 'pengeluarans.id', '=', 'detail_pengeluarans.pengeluaran_id')
            ->where('pengeluarans.unit_bisnis_id', $unitId)
            ->where('detail_pengeluarans.barang_id', $barangId)
            ->whereIn(DB::raw('LOWER(pengeluarans.status)'), ['posted', 'reversed'])
            ->whereDate('pengeluarans.tanggal_pengeluaran', $tanggal)
            ->get();

        $qtyKeluar = round((float) $outboundDetails->sum(static fn (DetailPengeluaran $detail): float => (float) $detail->qty), 4);
        $nilaiKeluar = round($hppHarian * $qtyKeluar, 4);

        $rawQtyAkhir = round($qtyTersedia - $qtyKeluar, 4);

        if ($rawQtyAkhir < -0.0001) {
            throw ValidationException::withMessages([
                'qty' => "Stok tidak mencukupi pada tanggal {$tanggal} (tersedia {$qtyTersedia}, keluar {$qtyKeluar}).",
            ]);
        }

        $qtyAkhir = max(0.0, $rawQtyAkhir);
        $nilaiAkhir = round($hppHarian * $qtyAkhir, 4);

        $changedSnapshots = [];
        foreach ($outboundDetails as $outboundDetail) {
            $detailQty = (float) $outboundDetail->qty;
            $oldHpp = (float) ($outboundDetail->hpp_unit_saat_transaksi ?? 0);
            $oldNilai = (float) ($outboundDetail->nilai_pengeluaran ?? 0);
            $newNilai = round($detailQty * $hppHarian, 4);

            if (abs($oldHpp - $hppHarian) > 0.0001 || abs($oldNilai - $newNilai) > 0.0001) {
                $changedSnapshots[] = [
                    'detail_pengeluaran_id' => (int) $outboundDetail->getKey(),
                    'sebelum' => ['hpp_unit' => $oldHpp, 'nilai' => $oldNilai],
                    'sesudah' => ['hpp_unit' => $hppHarian, 'nilai' => $newNilai],
                ];
            }

            $outboundDetail->update([
                'hpp_unit_saat_transaksi' => $hppHarian,
                'nilai_pengeluaran' => $newNilai,
            ]);

            MutasiStok::query()
                ->where('unit_bisnis_id', $unitId)
                ->where('barang_id', $barangId)
                ->where('referensi_type', Pengeluaran::class)
                ->where('referensi_detail_id', $outboundDetail->getKey())
                ->where('jenis_mutasi', MutasiStok::JENIS_KELUAR)
                ->where('status', 'posted')
                ->update([
                    'harga_satuan' => $hppHarian,
                    'nilai_mutasi' => -$newNilai,
                ]);
        }

        if ($changedSnapshots !== []) {
            AuditLog::query()->create([
                'causer_type' => $actorId !== null ? User::class : null,
                'causer_id' => $actorId,
                'action' => 'hpp.recalculated',
                'subject_type' => HppHistory::class,
                'subject_id' => null,
                'description' => "Recalculation HPP barang #{$barangId} unit #{$unitId} tanggal {$tanggal} memperbarui ".count($changedSnapshots).' snapshot pengeluaran.',
                'changes' => [
                    'unit_bisnis_id' => $unitId,
                    'barang_id' => $barangId,
                    'tanggal' => $tanggal,
                    'detail_perubahan' => $changedSnapshots,
                ],
            ]);
        }

        $existingHistory = HppHistory::query()
            ->where('unit_bisnis_id', $unitId)
            ->where('barang_id', $barangId)
            ->whereDate('tanggal_efektif', $tanggal)
            ->lockForUpdate()
            ->first();

        $lokasiId = Stok::query()
            ->where('unit_bisnis_id', $unitId)
            ->where('barang_id', $barangId)
            ->value('lokasi_id');

        $payload = [
            'lokasi_id' => $lokasiId,
            'qty_awal' => $qtyAwal,
            'hpp_awal' => $hppAwal,
            'nilai_awal' => $nilaiAwal,
            'qty_beli' => $qtyBeli,
            'cost_vlookup' => $costVlookup,
            'cost_source_detail_id' => $costSourceDetailId,
            'nilai_beli' => $nilaiBeli,
            'qty_koreksi' => $qtyKoreksi,
            'nilai_koreksi' => $nilaiKoreksi,
            'qty_tersedia' => $qtyTersedia,
            'nilai_tersedia' => $nilaiTersedia,
            'hpp_harian' => $hppHarian,
            'qty_keluar' => $qtyKeluar,
            'nilai_keluar' => $nilaiKeluar,
            'qty_akhir' => $qtyAkhir,
            'nilai_akhir' => $nilaiAkhir,
            'has_multi_cost_warning' => $hasMultiCostWarning,
            'calculated_by' => $actorId,
            'calculated_at' => now(),
        ];

        if ($existingHistory instanceof HppHistory) {
            $existingHistory->update([
                ...$payload,
                'versi_kalkulasi' => (int) $existingHistory->versi_kalkulasi + 1,
            ]);

            return $existingHistory->fresh();
        }

        return HppHistory::query()->create([
            'unit_bisnis_id' => $unitId,
            'barang_id' => $barangId,
            'tanggal_efektif' => $tanggal,
            'versi_kalkulasi' => 1,
            ...$payload,
        ]);
    }

    private function resolveOpeningBalance(int $unitId, int $barangId, string $tanggal): array
    {
        $previousHistory = HppHistory::query()
            ->where('unit_bisnis_id', $unitId)
            ->where('barang_id', $barangId)
            ->whereDate('tanggal_efektif', '<', $tanggal)
            ->orderByDesc('tanggal_efektif')
            ->orderByDesc('id')
            ->first();

        if ($previousHistory instanceof HppHistory) {
            return [
                round((float) $previousHistory->qty_akhir, 4),
                round((float) $previousHistory->hpp_harian, 6),
                round((float) $previousHistory->nilai_akhir, 4),
            ];
        }

        $initialBalanceMutation = MutasiStok::query()
            ->where('unit_bisnis_id', $unitId)
            ->where('barang_id', $barangId)
            ->where('jenis_mutasi', MutasiStok::JENIS_STOK_AWAL)
            ->where('status', 'posted')
            ->whereDate('tanggal', '<=', $tanggal)
            ->orderByDesc('tanggal')
            ->orderByDesc('id')
            ->first();

        if ($initialBalanceMutation instanceof MutasiStok) {
            $qty = round((float) $initialBalanceMutation->saldo_sesudah, 4);
            $hpp = round((float) ($initialBalanceMutation->harga_satuan ?? 0), 6);

            return [$qty, $hpp, round($qty * $hpp, 4)];
        }

        return [0.0, 0.0, 0.0];
    }
}
