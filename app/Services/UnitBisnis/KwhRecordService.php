<?php

declare(strict_types=1);

namespace App\Services\UnitBisnis;

use App\Models\KwhRecord;
use App\Models\UnitBisnis;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class KwhRecordService
{
    public function __construct(
        private readonly ?DailyHppCalculationService $dailyHppService = null,
    ) {}

    public function listForMonth(UnitBisnis $unit, string $bulan): array
    {
        $start = Carbon::createFromFormat('Y-m-d', $bulan.'-01')->startOfDay();
        $end = $start->copy()->endOfMonth()->toDateString();
        $unitId = (int) $unit->getKey();

        $records = KwhRecord::query()
            ->with(['pencatat:id,name', 'postedBy:id,name'])
            ->where('unit_bisnis_id', $unitId)
            ->whereBetween('tanggal_catat', [$start->toDateString(), $end])
            ->orderByDesc('tanggal_catat')
            ->get();

        $summaryRow = DB::table('kwh_records')
            ->where('unit_bisnis_id', $unitId)
            ->whereBetween('tanggal_catat', [$start->toDateString(), $end])
            ->selectRaw('COUNT(*) AS record_count')
            ->selectRaw("SUM(CASE WHEN status = 'posted' THEN 1 ELSE 0 END) AS posted_count")
            ->selectRaw('COALESCE(SUM(COALESCE(selisih_lwbp, 0)), 0) AS total_selisih_lwbp')
            ->selectRaw('COALESCE(SUM(COALESCE(selisih_wbp, 0)), 0) AS total_selisih_wbp')
            ->first();

        $latestReading = KwhRecord::query()
            ->where('unit_bisnis_id', $unitId)
            ->orderByDesc('tanggal_catat')
            ->first(['tanggal_catat', 'meter_lwbp', 'meter_wbp', 'ct_factor']);

        return [
            'records' => $records,
            'latestReading' => $latestReading,
            'summary' => [
                'record_count' => (int) ($summaryRow->record_count ?? 0),
                'posted_count' => (int) ($summaryRow->posted_count ?? 0),
                'total_selisih_lwbp' => round((float) ($summaryRow->total_selisih_lwbp ?? 0), 4),
                'total_selisih_wbp' => round((float) ($summaryRow->total_selisih_wbp ?? 0), 4),
            ],
        ];
    }

    /**
     * Save raw LWBP/WBP meter readings.
     * RG-05: tariff, tax (3%), and stamp-duty calculations stay disabled until workbook formulas are verified.
     */
    public function store(UnitBisnis $unit, User $actor, array $input): KwhRecord
    {
        $unitId = (int) $unit->getKey();
        $tanggal = Carbon::parse((string) $input['tanggal_catat'])->toDateString();
        $meterLwbp = isset($input['meter_lwbp']) && $input['meter_lwbp'] !== '' ? (float) $input['meter_lwbp'] : null;
        $meterWbp = isset($input['meter_wbp']) && $input['meter_wbp'] !== '' ? (float) $input['meter_wbp'] : null;

        if ($meterLwbp === null && $meterWbp === null) {
            throw ValidationException::withMessages([
                'meter_lwbp' => 'Isi minimal salah satu angka meter (LWBP atau WBP).',
            ]);
        }

        $hppService = $this->dailyHppService ?? app(DailyHppCalculationService::class);
        $hppService->assertPeriodOpen($unitId, $tanggal);

        return DB::transaction(function () use ($unitId, $actor, $tanggal, $meterLwbp, $meterWbp, $input, $hppService): KwhRecord {
            $existing = KwhRecord::query()
                ->where('unit_bisnis_id', $unitId)
                ->whereDate('tanggal_catat', $tanggal)
                ->lockForUpdate()
                ->first();

            if ($existing instanceof KwhRecord && $existing->status === 'posted') {
                throw ValidationException::withMessages([
                    'tanggal_catat' => "Pencatatan KWH tanggal {$tanggal} sudah berstatus posted dan tidak dapat ditimpa.",
                ]);
            }

            $selisihLwbp = $this->computeAndValidateReading(
                $unitId,
                $tanggal,
                'meter_lwbp',
                'LWBP',
                $meterLwbp,
                $existing?->meter_lwbp !== null ? (float) $existing->meter_lwbp : null,
                $hppService,
            );
            $selisihWbp = $this->computeAndValidateReading(
                $unitId,
                $tanggal,
                'meter_wbp',
                'WBP',
                $meterWbp,
                $existing?->meter_wbp !== null ? (float) $existing->meter_wbp : null,
                $hppService,
            );

            $payload = [
                'meter_lwbp' => $meterLwbp,
                'selisih_lwbp' => $selisihLwbp,
                'meter_wbp' => $meterWbp,
                'selisih_wbp' => $selisihWbp,
                'ct_factor' => isset($input['ct_factor']) && $input['ct_factor'] !== '' ? (float) $input['ct_factor'] : 1.00,
                'keterangan' => trim((string) ($input['keterangan'] ?? '')) ?: null,
                'dicatat_oleh' => $actor->getKey(),
                'status' => 'draft',
            ];

            if ($existing instanceof KwhRecord) {
                $existing->update($payload);
                $saved = $existing->fresh();
            } else {
                $saved = KwhRecord::query()->create([
                    'unit_bisnis_id' => $unitId,
                    'tanggal_catat' => $tanggal,
                    ...$payload,
                ]);
            }

            $this->recalculateNextReading($unitId, $tanggal, 'meter_lwbp', 'selisih_lwbp', $hppService);
            $this->recalculateNextReading($unitId, $tanggal, 'meter_wbp', 'selisih_wbp', $hppService);

            return $saved;
        }, attempts: 3);
    }

    public function post(UnitBisnis $unit, User $actor, KwhRecord $record): KwhRecord
    {
        return DB::transaction(function () use ($unit, $actor, $record): KwhRecord {
            $locked = KwhRecord::query()
                ->where('unit_bisnis_id', $unit->getKey())
                ->lockForUpdate()
                ->findOrFail($record->getKey());

            if ($locked->status === 'posted') {
                throw ValidationException::withMessages([
                    'status' => 'Pencatatan KWH ini sudah diposting.',
                ]);
            }

            $hppService = $this->dailyHppService ?? app(DailyHppCalculationService::class);
            $hppService->assertPeriodOpen((int) $unit->getKey(), $locked->tanggal_catat->toDateString());

            $locked->update([
                'status' => 'posted',
                'posted_by' => $actor->getKey(),
                'posted_at' => now(),
            ]);

            return $locked->fresh();
        }, attempts: 3);
    }

    private function computeAndValidateReading(
        int $unitId,
        string $tanggal,
        string $column,
        string $label,
        ?float $currentValue,
        ?float $existingValue,
        DailyHppCalculationService $hppService,
    ): ?float {
        $valueChanged = $currentValue !== null || $existingValue !== null
            ? ($currentValue === null || $existingValue === null || abs($currentValue - $existingValue) > 0.00001)
            : false;

        $next = $valueChanged
            ? KwhRecord::query()
                ->where('unit_bisnis_id', $unitId)
                ->whereDate('tanggal_catat', '>', $tanggal)
                ->whereNotNull($column)
                ->orderBy('tanggal_catat')
                ->lockForUpdate()
                ->first()
            : null;

        if ($next instanceof KwhRecord && $next->status === 'posted') {
            $nextDate = $next->tanggal_catat->toDateString();
            throw ValidationException::withMessages([
                'tanggal_catat' => "Tidak dapat menyisipkan atau mengubah bacaan {$label} tanggal {$tanggal} karena bacaan berikutnya ({$nextDate}) sudah berstatus posted.",
            ]);
        }

        if ($next instanceof KwhRecord) {
            $hppService->assertPeriodOpen($unitId, $next->tanggal_catat->toDateString());
        }

        if ($currentValue === null) {
            return null;
        }

        $previous = KwhRecord::query()
            ->where('unit_bisnis_id', $unitId)
            ->whereDate('tanggal_catat', '<', $tanggal)
            ->whereNotNull($column)
            ->orderByDesc('tanggal_catat')
            ->first();

        $selisih = null;
        if ($previous instanceof KwhRecord) {
            $selisih = round($currentValue - (float) $previous->getAttribute($column), 4);
            if ($selisih < 0) {
                throw ValidationException::withMessages([
                    $column => "Angka meter {$label} ({$currentValue}) lebih kecil dari bacaan sebelumnya ({$previous->getAttribute($column)} pada {$previous->tanggal_catat->format('d/m/Y')}).",
                ]);
            }
        }

        if ($next instanceof KwhRecord && (float) $next->getAttribute($column) < $currentValue) {
            throw ValidationException::withMessages([
                $column => "Angka meter {$label} ({$currentValue}) lebih besar dari bacaan berikutnya ({$next->getAttribute($column)} pada {$next->tanggal_catat->format('d/m/Y')}).",
            ]);
        }

        return $selisih;
    }

    private function recalculateNextReading(
        int $unitId,
        string $tanggal,
        string $column,
        string $deltaColumn,
        DailyHppCalculationService $hppService,
    ): void {
        $next = KwhRecord::query()
            ->where('unit_bisnis_id', $unitId)
            ->whereDate('tanggal_catat', '>', $tanggal)
            ->whereNotNull($column)
            ->orderBy('tanggal_catat')
            ->lockForUpdate()
            ->first();

        if (! $next instanceof KwhRecord) {
            return;
        }

        if ($next->status === 'posted') {
            return;
        }

        $nextDate = $next->tanggal_catat->toDateString();
        $hppService->assertPeriodOpen($unitId, $nextDate);

        $beforeNext = KwhRecord::query()
            ->where('unit_bisnis_id', $unitId)
            ->whereDate('tanggal_catat', '<', $nextDate)
            ->whereNotNull($column)
            ->orderByDesc('tanggal_catat')
            ->first();

        $nextDelta = $beforeNext instanceof KwhRecord
            ? round((float) $next->getAttribute($column) - (float) $beforeNext->getAttribute($column), 4)
            : null;

        $next->update([$deltaColumn => $nextDelta]);
    }
}
