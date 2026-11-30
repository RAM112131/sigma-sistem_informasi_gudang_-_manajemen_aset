<?php

declare(strict_types=1);

namespace App\Services\AdminGu;

use App\Models\Barang;
use App\Models\Gudang;
use App\Models\PenerimaanUnit;
use App\Models\PengeluaranUnit;
use App\Models\TransferBarang;
use App\Services\Store\StokService;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

final class MonitoringService
{
    public function __construct(private readonly StokService $stokService) {}

    /**
     * @return array{records: LengthAwarePaginator, title: string, description: string}
     */
    public function receipts(Gudang $gudang, array $filters): array
    {
        $query = PenerimaanUnit::query()
            ->where('gudang_id', $gudang->getKey())
            ->with(['penerima:id,name', 'details:id,penerimaan_unit_id,nama_barang,qty_diterima,satuan'])
            ->when(($filters['status'] ?? '') !== '', fn ($query) => $query->where('status_verifikasi', $filters['status']))
            ->when(($filters['q'] ?? '') !== '', fn ($query) => $query->where(function ($search) use ($filters): void {
                $search->where('nomor_rcv', 'like', '%'.$filters['q'].'%')
                    ->orWhere('nama_supplier', 'like', '%'.$filters['q'].'%');
            }))
            ->when(($filters['tanggal_mulai'] ?? null) !== null, fn ($query) => $query->whereDate('tanggal_terima', '>=', $filters['tanggal_mulai']))
            ->when(($filters['tanggal_selesai'] ?? null) !== null, fn ($query) => $query->whereDate('tanggal_terima', '<=', $filters['tanggal_selesai']))
            ->orderByDesc('tanggal_terima')
            ->orderByDesc('id');

        return [
            'records' => $query->paginate((int) ($filters['per_page'] ?? 15))->withQueryString(),
            'title' => 'Monitoring Penerimaan Recording',
            'description' => 'Pantau penerimaan supplier yang dicatat Recording. Verifikasi dilakukan pada menu rekonsiliasi.',
        ];
    }

    /**
     * @return array{records: LengthAwarePaginator, title: string, description: string}
     */
    public function issues(Gudang $gudang, array $filters): array
    {
        $query = PengeluaranUnit::query()
            ->where('gudang_id', $gudang->getKey())
            ->with(['pencatat:id,name', 'details:id,pengeluaran_unit_id,nama_barang,qty,satuan'])
            ->when(($filters['status'] ?? '') !== '', fn ($query) => $query->where('status_verifikasi', $filters['status']))
            ->when(($filters['q'] ?? '') !== '', fn ($query) => $query->where(function ($search) use ($filters): void {
                $search->where('nomor_bpb', 'like', '%'.$filters['q'].'%')
                    ->orWhere('bagian_peminta', 'like', '%'.$filters['q'].'%');
            }))
            ->when(($filters['tanggal_mulai'] ?? null) !== null, fn ($query) => $query->whereDate('tanggal', '>=', $filters['tanggal_mulai']))
            ->when(($filters['tanggal_selesai'] ?? null) !== null, fn ($query) => $query->whereDate('tanggal', '<=', $filters['tanggal_selesai']))
            ->orderByDesc('tanggal')
            ->orderByDesc('id');

        return [
            'records' => $query->paginate((int) ($filters['per_page'] ?? 15))->withQueryString(),
            'title' => 'Monitoring Pengeluaran Recording',
            'description' => 'Pantau pengeluaran fisik yang dicatat Recording tanpa membuat transaksi ganda.',
        ];
    }

    /**
     * @return array{records: LengthAwarePaginator, title: string, description: string}
     */
    public function shipments(Gudang $gudang, array $filters): array
    {
        $query = TransferBarang::query()
            ->where('gudang_tujuan_id', $gudang->getKey())
            ->with([
                'gudangAsal:id,nama',
                'barang:id,kode,nama,satuan_id',
                'barang.satuan:id,nama',
                'permintaanBarang:id,nomor_pr',
            ])
            ->when(($filters['status'] ?? '') !== '', fn ($query) => $query->where('status', $filters['status']))
            ->when(($filters['q'] ?? '') !== '', fn ($query) => $query->where('nomor_sj', 'like', '%'.$filters['q'].'%'))
            ->when(($filters['tanggal_mulai'] ?? null) !== null, fn ($query) => $query->whereDate('dikirim_at', '>=', $filters['tanggal_mulai']))
            ->when(($filters['tanggal_selesai'] ?? null) !== null, fn ($query) => $query->whereDate('dikirim_at', '<=', $filters['tanggal_selesai']))
            ->orderByDesc('dikirim_at')
            ->orderByDesc('id');

        return [
            'records' => $query->paginate((int) ($filters['per_page'] ?? 15))->withQueryString(),
            'title' => 'Monitoring Pengiriman Store',
            'description' => 'Pantau pengiriman Store sampai konfirmasi penerimaan oleh Recording.',
        ];
    }

    /**
     * @return array{records: Collection, title: string, description: string}
     */
    public function minimumStock(Gudang $gudang, array $filters): array
    {
        $barangs = Barang::query()
            ->where('gudang_id', $gudang->getKey())
            ->where('is_aktif', true)
            ->where('minimum_stok', '>', 0)
            ->with(['kategori:id,nama', 'satuan:id,nama'])
            ->when(($filters['q'] ?? '') !== '', fn ($query) => $query->where(function ($search) use ($filters): void {
                $search->where('kode', 'like', '%'.$filters['q'].'%')
                    ->orWhere('nama', 'like', '%'.$filters['q'].'%');
            }))
            ->orderBy('nama')
            ->get(['id', 'kode', 'nama', 'minimum_stok', 'satuan_id', 'kategori_id']);

        $totals = $this->stokService->totals($barangs->modelKeys(), (int) $gudang->getKey());
        $records = $barangs->map(function (Barang $barang) use ($totals): array {
            $actual = max(0.0, (float) ($totals['awal'][$barang->getKey()] ?? 0)
                + (float) ($totals['masuk'][$barang->getKey()] ?? 0)
                - (float) ($totals['keluar'][$barang->getKey()] ?? 0));

            return [
                'barang' => $barang,
                'stok_aktual' => $actual,
                'selisih' => $actual - (int) $barang->minimum_stok,
                'status' => $actual <= 0 ? 'kritis' : ($actual <= (int) $barang->minimum_stok ? 'menipis' : 'aman'),
            ];
        })->filter(static fn (array $row): bool => $row['status'] !== 'aman')->values();

        return [
            'records' => $records,
            'title' => 'Monitoring Stok Minimum',
            'description' => 'Daftar barang yang berada di bawah atau sama dengan batas stok minimum.',
        ];
    }
}
