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
use App\Services\Shared\UnitBisnisContextResolver;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

final class TransaksiAdminGudangUmumQueryService
{
    public function __construct(
        private readonly TransaksiGudangUmumService $transaksiService,
        private readonly ?UnitBisnisContextResolver $unitResolver = null,
    ) {}

    public function penerimaanList(UnitBisnis $unit, array $filters): LengthAwarePaginator
    {
        return Penerimaan::query()
            ->with([
                'unitBisnis:id,nama',
                'supplier:id_supplier,nama',
                'pengeluaranStore:id,nomor_pengeluaran,tanggal_pengeluaran',
                'pelaksanaFisik:id,name',
                'pencatat:id,name',
                'postedBy:id,name',
                'details.barang:id,kode,nama,satuan_id,kategori_id',
                'details.barang.kategori:id_kategori,nama',
                'details.barang.satuan:id_satuan,nama',
                'details.satuan:id_satuan,nama',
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
                'unitBisnis:id,nama',
                'pencatat:id,name',
                'postedBy:id,name',
                'pelaksanaFisik:id,name',
                'details.barang:id,kode,nama,satuan_id,kategori_id',
                'details.barang.kategori:id_kategori,nama',
                'details.barang.satuan:id_satuan,nama',
                'details.satuan:id_satuan,nama',
                'details.divisiPeminta:id_divisi_peminta,nama',
            ])
            ->where('unit_bisnis_id', $unit->getKey())
            ->when($filters['q'] ?? null, function (Builder $query, string $search): void {
                $query->where(function (Builder $nested) use ($search): void {
                    $nested->where('nomor_pengeluaran', 'like', "%{$search}%")
                        ->orWhere('nomor_bukti_asal', 'like', "%{$search}%")
                        ->orWhere('catatan', 'like', "%{$search}%")
                        ->orWhereHas('details.barang', fn (Builder $barang) => $barang
                            ->where('kode', 'like', "%{$search}%")
                            ->orWhere('nama', 'like', "%{$search}%"))
                        ->orWhereHas('details.divisiPeminta', fn (Builder $division) => $division
                            ->where('nama', 'like', "%{$search}%"));
                });
            })
            ->when($filters['status'] ?? null, fn (Builder $query, string $status) => $query->where('status', $status))
            ->when($filters['divisi_id'] ?? null, fn (Builder $query, mixed $divisiId) => $query
                ->whereHas('details', fn (Builder $detail) => $detail->where('divisi_peminta_id', (int) $divisiId)))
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
        $barangs = $this->activeUnitItems($unit);
        $stockByBarang = DB::table('stoks')
            ->where('unit_bisnis_id', $unit->getKey())
            ->where('is_aktif', true)
            ->whereIn('barang_id', $barangs->modelKeys())
            ->pluck('qty', 'barang_id');

        $barangs->each(static function (Barang $barang) use ($stockByBarang): void {
            $barang->setAttribute('stok_tersedia', max(0.0, (float) ($stockByBarang[$barang->id] ?? 0)));
        });

        return [
            'barangs' => $barangs,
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
            ->with(['satuan:id_satuan,nama', 'kategori:id_kategori,nama'])
            ->where('is_aktif', true)
            ->whereHas('stoks', fn (Builder $query) => $query
                ->where('unit_bisnis_id', $unit->getKey())
                ->where('is_aktif', true))
            ->orderBy('nama')
            ->get(['id', 'kode', 'nama', 'satuan_id', 'kategori_id', 'harga_satuan']);
    }

    private function physicalOperators(UnitBisnis $unit)
    {
        $unitId = (int) $unit->getKey();
        $resolver = $this->unitResolver ?? app(UnitBisnisContextResolver::class);
        $candidateIds = DB::table('model_has_roles')
            ->join('roles', 'roles.id', '=', 'model_has_roles.role_id')
            ->whereIn('roles.name', ['Recording Gudang Umum', 'Admin Gudang Umum'])
            ->where('model_has_roles.model_type', (new User)->getMorphClass())
            ->pluck('model_has_roles.model_id')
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
            ->filter(static fn (User $candidate): bool => $resolver->userCanAccessUnit($candidate, $unitId, false))
            ->sortBy('name')
            ->values();
    }
}
