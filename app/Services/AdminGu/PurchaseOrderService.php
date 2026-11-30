<?php

declare(strict_types=1);

namespace App\Services\AdminGu;

use App\Models\Barang;
use App\Models\Gudang;
use App\Models\PermintaanBarang;
use App\Models\PurchaseOrder;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class PurchaseOrderService
{
    /**
     * @return array{
     *     orders: LengthAwarePaginator,
     *     storeRequests: LengthAwarePaginator,
     *     status: string,
     *     jenis: string,
     *     search: string
     * }
     */
    public function pageData(Gudang $gudang, array $filters): array
    {
        $status = (string) ($filters['status'] ?? 'semua');
        $jenis = (string) ($filters['jenis'] ?? 'semua');
        $search = trim((string) ($filters['q'] ?? ''));
        $perPage = (int) ($filters['per_page'] ?? 15);

        $orders = PurchaseOrder::query()
            ->where('gudang_id', $gudang->getKey())
            ->when($jenis === 'supplier', fn ($query) => $query->where('jenis', 'supplier'))
            ->when($jenis === 'store', fn ($query) => $query->whereRaw('1 = 0'))
            ->when($status !== 'semua', fn ($query) => $query->where('status', $status))
            ->when($search !== '', fn ($query) => $query->where(function ($query) use ($search): void {
                $query->where('nomor_po', 'like', "%{$search}%")
                    ->orWhereHas('supplier', fn ($supplier) => $supplier->where('nama', 'like', "%{$search}%"));
            }))
            ->with([
                'supplier:id,nama',
                'pembuat:id,name',
            ])
            ->withCount('details')
            ->orderByDesc('tanggal')
            ->orderByDesc('id')
            ->paginate($perPage, ['*'], 'po_page')
            ->withQueryString();

        $storeRequests = PermintaanBarang::query()
            ->where('gudang_peminta_id', $gudang->getKey())
            ->when($jenis === 'supplier', fn ($query) => $query->whereRaw('1 = 0'))
            ->when($status !== 'semua', function ($query) use ($status): void {
                $mapped = match ($status) {
                    'menunggu_approval' => ['baru'],
                    'disetujui' => ['diproses', 'dikirim'],
                    'selesai' => ['selesai'],
                    'ditolak' => ['ditolak'],
                    default => [],
                };
                if ($mapped === []) {
                    $query->whereRaw('1 = 0');
                } else {
                    $query->whereIn('status', $mapped);
                }
            })
            ->when($search !== '', fn ($query) => $query->where('nomor_pr', 'like', "%{$search}%"))
            ->with(['details:id,permintaan_barang_id,barang_id,qty_diminta,qty_diproses', 'peminta:id,name'])
            ->withCount('details')
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate($perPage, ['*'], 'store_page')
            ->withQueryString();

        return compact('orders', 'storeRequests', 'status', 'jenis', 'search');
    }

    /**
     * @return array{gudang: Gudang, suppliers: EloquentCollection, barangs: EloquentCollection}
     */
    public function createPageData(Gudang $gudang): array
    {
        return [
            'gudang' => $gudang,
            'suppliers' => Supplier::query()
                ->forGudang((int) $gudang->getKey())
                ->where('is_aktif', true)
                ->orderBy('nama')
                ->get(['id', 'kode', 'nama']),
            'barangs' => Barang::query()
                ->where('gudang_id', $gudang->getKey())
                ->where('is_aktif', true)
                ->with(['satuan:id,nama'])
                ->orderBy('nama')
                ->get(['id', 'kode', 'nama', 'satuan_id', 'harga_satuan']),
        ];
    }

    public function createSupplierOrder(User $user, Gudang $gudang, array $validated): PurchaseOrder
    {
        $supplier = Supplier::query()
            ->forGudang((int) $gudang->getKey())
            ->whereKey($validated['supplier_id'])
            ->where('is_aktif', true)
            ->first();

        abort_unless($supplier instanceof Supplier, 422, 'Supplier tidak tersedia pada gudang aktif.');

        $barangIds = collect($validated['items'])->pluck('barang_id')->map(fn ($id): int => (int) $id);
        $barangs = Barang::query()
            ->where('gudang_id', $gudang->getKey())
            ->where('is_aktif', true)
            ->whereIn('id', $barangIds)
            ->with('satuan:id,nama')
            ->get()
            ->keyBy('id');

        if ($barangs->count() !== $barangIds->count()) {
            throw ValidationException::withMessages([
                'items' => 'Barang harus berasal dari gudang aktif.',
            ]);
        }

        return DB::transaction(function () use ($user, $gudang, $supplier, $barangs, $validated): PurchaseOrder {
            $order = PurchaseOrder::create([
                'nomor_po' => $this->nextNumber($gudang),
                'gudang_id' => $gudang->getKey(),
                'supplier_id' => $supplier->getKey(),
                'jenis' => 'supplier',
                'status' => 'menunggu_approval',
                'tanggal' => $validated['tanggal'],
                'catatan' => $validated['catatan'] ?? null,
                'dibuat_oleh' => $user->getKey(),
            ]);

            foreach ($validated['items'] as $item) {
                $barang = $barangs->get((int) $item['barang_id']);
                $quantity = round((float) $item['qty'], 3);
                $price = round((float) ($item['harga_satuan'] ?? $barang->harga_satuan ?? 0), 2);
                $order->details()->create([
                    'barang_id' => $barang->getKey(),
                    'kode_barang' => $barang->kode,
                    'nama_barang' => $barang->nama,
                    'satuan' => $barang->satuan?->nama,
                    'qty' => $quantity,
                    'harga_satuan' => $price,
                    'subtotal' => round($quantity * $price, 2),
                    'catatan' => $item['catatan'] ?? null,
                ]);
            }

            return $order->load(['details', 'supplier', 'pembuat']);
        }, attempts: 3);
    }

    public function findForGudang(PurchaseOrder $order, Gudang $gudang): PurchaseOrder
    {
        abort_unless((int) $order->gudang_id === (int) $gudang->getKey(), 404);

        return $order->load([
            'supplier:id,kode,nama,kontak,telepon,email,alamat',
            'details.barang:id,kode,nama,satuan_id',
            'details.barang.satuan:id,nama',
            'pembuat:id,name',
        ]);
    }

    private function nextNumber(Gudang $gudang): string
    {
        $date = now()->format('Ymd');
        $prefix = 'PO-'.strtoupper(Str::limit((string) ($gudang->kode ?: 'GU'), 8, '')).'-'.$date.'-';
        $sequence = PurchaseOrder::query()->where('nomor_po', 'like', $prefix.'%')->count() + 1;

        return $prefix.str_pad((string) $sequence, 4, '0', STR_PAD_LEFT);
    }
}
