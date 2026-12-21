<?php

declare(strict_types=1);

namespace App\Services\MasterData;

use App\Models\DivisiPeminta;
use App\Models\UnitBisnis;
use App\Models\User;
use App\Services\SemanticSearchService;
use App\Services\Shared\UnitBisnisContextResolver;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class DivisiPemintaService
{
    public function __construct(
        private readonly ?SemanticSearchService $semanticSearch = null,
        private readonly ?UnitBisnisContextResolver $unitResolver = null,
    ) {}

    public function getPageData(
        string $search = '',
        ?string $selectedPeriod = null,
        ?string $status = null,
        ?User $user = null,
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

        $accessibleUnitIds = $this->accessibleUnitIds($user);
        $areas = $this->areaListing($monthStart, $monthEnd, $search, $status, $accessibleUnitIds);

        $orphanedAreaSummary = $this->orphanedAreaSummary($monthStart, $monthEnd);

        $unitQuery = UnitBisnis::query()->aktif()->orderBy('nama');
        if ($accessibleUnitIds !== null) {
            $unitQuery->whereIn('id', $accessibleUnitIds);
        }

        return [
            'areas' => $areas,
            'orphanedAreaNames' => $orphanedAreaSummary['names'],
            'orphanedAreaCount' => $orphanedAreaSummary['count'],
            'areaMonthLabel' => $periodStart->locale('id')->translatedFormat('F Y'),
            'areaPeriods' => $areaPeriods,
            'selectedAreaPeriod' => $selectedPeriod,
            'unitBisnisList' => $unitQuery->get(['id', 'nama']),
        ];
    }

    public function create(string $name, int $unitBisnisId, ?string $keterangan = null): DivisiPeminta
    {
        return DB::transaction(function () use ($name, $unitBisnisId, $keterangan): DivisiPeminta {
            $normalizedName = mb_strtolower(trim($name));
            $existingArea = DivisiPeminta::query()
                ->where('unit_bisnis_id', $unitBisnisId)
                ->whereRaw('LOWER(TRIM(nama)) = ?', [$normalizedName])
                ->lockForUpdate()
                ->first();

            if ($existingArea instanceof DivisiPeminta) {
                throw ValidationException::withMessages([
                    'nama' => 'Nama area atau peminta tersebut sudah terdaftar di unit bisnis ini.',
                ]);
            }

            $area = DivisiPeminta::query()->create([
                'unit_bisnis_id' => $unitBisnisId,
                'nama' => trim($name),
                'keterangan' => $this->normalizeKeterangan($keterangan),
                'is_aktif' => true,
            ]);

            $this->linkLegacyTransactions($area);

            return $area;
        }, attempts: 3);
    }

    public function update(
        DivisiPeminta $area,
        string $name,
        int $unitBisnisId,
        ?string $keterangan = null,
    ): DivisiPeminta {
        return DB::transaction(function () use ($area, $name, $unitBisnisId, $keterangan): DivisiPeminta {
            $normalizedName = mb_strtolower(trim($name));
            $duplicate = DivisiPeminta::query()
                ->where('unit_bisnis_id', $unitBisnisId)
                ->where($area->getKeyName(), '!=', $area->getKey())
                ->whereRaw('LOWER(TRIM(nama)) = ?', [$normalizedName])
                ->lockForUpdate()
                ->exists();

            if ($duplicate) {
                throw ValidationException::withMessages([
                    'nama' => 'Nama area atau peminta tersebut sudah terdaftar di unit bisnis ini.',
                ]);
            }

            $area->update([
                'unit_bisnis_id' => $unitBisnisId,
                'nama' => trim($name),
                'keterangan' => $this->normalizeKeterangan($keterangan),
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

    public function findOrCreateForRecording(string $name, int $unitBisnisId): DivisiPeminta
    {
        $normalizedName = mb_strtolower(trim($name));
        $area = DivisiPeminta::query()
            ->where('unit_bisnis_id', $unitBisnisId)
            ->whereRaw('LOWER(TRIM(nama)) = ?', [$normalizedName])
            ->lockForUpdate()
            ->first();

        if (! $area instanceof DivisiPeminta) {
            $area = DivisiPeminta::query()->create([
                'unit_bisnis_id' => $unitBisnisId,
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
        ?array $accessibleUnitIds = null,
    ): LengthAwarePaginator {
        $query = DB::table('divisi_pemintas as area')
            ->leftJoin('unit_bisnis as ub', 'ub.id', '=', 'area.unit_bisnis_id')
            ->leftJoin('detail_pengeluarans as detail', 'detail.divisi_peminta_id', '=', 'area.id_divisi_peminta')
            ->leftJoin('pengeluarans as issue', function (JoinClause $join) use ($monthStart, $monthEnd): void {
                $join->on('issue.id', '=', 'detail.pengeluaran_id')
                    ->whereBetween('issue.tanggal_pengeluaran', [$monthStart, $monthEnd]);
            })
            ->when($status !== null && $status !== '', fn ($query) => $query->where('area.is_aktif', (bool) $status))
            ->when($accessibleUnitIds !== null, fn ($query) => $query->whereIn('area.unit_bisnis_id', $accessibleUnitIds));

        if ($search !== '') {
            ($this->semanticSearch ?? app(SemanticSearchService::class))
                ->applyTextSearchColumns($query, $search, ['area.nama', 'area.keterangan']);
        }

        return $query
            ->select([
                'area.id_divisi_peminta',
                'area.unit_bisnis_id',
                'ub.nama as unit_bisnis_nama',
                'area.nama',
                'area.keterangan',
                'area.is_aktif',
            ])
            ->selectRaw('COUNT(DISTINCT issue.id) AS request_count')
            ->selectRaw('COALESCE(SUM(detail.nilai_pengeluaran), 0) AS expenditure_total')
            ->groupBy([
                'area.id_divisi_peminta',
                'area.unit_bisnis_id',
                'ub.nama',
                'area.nama',
                'area.keterangan',
                'area.is_aktif',
            ])
            ->orderByDesc('request_count')
            ->orderBy('area.nama')
            ->paginate(20)
            ->withQueryString();
    }

    /**
     * @return array<int, int>|null Null means no unit restriction (e.g. Super Admin).
     */
    private function accessibleUnitIds(?User $user): ?array
    {
        if (! $user instanceof User) {
            return null;
        }

        if ($user->hasAnyRole(['Super Admin', 'super_admin'])) {
            return null;
        }

        return ($this->unitResolver ?? app(UnitBisnisContextResolver::class))->assignedUnitIds($user);
    }

    private function normalizeKeterangan(?string $keterangan): ?string
    {
        $value = trim((string) $keterangan);

        return $value !== '' ? $value : null;
    }

    private function orphanedAreaSummary(string $monthStart, string $monthEnd): array
    {
        return [
            'names' => collect(),
            'count' => 0,
        ];
    }

    private function linkLegacyTransactions(DivisiPeminta $area): void {}
}
