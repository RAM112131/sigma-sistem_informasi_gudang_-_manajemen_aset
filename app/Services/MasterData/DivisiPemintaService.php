<?php

declare(strict_types=1);

namespace App\Services\MasterData;

use App\Models\DivisiPeminta;
use App\Models\PengeluaranUnit;
use App\Models\UnitBisnis;
use App\Services\SemanticSearchService;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class DivisiPemintaService
{
    public function __construct(
        private readonly ?SemanticSearchService $semanticSearch = null,
    ) {}

    /**
     * @return array{
     *     areas: LengthAwarePaginator,
     *     orphanedAreaNames: Collection<int, object>,
     *     orphanedAreaCount: int,
     *     areaMonthLabel: string,
     *     areaPeriods: Collection<int, array{value: string, label: string}>,
     *     selectedAreaPeriod: string
     * }
     */
    public function getPageData(
        string $search = '',
        ?string $selectedPeriod = null,
        ?string $status = null,
    ): array {
        $selectedPeriod ??= now()->format('Y-m');
        $periodStart = CarbonImmutable::parse($selectedPeriod.'-01')->startOfMonth();
        $monthStart = $periodStart->toDateString();
        $monthEnd = $periodStart->endOfMonth()->toDateString();
        $areaPeriods = collect(range(0, 11))
            ->map(static function (int $monthsAgo): array {
                $month = CarbonImmutable::now()->startOfMonth()->subMonths($monthsAgo);

                return [
                    'value' => $month->format('Y-m'),
                    'label' => $month->locale('id')->translatedFormat('F Y'),
                ];
            });

        if (! $areaPeriods->contains('value', $selectedPeriod)) {
            $areaPeriods->push([
                'value' => $selectedPeriod,
                'label' => $periodStart->locale('id')->translatedFormat('F Y'),
            ]);
            $areaPeriods = $areaPeriods->sortByDesc('value')->values();
        }

        $areas = $this->areaListing($monthStart, $monthEnd, $search, $status);

        if ($areas->getCollection()->isNotEmpty()) {
            $spellings = PengeluaranUnit::query()
                ->whereIn('divisi_peminta_id', $areas->getCollection()->pluck('id'))
                ->select(['divisi_peminta_id', 'bagian_peminta'])
                ->distinct()
                ->get()
                ->groupBy('divisi_peminta_id');

            foreach ($areas as $area) {
                $canonicalName = mb_strtolower(trim((string) $area->nama));
                $area->known_spellings = ($spellings->get($area->id) ?? collect())
                    ->pluck('bagian_peminta')
                    ->filter(static fn (string $name): bool => mb_strtolower(trim($name)) !== $canonicalName)
                    ->unique()
                    ->values();
            }
        }

        $orphanedAreaSummary = $this->orphanedAreaSummary($monthStart, $monthEnd);

        return [
            'areas' => $areas,
            'orphanedAreaNames' => $orphanedAreaSummary['names'],
            'orphanedAreaCount' => $orphanedAreaSummary['count'],
            'areaMonthLabel' => $periodStart->locale('id')->translatedFormat('F Y'),
            'areaPeriods' => $areaPeriods,
            'selectedAreaPeriod' => $selectedPeriod,
            'unitBisnisList' => UnitBisnis::query()->aktif()->orderBy('nama')->get(['id', 'nama']),
        ];
    }

    public function create(string $name, ?int $unitBisnisId = null): DivisiPeminta
    {
        return DB::transaction(function () use ($name, $unitBisnisId): DivisiPeminta {
            $normalizedName = mb_strtolower(trim($name));
            $existingArea = DivisiPeminta::query()
                ->whereRaw('LOWER(TRIM(nama)) = ?', [$normalizedName])
                ->lockForUpdate()
                ->first();

            if ($existingArea instanceof DivisiPeminta) {
                throw ValidationException::withMessages([
                    'nama' => 'Nama area atau peminta tersebut sudah terdaftar.',
                ]);
            }

            $area = DivisiPeminta::query()->create([
                'unit_bisnis_id' => $unitBisnisId,
                'nama' => trim($name),
                'is_aktif' => true,
            ]);

            $this->linkLegacyTransactions($area);

            return $area;
        }, attempts: 3);
    }

    public function update(DivisiPeminta $area, string $name, ?int $unitBisnisId = null): DivisiPeminta
    {
        return DB::transaction(function () use ($area, $name, $unitBisnisId): DivisiPeminta {
            $normalizedName = mb_strtolower(trim($name));
            $duplicate = DivisiPeminta::query()
                ->where('id', '!=', $area->getKey())
                ->whereRaw('LOWER(TRIM(nama)) = ?', [$normalizedName])
                ->lockForUpdate()
                ->exists();

            if ($duplicate) {
                throw ValidationException::withMessages([
                    'nama' => 'Nama area atau peminta tersebut sudah terdaftar.',
                ]);
            }

            $area->update([
                'unit_bisnis_id' => $unitBisnisId,
                'nama' => trim($name),
            ]);
            $this->linkLegacyTransactions($area);

            return $area->fresh();
        }, attempts: 3);
    }

    public function toggle(DivisiPeminta $area): DivisiPeminta
    {
        DB::transaction(function () use ($area): void {
            $area->update(['is_aktif' => ! $area->is_aktif]);
        });

        return $area->refresh();
    }

    public function delete(DivisiPeminta $area): void
    {
        DB::transaction(function () use ($area): void {
            $area->delete();
        });
    }

    public function findOrCreateForRecording(string $name): DivisiPeminta
    {
        $normalizedName = mb_strtolower(trim($name));
        $area = DivisiPeminta::query()
            ->whereRaw('LOWER(TRIM(nama)) = ?', [$normalizedName])
            ->lockForUpdate()
            ->first();

        if (! $area instanceof DivisiPeminta) {
            $area = DivisiPeminta::query()->create([
                'nama' => trim($name),
                'is_aktif' => true,
            ]);
        } elseif (! $area->is_aktif) {
            $area->update(['is_aktif' => true]);
        }

        $this->linkLegacyTransactions($area);

        return $area;
    }

    private function areaListing(
        string $monthStart,
        string $monthEnd,
        string $search,
        ?string $status = null,
    ): LengthAwarePaginator {
        $query = DB::table('divisi_pemintas as area')
            ->leftJoin('unit_bisnis as ub', 'ub.id', '=', 'area.unit_bisnis_id')
            ->leftJoin('pengeluaran_units as issue', function (JoinClause $join) use ($monthStart, $monthEnd): void {
                $join->whereBetween('issue.tanggal', [$monthStart, $monthEnd])
                    ->where(function (JoinClause $join): void {
                        $join->on('issue.divisi_peminta_id', '=', 'area.id')
                            ->orWhereRaw('(issue.divisi_peminta_id IS NULL AND LOWER(TRIM(issue.bagian_peminta)) = LOWER(TRIM(area.nama)))');
                    });
            })
            ->leftJoin('pengeluaran_unit_details as detail', 'detail.pengeluaran_unit_id', '=', 'issue.id')
            ->when($status !== null && $status !== '', fn ($query) => $query->where('area.is_aktif', (bool) $status));

        if ($search !== '') {
            ($this->semanticSearch ?? app(SemanticSearchService::class))
                ->applyTextSearchColumns($query, $search, ['area.nama', 'area.kode']);
        }

        return $query
            ->select([
                'area.id',
                'area.unit_bisnis_id',
                'ub.nama as unit_bisnis_nama',
                'area.nama',
                'area.kode',
                'area.is_aktif',
            ])
            ->selectRaw('COUNT(DISTINCT issue.id) AS request_count')
            ->selectRaw('COALESCE(SUM(detail.subtotal_nilai), 0) AS expenditure_total')
            ->groupBy([
                'area.id',
                'area.unit_bisnis_id',
                'ub.nama',
                'area.nama',
                'area.kode',
                'area.is_aktif',
            ])
            ->orderByDesc('request_count')
            ->orderBy('area.nama')
            ->paginate(20)
            ->withQueryString();
    }

    /**
     * @return array{names: Collection<int, object>, count: int}
     */
    private function orphanedAreaSummary(string $monthStart, string $monthEnd): array
    {
        $names = DB::table('pengeluaran_units as issue')
            ->whereBetween('issue.tanggal', [$monthStart, $monthEnd])
            ->whereNotExists(function ($query): void {
                $query->selectRaw('1')
                    ->from('divisi_pemintas as area')
                    ->where(function ($query): void {
                        $query->whereColumn('area.id', 'issue.divisi_peminta_id')
                            ->orWhere(function ($query): void {
                                $query->whereNull('issue.divisi_peminta_id')
                                    ->whereRaw('LOWER(TRIM(area.nama)) = LOWER(TRIM(issue.bagian_peminta))');
                            });
                    });
            })
            ->selectRaw('TRIM(issue.bagian_peminta) AS nama, COUNT(*) AS request_count, COUNT(*) OVER () AS orphaned_count')
            ->groupBy('issue.bagian_peminta')
            ->orderByDesc('request_count')
            ->limit(5)
            ->get();

        return [
            'names' => $names,
            'count' => (int) ($names->first()->orphaned_count ?? 0),
        ];
    }

    private function linkLegacyTransactions(DivisiPeminta $area): void
    {
        PengeluaranUnit::query()
            ->whereNull('divisi_peminta_id')
            ->whereRaw('LOWER(TRIM(bagian_peminta)) = ?', [mb_strtolower(trim($area->nama))])
            ->update(['divisi_peminta_id' => $area->getKey()]);
    }
}
