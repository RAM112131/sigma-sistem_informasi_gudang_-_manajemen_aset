<?php

declare(strict_types=1);

namespace App\Services\UnitBisnis;

use App\Models\Barang;
use App\Models\DivisiPeminta;
use App\Models\Penerimaan;
use App\Models\Pengeluaran;
use App\Models\Supplier;
use App\Models\UnitBisnis;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

final class TransaksiAdminGudangUmumQueryService
{
    public function __construct(
        private readonly TransaksiGudangUmumService $transaksiService,
    ) {}

    public function penerimaanList(UnitBisnis $unit, array $filters): LengthAwarePaginator
    {
        return Penerimaan::query()
            ->with([
                'supplier:id_supplier,nama',
                'pencatat:id,name',
                'postedBy:id,name',
                'details.barang:id,kode,nama,satuan_id',
                'details.barang.satuan:id_satuan,nama',
            ])
            ->where('unit_bisnis_id', $unit->getKey())
            ->when($filters['q'] ?? null, function (Builder $query, string $search): void {
                $query->where(function (Builder $nested) use ($search): void {
                    $nested->where('nomor_penerimaan', 'like', "%{$search}%")
                        ->orWhere('nomor_po_eksternal', 'like', "%{$search}%")
                        ->orWhereHas('supplier', fn (Builder $supplier) => $supplier->where('nama', 'like', "%{$search}%"))
                        ->orWhereHas('details.barang', fn (Builder $barang) => $barang
                            ->where('kode', 'like', "%{$search}%")
                            ->orWhere('nama', 'like', "%{$search}%"));
                });
            })
            ->when($filters['status'] ?? null, fn (Builder $query, string $status) => $query->where('status', $status))
            ->when($filters['sumber'] ?? null, fn (Builder $query, string $source) => $query->where('sumber_penerimaan', $source))
            ->when($filters['dari'] ?? null, fn (Builder $query, string $date) => $query->whereDate('tanggal_penerimaan', '>=', $date))
            ->when($filters['sampai'] ?? null, fn (Builder $query, string $date) => $query->whereDate('tanggal_penerimaan', '<=', $date))
            ->orderByDesc('tanggal_penerimaan')
            ->orderByDesc('id')
            ->paginate(20)
            ->withQueryString();
    }

    public function pengeluaranList(UnitBisnis $unit, array $filters): LengthAwarePaginator
    {
        return Pengeluaran::query()
            ->with([
                'pencatat:id,name',
                'postedBy:id,name',
                'details.barang:id,kode,nama,satuan_id',
                'details.barang.satuan:id_satuan,nama',
                'details.divisiPeminta:id_divisi_peminta,nama',
            ])
            ->where('unit_bisnis_id', $unit->getKey())
            ->when($filters['q'] ?? null, function (Builder $query, string $search): void {
                $query->where(function (Builder $nested) use ($search): void {
                    $nested->where('nomor_pengeluaran', 'like', "%{$search}%")
                        ->orWhere('nomor_bukti_asal', 'like', "%{$search}%")
                        ->orWhereHas('details.barang', fn (Builder $barang) => $barang
                            ->where('kode', 'like', "%{$search}%")
                            ->orWhere('nama', 'like', "%{$search}%"))
                        ->orWhereHas('details.divisiPeminta', fn (Builder $division) => $division
                            ->where('nama', 'like', "%{$search}%"));
                });
            })
            ->when($filters['status'] ?? null, fn (Builder $query, string $status) => $query->where('status', $status))
            ->when($filters['dari'] ?? null, fn (Builder $query, string $date) => $query->whereDate('tanggal_pengeluaran', '>=', $date))
            ->when($filters['sampai'] ?? null, fn (Builder $query, string $date) => $query->whereDate('tanggal_pengeluaran', '<=', $date))
            ->orderByDesc('tanggal_pengeluaran')
            ->orderByDesc('id')
            ->paginate(20)
            ->withQueryString();
    }

    public function storeQueue(UnitBisnis $unit)
    {
        return $this->transaksiService->getPendingStorePengeluarans($unit);
    }

    public function receiptFormData(UnitBisnis $unit): array
    {
        return [
            'suppliers' => Supplier::query()
                ->where('is_aktif', true)
                ->orderBy('nama')
                ->get(['id_supplier', 'nama']),
            'barangs' => $this->activeUnitItems($unit),
            'pelaksanaFisiks' => $this->physicalOperators($unit),
        ];
    }

    public function issueFormData(UnitBisnis $unit): array
    {
        return [
            'barangs' => $this->activeUnitItems($unit),
            'divisis' => DivisiPeminta::query()
                ->where('unit_bisnis_id', $unit->getKey())
                ->where('is_aktif', true)
                ->orderBy('nama')
                ->get(['id_divisi_peminta', 'nama']),
            'pelaksanaFisiks' => $this->physicalOperators($unit),
        ];
    }

    private function activeUnitItems(UnitBisnis $unit)
    {
        return Barang::query()
            ->with('satuan:id_satuan,nama')
            ->where('is_aktif', true)
            ->whereHas('stoks', fn (Builder $query) => $query
                ->where('unit_bisnis_id', $unit->getKey())
                ->where('is_aktif', true))
            ->orderBy('nama')
            ->get(['id', 'kode', 'nama', 'satuan_id', 'harga_satuan']);
    }

    private function physicalOperators(UnitBisnis $unit)
    {
        $unitId = (int) $unit->getKey();
        $roleRows = DB::table('model_has_roles')
            ->join('roles', 'roles.id', '=', 'model_has_roles.role_id')
            ->whereIn('roles.name', ['Recording Gudang Umum', 'Admin Gudang Umum'])
            ->where('model_has_roles.model_type', (new User)->getMorphClass())
            ->where(static function ($query) use ($unitId): void {
                $query->where('model_has_roles.unit_bisnis_id', $unitId)
                    ->orWhereNull('model_has_roles.unit_bisnis_id');
            })
            ->get(['model_has_roles.model_id', 'model_has_roles.unit_bisnis_id']);

        $explicitUnitUserIds = $roleRows
            ->where('unit_bisnis_id', $unitId)
            ->pluck('model_id')
            ->map(static fn (mixed $id): int => (int) $id)
            ->all();

        $candidateIds = $roleRows
            ->pluck('model_id')
            ->map(static fn (mixed $id): int => (int) $id)
            ->unique()
            ->values()
            ->all();

        if ($candidateIds === []) {
            return collect();
        }

        return User::query()
            ->where('is_aktif', true)
            ->whereIn('id', $candidateIds)
            ->get(['id', 'name', 'unit_bisnis_ids'])
            ->filter(static function (User $candidate) use ($unitId, $explicitUnitUserIds): bool {
                if (in_array((int) $candidate->getKey(), $explicitUnitUserIds, true)) {
                    return true;
                }

                $assignedIds = is_array($candidate->unit_bisnis_ids)
                    ? array_map(static fn (mixed $id): int => (int) $id, $candidate->unit_bisnis_ids)
                    : [];

                return in_array($unitId, $assignedIds, true);
            })
            ->sortBy('name')
            ->values();
    }
}
