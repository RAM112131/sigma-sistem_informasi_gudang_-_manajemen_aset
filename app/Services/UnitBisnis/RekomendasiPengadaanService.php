<?php

declare(strict_types=1);

namespace App\Services\UnitBisnis;

use App\Models\DetailRekomendasiPengadaan;
use App\Models\RekomendasiPengadaan;
use App\Models\UnitBisnis;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class RekomendasiPengadaanService
{
    public const int DEFAULT_TARGET_DAYS = 30;

    public function listForUnit(UnitBisnis $unit, array $filters = []): LengthAwarePaginator
    {
        $status = isset($filters['status']) && in_array($filters['status'], ['draft', 'final', 'batal'], true)
            ? (string) $filters['status']
            : null;
        $tujuan = isset($filters['tujuan']) ? trim((string) $filters['tujuan']) : '';
        $search = isset($filters['q']) ? trim((string) $filters['q']) : '';

        return RekomendasiPengadaan::query()
            ->with([
                'creator:id,name',
                'finalizedBy:id,name',
                'details' => static fn ($query) => $query->orderBy('id'),
                'details.barang:id,kode,nama,satuan_id',
                'details.barang.satuan:id_satuan,nama',
            ])
            ->withCount('details')
            ->where('unit_bisnis_id', $unit->getKey())
            ->when($status !== null, static fn (Builder $query): Builder => $query->where('status', $status))
            ->when($tujuan !== '', static fn (Builder $query): Builder => $query->whereRaw(
                "LOWER(COALESCE(tujuan, '')) LIKE ?",
                ['%'.mb_strtolower($tujuan).'%'],
            ))
            ->when($search !== '', static function (Builder $query) use ($search): void {
                $pattern = '%'.mb_strtolower($search).'%';
                $query->where(static function (Builder $sub) use ($pattern): void {
                    $sub->whereRaw('LOWER(nomor_rekomendasi) LIKE ?', [$pattern])
                        ->orWhereRaw("LOWER(COALESCE(tujuan, '')) LIKE ?", [$pattern])
                        ->orWhereRaw("LOWER(COALESCE(nomor_pr_eksternal, '')) LIKE ?", [$pattern])
                        ->orWhereRaw("LOWER(COALESCE(nomor_po_eksternal, '')) LIKE ?", [$pattern]);
                });
            })
            ->orderByDesc('tanggal_laporan')
            ->orderByDesc('id')
            ->paginate(15)
            ->withQueryString();
    }

    public function minimumConfigurationStats(UnitBisnis $unit): array
    {
        $row = DB::table('stoks as s')
            ->join('barangs as b', 'b.id', '=', 's.barang_id')
            ->where('s.unit_bisnis_id', $unit->getKey())
            ->where('s.is_aktif', true)
            ->where('b.is_aktif', true)
            ->whereNull('b.deleted_at')
            ->selectRaw('COUNT(*) AS total_sku')
            ->selectRaw('SUM(CASE WHEN COALESCE(s.minimum_stok, 0) > 0 THEN 1 ELSE 0 END) AS configured_sku')
            ->selectRaw('SUM(CASE WHEN COALESCE(s.qty, 0) <= 0 OR (COALESCE(s.minimum_stok, 0) > 0 AND COALESCE(s.qty, 0) <= COALESCE(s.minimum_stok, 0)) THEN 1 ELSE 0 END) AS critical_sku')
            ->first();

        $total = (int) ($row->total_sku ?? 0);
        $configured = (int) ($row->configured_sku ?? 0);

        return [
            'total_sku' => $total,
            'configured_sku' => $configured,
            'unconfigured_sku' => max(0, $total - $configured),
            'critical_sku' => (int) ($row->critical_sku ?? 0),
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function criticalCandidatesForUnit(
        UnitBisnis $unit,
        ?string $periodeAwal = null,
        ?string $periodeAkhir = null,
    ): array {
        $unitId = (int) $unit->getKey();
        $resolvedEnd = $periodeAkhir && $periodeAkhir !== ''
            ? Carbon::parse($periodeAkhir)->toDateString()
            : now()->toDateString();
        $resolvedStart = $periodeAwal && $periodeAwal !== ''
            ? Carbon::parse($periodeAwal)->toDateString()
            : Carbon::parse($resolvedEnd)->subDays(self::DEFAULT_TARGET_DAYS - 1)->toDateString();

        $candidates = $this->computeCandidates($unitId, $resolvedStart, $resolvedEnd);
        if ($candidates === []) {
            return [];
        }

        $requestedIds = array_flip($this->activeRequestedBarangIds($unitId));
        if ($requestedIds === []) {
            return $candidates;
        }

        return array_values(array_filter(
            $candidates,
            static fn (array $candidate): bool => ! isset($requestedIds[(int) $candidate['barang_id']]),
        ));
    }

    public function generateDraft(UnitBisnis $unit, User $actor, array $input): RekomendasiPengadaan
    {
        $unitId = (int) $unit->getKey();
        $tanggalLaporan = isset($input['tanggal_laporan']) && $input['tanggal_laporan'] !== ''
            ? Carbon::parse((string) $input['tanggal_laporan'])->toDateString()
            : now()->toDateString();
        $periodeAkhir = isset($input['periode_akhir']) && $input['periode_akhir'] !== ''
            ? Carbon::parse((string) $input['periode_akhir'])->toDateString()
            : $tanggalLaporan;
        $periodeAwal = isset($input['periode_awal']) && $input['periode_awal'] !== ''
            ? Carbon::parse((string) $input['periode_awal'])->toDateString()
            : Carbon::parse($periodeAkhir)->subDays(self::DEFAULT_TARGET_DAYS - 1)->toDateString();
        $tujuan = trim((string) ($input['tujuan'] ?? ''));
        $shouldFinalize = ($input['submit_action'] ?? 'draft') === 'final';
        $submittedItems = array_key_exists('items', $input) && is_array($input['items'])
            ? $input['items']
            : null;

        return DB::transaction(function () use (
            $unitId,
            $actor,
            $tanggalLaporan,
            $periodeAwal,
            $periodeAkhir,
            $tujuan,
            $shouldFinalize,
            $submittedItems,
            $input,
        ): RekomendasiPengadaan {
            $candidates = $this->computeCandidates($unitId, $periodeAwal, $periodeAkhir);

            if ($candidates === []) {
                throw ValidationException::withMessages([
                    'rekomendasi' => 'Tidak ada barang dengan stok habis atau di bawah minimum pada unit ini.',
                ]);
            }

            $rowsToInsert = [];
            $now = now();

            if ($submittedItems !== null) {
                $candidateMap = [];
                foreach ($candidates as $candidate) {
                    $candidateMap[(int) $candidate['barang_id']] = $candidate;
                }

                foreach ($submittedItems as $barangIdKey => $itemInput) {
                    $isSelected = filter_var($itemInput['selected'] ?? false, FILTER_VALIDATE_BOOLEAN);
                    if (! $isSelected) {
                        continue;
                    }

                    $barangId = (int) $barangIdKey;
                    if (! isset($candidateMap[$barangId])) {
                        continue;
                    }

                    $candidate = $candidateMap[$barangId];
                    $qty = round(max(0.0, (float) ($itemInput['qty_rekomendasi'] ?? $candidate['qty_rekomendasi'])), 4);
                    if ($qty <= 0) {
                        throw ValidationException::withMessages([
                            "items.{$barangId}.qty_rekomendasi" => "Qty pengajuan untuk {$candidate['nama']} harus lebih dari 0.",
                        ]);
                    }

                    $rowsToInsert[] = [
                        'barang_id' => $barangId,
                        'qty_stok_saat_laporan' => $candidate['qty_stok_saat_laporan'],
                        'minimum_stok' => $candidate['minimum_stok'],
                        'qty_pemakaian_periode' => $candidate['qty_pemakaian_periode'],
                        'qty_rekomendasi' => $qty,
                        'estimasi_hpp' => $candidate['estimasi_hpp'],
                        'alasan' => $candidate['alasan'],
                        'catatan' => trim((string) ($itemInput['catatan'] ?? '')) ?: null,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ];
                }

                if ($rowsToInsert === []) {
                    throw ValidationException::withMessages([
                        'items' => 'Pilih minimal satu barang untuk diajukan.',
                    ]);
                }
            } else {
                foreach ($candidates as $candidate) {
                    $rowsToInsert[] = [
                        'barang_id' => $candidate['barang_id'],
                        'qty_stok_saat_laporan' => $candidate['qty_stok_saat_laporan'],
                        'minimum_stok' => $candidate['minimum_stok'],
                        'qty_pemakaian_periode' => $candidate['qty_pemakaian_periode'],
                        'qty_rekomendasi' => $candidate['qty_rekomendasi'],
                        'estimasi_hpp' => $candidate['estimasi_hpp'],
                        'alasan' => $candidate['alasan'],
                        'catatan' => null,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ];
                }
            }

            $number = $this->nextDocumentNumber($tanggalLaporan);
            $rekomendasi = RekomendasiPengadaan::query()->create([
                'nomor_rekomendasi' => $number,
                'unit_bisnis_id' => $unitId,
                'tanggal_laporan' => $tanggalLaporan,
                'periode_awal' => $periodeAwal,
                'periode_akhir' => $periodeAkhir,
                'status' => $shouldFinalize ? 'final' : 'draft',
                'tujuan' => $tujuan,
                'catatan' => trim((string) ($input['catatan'] ?? '')) ?: null,
                'dibuat_oleh' => $actor->getKey(),
                'finalized_by' => $shouldFinalize ? $actor->getKey() : null,
                'finalized_at' => $shouldFinalize ? $now : null,
            ]);

            foreach ($rowsToInsert as &$row) {
                $row['rekomendasi_id'] = $rekomendasi->getKey();
            }
            unset($row);

            DetailRekomendasiPengadaan::query()->insert($rowsToInsert);

            return $rekomendasi;
        }, attempts: 3);
    }

    public function updateDraft(UnitBisnis $unit, RekomendasiPengadaan $rekomendasi, array $input): RekomendasiPengadaan
    {
        return DB::transaction(function () use ($unit, $rekomendasi, $input): RekomendasiPengadaan {
            $locked = RekomendasiPengadaan::query()
                ->where('unit_bisnis_id', $unit->getKey())
                ->lockForUpdate()
                ->findOrFail($rekomendasi->getKey());

            if ($locked->status !== 'draft') {
                throw ValidationException::withMessages([
                    'status' => 'Laporan kebutuhan yang sudah difinalisasi tidak dapat diubah.',
                ]);
            }

            $payload = [
                'catatan' => trim((string) ($input['catatan'] ?? '')) ?: null,
            ];
            if (array_key_exists('tujuan', $input)) {
                $payload['tujuan'] = trim((string) ($input['tujuan'] ?? ''));
            }

            $locked->update($payload);

            foreach ($input['items'] ?? [] as $detailId => $item) {
                $detail = $locked->details()->whereKey((int) $detailId)->first();
                if (! $detail instanceof DetailRekomendasiPengadaan) {
                    continue;
                }

                $detail->update([
                    'qty_rekomendasi' => round(max(0.0, (float) ($item['qty_rekomendasi'] ?? 0)), 4),
                    'catatan' => trim((string) ($item['catatan'] ?? '')) ?: null,
                ]);
            }

            return $locked->fresh();
        }, attempts: 3);
    }

    public function finalize(
        UnitBisnis $unit,
        User $actor,
        RekomendasiPengadaan $rekomendasi,
        ?array $input = null,
    ): RekomendasiPengadaan {
        return DB::transaction(function () use ($unit, $actor, $rekomendasi, $input): RekomendasiPengadaan {
            $locked = RekomendasiPengadaan::query()
                ->where('unit_bisnis_id', $unit->getKey())
                ->lockForUpdate()
                ->findOrFail($rekomendasi->getKey());

            if ($locked->status !== 'draft') {
                throw ValidationException::withMessages([
                    'status' => 'Laporan kebutuhan ini sudah difinalisasi.',
                ]);
            }

            if ($locked->details()->count() === 0) {
                throw ValidationException::withMessages([
                    'items' => 'Laporan kebutuhan tidak memiliki detail barang.',
                ]);
            }

            $payload = [
                'status' => 'final',
                'finalized_by' => $actor->getKey(),
                'finalized_at' => now(),
            ];

            if ($input !== null) {
                if (array_key_exists('catatan', $input)) {
                    $payload['catatan'] = trim((string) ($input['catatan'] ?? '')) ?: null;
                }
                if (array_key_exists('tujuan', $input)) {
                    $payload['tujuan'] = trim((string) ($input['tujuan'] ?? ''));
                }

                foreach ($input['items'] ?? [] as $detailId => $item) {
                    $detail = $locked->details()->whereKey((int) $detailId)->first();
                    if (! $detail instanceof DetailRekomendasiPengadaan) {
                        continue;
                    }

                    $detail->update([
                        'qty_rekomendasi' => round(max(0.0, (float) ($item['qty_rekomendasi'] ?? 0)), 4),
                        'catatan' => array_key_exists('catatan', $item)
                            ? (trim((string) ($item['catatan'] ?? '')) ?: null)
                            : $detail->catatan,
                    ]);
                }
            }

            $locked->update($payload);

            return $locked->fresh();
        }, attempts: 3);
    }

    public function cancel(UnitBisnis $unit, User $actor, RekomendasiPengadaan $rekomendasi, ?string $alasan = null): RekomendasiPengadaan
    {
        return DB::transaction(function () use ($unit, $actor, $rekomendasi, $alasan): RekomendasiPengadaan {
            $locked = RekomendasiPengadaan::query()
                ->where('unit_bisnis_id', $unit->getKey())
                ->lockForUpdate()
                ->findOrFail($rekomendasi->getKey());

            if ($locked->status !== 'final') {
                throw ValidationException::withMessages([
                    'status' => 'Hanya pengajuan berstatus final yang dapat dibatalkan.',
                ]);
            }

            $cleanReason = trim((string) $alasan);
            $notePrefix = $cleanReason !== ''
                ? "Dibatalkan oleh {$actor->name}: {$cleanReason}"
                : "Dibatalkan oleh {$actor->name}";
            $existingNote = trim((string) ($locked->catatan ?? ''));
            $mergedNote = $existingNote !== '' ? "{$existingNote} · [{$notePrefix}]" : "[{$notePrefix}]";

            $locked->update([
                'status' => 'batal',
                'catatan' => $mergedNote,
            ]);

            return $locked->fresh();
        }, attempts: 3);
    }

    public function deleteDraft(UnitBisnis $unit, RekomendasiPengadaan $rekomendasi): void
    {
        DB::transaction(function () use ($unit, $rekomendasi): void {
            $locked = RekomendasiPengadaan::query()
                ->where('unit_bisnis_id', $unit->getKey())
                ->lockForUpdate()
                ->findOrFail($rekomendasi->getKey());

            if (! in_array($locked->status, ['draft', 'batal'], true)) {
                throw ValidationException::withMessages([
                    'status' => 'Laporan kebutuhan yang sudah difinalisasi tidak dapat dihapus. Batalkan terlebih dahulu.',
                ]);
            }

            $locked->delete();
        }, attempts: 3);
    }

    public function updateExternalRefs(UnitBisnis $unit, RekomendasiPengadaan $rekomendasi, array $input): RekomendasiPengadaan
    {
        $locked = RekomendasiPengadaan::query()
            ->where('unit_bisnis_id', $unit->getKey())
            ->findOrFail($rekomendasi->getKey());

        $locked->update([
            'nomor_pr_eksternal' => trim((string) ($input['nomor_pr_eksternal'] ?? '')) ?: null,
            'nomor_po_eksternal' => trim((string) ($input['nomor_po_eksternal'] ?? '')) ?: null,
        ]);

        return $locked->fresh();
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function computeCandidates(int $unitId, string $periodeAwal, string $periodeAkhir): array
    {
        $periodDays = max(1, (int) Carbon::parse($periodeAwal)->diffInDays(Carbon::parse($periodeAkhir)) + 1);

        $criticalStocks = DB::table('stoks as s')
            ->join('barangs as b', 'b.id', '=', 's.barang_id')
            ->leftJoin('kategori_barangs as k', 'k.id_kategori', '=', 'b.kategori_id')
            ->leftJoin('satuans as sat', 'sat.id_satuan', '=', 'b.satuan_id')
            ->where('s.unit_bisnis_id', $unitId)
            ->where('s.is_aktif', true)
            ->where('b.is_aktif', true)
            ->whereNull('b.deleted_at')
            ->whereRaw('(COALESCE(s.qty, 0) <= 0 OR (COALESCE(s.minimum_stok, 0) > 0 AND COALESCE(s.qty, 0) <= COALESCE(s.minimum_stok, 0)))')
            ->select([
                's.barang_id',
                'b.kode',
                'b.nama',
                'k.nama as kategori',
                'sat.nama as satuan',
                's.qty',
                's.minimum_stok',
                's.maksimum_stok',
                's.hpp_terakhir',
            ])
            ->orderByRaw('CASE WHEN COALESCE(s.qty, 0) <= 0 THEN 0 ELSE 1 END')
            ->orderBy('b.kode')
            ->get();

        if ($criticalStocks->isEmpty()) {
            return [];
        }

        $barangIds = $criticalStocks->pluck('barang_id')->map(static fn ($id): int => (int) $id)->all();

        $usageByBarang = DB::table('detail_pengeluarans as d')
            ->join('pengeluarans as h', 'h.id', '=', 'd.pengeluaran_id')
            ->where('h.unit_bisnis_id', $unitId)
            ->where('h.status', 'posted')
            ->whereBetween('h.tanggal_pengeluaran', [$periodeAwal, $periodeAkhir])
            ->whereIn('d.barang_id', $barangIds)
            ->groupBy('d.barang_id')
            ->select('d.barang_id')
            ->selectRaw('COALESCE(SUM(COALESCE(d.qty, 0)), 0) AS total_usage')
            ->pluck('total_usage', 'barang_id');

        $draftReceiptByBarang = DB::table('detail_penerimaans as d')
            ->join('penerimaans as h', 'h.id', '=', 'd.penerimaan_id')
            ->where('h.unit_bisnis_id', $unitId)
            ->where('h.status', 'draft')
            ->whereIn('d.barang_id', $barangIds)
            ->groupBy('d.barang_id')
            ->select('d.barang_id')
            ->selectRaw('COALESCE(SUM(COALESCE(d.qty_real, 0)), 0) AS total_draft_qty')
            ->pluck('total_draft_qty', 'barang_id');

        $receivedPerDetailSub = DB::table('detail_penerimaans as dp')
            ->join('penerimaans as p', 'p.id', '=', 'dp.penerimaan_id')
            ->where('p.unit_bisnis_id', $unitId)
            ->whereIn('p.status', ['draft', 'posted'])
            ->whereNotNull('dp.detail_pengeluaran_id')
            ->groupBy('dp.detail_pengeluaran_id')
            ->select('dp.detail_pengeluaran_id')
            ->selectRaw('SUM(COALESCE(dp.qty_real, 0)) AS received_qty');

        $pendingStoreByBarang = DB::table('detail_pengeluarans as de')
            ->join('pengeluarans as pe', 'pe.id', '=', 'de.pengeluaran_id')
            ->join('unit_bisnis as src_unit', 'src_unit.id', '=', 'pe.unit_bisnis_id')
            ->leftJoinSub($receivedPerDetailSub, 'rcv', 'rcv.detail_pengeluaran_id', '=', 'de.id')
            ->where('pe.unit_tujuan_id', $unitId)
            ->where('pe.jenis_penerima', 'unit_bisnis')
            ->where('pe.status', 'posted')
            ->whereRaw("LOWER(src_unit.nama) LIKE '%store%'")
            ->whereIn('de.barang_id', $barangIds)
            ->groupBy('de.barang_id')
            ->select('de.barang_id')
            ->selectRaw('COALESCE(SUM(CASE WHEN de.qty > COALESCE(rcv.received_qty, 0) THEN de.qty - COALESCE(rcv.received_qty, 0) ELSE 0 END), 0) AS total_pending_qty')
            ->pluck('total_pending_qty', 'barang_id');

        $formatQty = static fn (float $value): string => rtrim(rtrim(number_format($value, 4, ',', '.'), '0'), ',') ?: '0';
        $targetDays = self::DEFAULT_TARGET_DAYS;

        return $criticalStocks->map(static function (object $stock) use (
            $usageByBarang,
            $draftReceiptByBarang,
            $pendingStoreByBarang,
            $periodDays,
            $targetDays,
            $formatQty,
        ): array {
            $barangId = (int) $stock->barang_id;
            $qty = round((float) $stock->qty, 4);
            $min = $stock->minimum_stok !== null ? round((float) $stock->minimum_stok, 4) : 0.0;
            $max = $stock->maksimum_stok !== null ? round((float) $stock->maksimum_stok, 4) : 0.0;
            $usage = round((float) ($usageByBarang[$barangId] ?? 0), 4);
            $avgDailyUsage = $periodDays > 0 ? $usage / $periodDays : 0.0;
            $normalizedUsage = round($avgDailyUsage * $targetDays, 4);

            $inFlight = round(
                (float) ($draftReceiptByBarang[$barangId] ?? 0) + (float) ($pendingStoreByBarang[$barangId] ?? 0),
                4,
            );
            $effectiveQty = round($qty + $inFlight, 4);
            $target = $max > 0 ? $max : max($min, $normalizedUsage);
            $suggested = round(max(0.0, $target - $effectiveQty), 4);

            $notes = [match (true) {
                $qty <= 0 && $min > 0 => 'Stok habis & di bawah minimum',
                $qty <= 0 => 'Stok habis (minimum belum diatur)',
                default => 'Stok mencapai/di bawah batas minimum',
            }];

            if ($max > 0) {
                $notes[] = "target maksimum {$formatQty($max)}";
                if ($normalizedUsage > $max) {
                    $notes[] = "estimasi {$targetDays} hari ({$formatQty($normalizedUsage)}) melebihi maksimum";
                }
            } elseif ($normalizedUsage > 0 && $normalizedUsage >= $min) {
                $notes[] = "normalisasi {$targetDays} hari dari {$periodDays} hari ({$formatQty(round($avgDailyUsage, 4))}/hari)";
            }

            if ($inFlight > 0) {
                $notes[] = $suggested <= 0
                    ? "tertutup stok dalam perjalanan ({$formatQty($inFlight)})"
                    : "dikurangi in-flight {$formatQty($inFlight)}";
            }

            return [
                'barang_id' => $barangId,
                'kode' => (string) $stock->kode,
                'nama' => (string) $stock->nama,
                'kategori' => (string) ($stock->kategori ?? 'Umum'),
                'satuan' => (string) ($stock->satuan ?? '—'),
                'kondisi' => $qty <= 0 ? 'habis' : 'menipis',
                'qty_stok_saat_laporan' => $qty,
                'minimum_stok' => $min > 0 ? $min : null,
                'qty_pemakaian_periode' => $usage,
                'qty_in_flight' => $inFlight,
                'qty_rekomendasi' => $suggested,
                'estimasi_hpp' => round((float) ($stock->hpp_terakhir ?? 0), 6),
                'alasan' => implode(' · ', $notes),
            ];
        })->all();
    }

    /**
     * @return list<int>
     */
    private function activeRequestedBarangIds(int $unitId): array
    {
        $requests = DB::table('detail_rekomendasi_pengadaans as d')
            ->join('rekomendasi_pengadaans as r', 'r.id', '=', 'd.rekomendasi_id')
            ->where('r.unit_bisnis_id', $unitId)
            ->whereIn('r.status', ['draft', 'final'])
            ->select([
                'd.barang_id',
                'r.status',
                'r.finalized_at',
                'r.created_at',
            ])
            ->get();

        if ($requests->isEmpty()) {
            return [];
        }

        $barangIds = $requests->pluck('barang_id')->map(static fn ($id): int => (int) $id)->unique()->values()->all();

        $latestPostedReceipts = DB::table('detail_penerimaans as dp')
            ->join('penerimaans as p', 'p.id', '=', 'dp.penerimaan_id')
            ->where('p.unit_bisnis_id', $unitId)
            ->where('p.status', 'posted')
            ->whereIn('dp.barang_id', $barangIds)
            ->groupBy('dp.barang_id')
            ->select('dp.barang_id')
            ->selectRaw('MAX(COALESCE(p.posted_at, p.created_at)) AS last_received_at')
            ->pluck('last_received_at', 'barang_id');

        $excluded = [];
        foreach ($requests as $row) {
            $barangId = (int) $row->barang_id;
            if (isset($excluded[$barangId])) {
                continue;
            }

            if ($row->status === 'draft') {
                $excluded[$barangId] = $barangId;

                continue;
            }

            $requestTime = $row->finalized_at ?? $row->created_at;
            $lastReceived = $latestPostedReceipts[$barangId] ?? null;

            if ($lastReceived === null || $requestTime === null) {
                $excluded[$barangId] = $barangId;

                continue;
            }

            if (Carbon::parse((string) $requestTime)->greaterThanOrEqualTo(Carbon::parse((string) $lastReceived))) {
                $excluded[$barangId] = $barangId;
            }
        }

        return array_values($excluded);
    }

    private function nextDocumentNumber(string $tanggalLaporan): string
    {
        $prefix = 'REK-'.Carbon::parse($tanggalLaporan)->format('Ymd').'-';

        $latest = RekomendasiPengadaan::query()
            ->where('nomor_rekomendasi', 'like', $prefix.'%')
            ->lockForUpdate()
            ->orderByDesc('nomor_rekomendasi')
            ->value('nomor_rekomendasi');

        $nextSequence = 1;
        if (is_string($latest)) {
            $suffix = substr($latest, strlen($prefix));
            if (ctype_digit($suffix)) {
                $nextSequence = ((int) $suffix) + 1;
            }
        }

        return $prefix.str_pad((string) $nextSequence, 4, '0', STR_PAD_LEFT);
    }
}
