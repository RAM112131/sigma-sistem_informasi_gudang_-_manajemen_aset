<?php

declare(strict_types=1);

namespace App\Services\Svp;

use App\Models\Barang;
use App\Models\DetailPembelian;
use App\Models\Pembelian;
use App\Models\Supplier;
use App\Models\UnitBisnis;
use App\Models\User;
use App\Services\SuperAdmin\ActivityLogService;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

final class SvpPoService
{
    public function __construct(
        private readonly ActivityLogService $activityLogService,
    ) {}

    /**
     * @return array{
     *     counts: array{diajukan: int, disetujui: int, ditolak: int, total: int},
     *     pending_pos: Collection<int, Pembelian>
     * }
     */
    public function getDashboardData(): array
    {
        $counts = [
            'diajukan' => Pembelian::query()->where('status', 'DIAJUKAN')->count(),
            'disetujui' => Pembelian::query()->where('status', 'DISETUJUI')->count(),
            'ditolak' => Pembelian::query()->where('status', 'DITOLAK')->count(),
            'total' => Pembelian::query()->count(),
        ];

        $pendingPos = Pembelian::query()
            ->with(['unitBisnis:id,nama', 'tujuanUnitBisnis:id,nama', 'supplier:id,nama', 'pembuat:id,name'])
            ->withCount('details')
            ->where('status', 'DIAJUKAN')
            ->latest('tanggal')
            ->limit(10)
            ->get();

        return [
            'counts' => $counts,
            'pending_pos' => $pendingPos,
        ];
    }

    /**
     * @return Collection<int, UnitBisnis>
     */
    public function listActiveUnits(): Collection
    {
        return UnitBisnis::query()
            ->where('is_aktif', true)
            ->orderBy('nama')
            ->get(['id', 'nama']);
    }

    /**
     * @return array{
     *     unit: UnitBisnis,
     *     isRecordingGu: bool,
     *     revisiDari: ?Pembelian,
     *     barangs: Collection<int, Barang>,
     *     suppliers: Collection<int, Supplier>
     * }
     */
    public function getUnitCreateFormData(UnitBisnis $unit, User $user, ?int $revisiDariId = null): array
    {
        $isRecordingGu = $user->hasRole('Recording Gudang Umum')
            && ! $user->hasAnyRole(['Admin Gudang Umum', 'Super Admin', 'super_admin']);

        $revisiDari = $revisiDariId !== null && $revisiDariId > 0
            ? Pembelian::query()->with('details')->where('unit_bisnis_id', $unit->id)->find($revisiDariId)
            : null;

        return [
            'unit' => $unit,
            'isRecordingGu' => $isRecordingGu,
            'revisiDari' => $revisiDari,
            'barangs' => Barang::query()
                ->with('satuan:id,nama')
                ->where('is_aktif', true)
                ->orderBy('nama')
                ->get(['id', 'kode', 'nama', 'satuan_id']),
            'suppliers' => Supplier::query()
                ->where('is_aktif', true)
                ->orderBy('nama')
                ->get(['id', 'nama']),
        ];
    }

    /**
     * @param  array{status?: string|null, unit_bisnis_id?: int|null, search?: string|null}  $filters
     */
    public function listPurchaseOrders(array $filters): LengthAwarePaginator
    {
        return Pembelian::query()
            ->with(['unitBisnis:id,nama', 'tujuanUnitBisnis:id,nama', 'supplier:id,nama', 'pembuat:id,name', 'approver:id,name'])
            ->withCount('details')
            ->when(
                ! empty($filters['status']),
                static fn ($query) => $query->where('status', (string) $filters['status'])
            )
            ->when(
                ! empty($filters['unit_bisnis_id']),
                static fn ($query) => $query->where('unit_bisnis_id', (int) $filters['unit_bisnis_id'])
            )
            ->when(
                ! empty($filters['search']),
                static function ($query) use ($filters): void {
                    $term = '%'.trim((string) $filters['search']).'%';
                    $query->where(static function ($inner) use ($term): void {
                        $inner->where('nomor_po', 'like', $term)
                            ->orWhereHas('supplier', static fn ($sq) => $sq->where('nama', 'like', $term));
                    });
                }
            )
            ->latest('tanggal')
            ->latest('id')
            ->paginate(15)
            ->withQueryString();
    }

    public function listUnitPurchaseOrders(UnitBisnis $unit, ?string $status = null): LengthAwarePaginator
    {
        return Pembelian::query()
            ->with(['pembuat:id,name', 'approver:id,name', 'supplier:id,nama', 'tujuanUnitBisnis:id,nama', 'transfers:id,pembelian_id,nomor_sj,status'])
            ->withCount('details')
            ->where('unit_bisnis_id', $unit->id)
            ->when($status !== null && $status !== '', static fn ($q) => $q->where('status', $status))
            ->latest('tanggal')
            ->latest('id')
            ->paginate(15)
            ->withQueryString();
    }

    public function submitDraft(Pembelian $pembelian, UnitBisnis $unit): Pembelian
    {
        if ((int) $pembelian->unit_bisnis_id !== (int) $unit->id) {
            throw new InvalidArgumentException('PO tidak berasal dari unit bisnis ini.');
        }

        if ($pembelian->status !== 'DRAFT') {
            throw new InvalidArgumentException('Hanya PO berstatus DRAFT yang dapat diajukan ke SVP. PO yang ditolak bersifat final; gunakan Buat Revisi.');
        }

        $pembelian->update([
            'status' => 'DIAJUKAN',
            'submitted_at' => now(),
            'decision_note' => null,
        ]);

        return $pembelian->fresh() ?? $pembelian;
    }

    public function getPurchaseOrderDetail(Pembelian $pembelian): Pembelian
    {
        return $pembelian->loadMissing([
            'unitBisnis:id,nama',
            'tujuanUnitBisnis:id,nama',
            'supplier:id,nama',
            'pembuat:id,name',
            'approver:id,name',
            'revisiDari:id,nomor_po',
            'details.barang:id,kode,nama,satuan_id',
            'details.barang.satuan:id,nama',
        ]);
    }

    public function approve(
        Pembelian $pembelian,
        User $svp,
        string $catatan,
        ?string $ipAddress = null,
        ?string $userAgent = null,
    ): Pembelian {
        if ($pembelian->status !== 'DIAJUKAN') {
            throw new InvalidArgumentException('Hanya PO berstatus DIAJUKAN yang dapat disetujui.');
        }

        $decisionNote = trim($catatan);
        if ($decisionNote === '') {
            throw new InvalidArgumentException('Catatan keputusan wajib diisi saat menyetujui PO.');
        }

        return DB::transaction(function () use ($pembelian, $svp, $decisionNote, $ipAddress, $userAgent): Pembelian {
            $before = ['status' => $pembelian->status];

            $pembelian->update([
                'status' => 'DISETUJUI',
                'approved_by' => $svp->id,
                'approved_at' => now(),
                'decision_note' => $decisionNote,
            ]);

            $this->activityLogService->recordAccessChange(
                $svp,
                'svp.po.approve',
                $pembelian,
                $before,
                ['status' => 'DISETUJUI', 'decision_note' => $decisionNote],
                $ipAddress,
                $userAgent,
                "SVP menyetujui PO {$pembelian->nomor_po}",
            );

            return $pembelian->fresh(['unitBisnis', 'approver', 'details']) ?? $pembelian;
        });
    }

    public function reject(
        Pembelian $pembelian,
        User $svp,
        string $alasanPenolakan,
        ?string $ipAddress = null,
        ?string $userAgent = null,
    ): Pembelian {
        if ($pembelian->status !== 'DIAJUKAN') {
            throw new InvalidArgumentException('Hanya PO berstatus DIAJUKAN yang dapat ditolak.');
        }

        return DB::transaction(function () use ($pembelian, $svp, $alasanPenolakan, $ipAddress, $userAgent): Pembelian {
            $before = ['status' => $pembelian->status];

            $pembelian->update([
                'status' => 'DITOLAK',
                'approved_by' => $svp->id,
                'approved_at' => now(),
                'decision_note' => $alasanPenolakan,
            ]);

            $this->activityLogService->recordAccessChange(
                $svp,
                'svp.po.reject',
                $pembelian,
                $before,
                ['status' => 'DITOLAK', 'decision_note' => $alasanPenolakan],
                $ipAddress,
                $userAgent,
                "SVP menolak PO {$pembelian->nomor_po}",
            );

            return $pembelian->fresh(['unitBisnis', 'approver', 'details']) ?? $pembelian;
        });
    }

    /**
     * Create a PO GU (DRAFT or DIAJUKAN). Recording GU may only create internal_store POs.
     *
     * @param  array{
     *     tanggal: string,
     *     tujuan_type: string,
     *     supplier_id?: int|null,
     *     alasan?: string|null,
     *     catatan?: string|null,
     *     submit?: bool,
     *     revisi_dari_id?: int|null,
     *     items: list<array{barang_id: int, qty_diminta: float|int|string, estimasi_harga?: float|int|string|null, catatan?: string|null}>
     * }  $validated
     */
    public function createPoGu(UnitBisnis $unit, User $creator, array $validated): Pembelian
    {
        $isRecordingGu = $creator->hasRole('Recording Gudang Umum')
            && ! $creator->hasAnyRole(['Admin Gudang Umum', 'Super Admin', 'super_admin']);

        if ($isRecordingGu && $validated['tujuan_type'] !== 'internal_store') {
            throw new InvalidArgumentException('Recording GU hanya dapat membuat PO ke Internal Store.');
        }

        return DB::transaction(static function () use ($unit, $creator, $validated): Pembelian {
            $storeUnit = $validated['tujuan_type'] === 'internal_store'
                ? UnitBisnis::query()->whereRaw("LOWER(nama) LIKE '%store%'")->orderBy('id')->first()
                : null;

            $nomorPo = sprintf('PO-%s-%s', now()->format('Ymd'), strtoupper(substr(bin2hex(random_bytes(3)), 0, 5)));

            $pembelian = Pembelian::query()->create([
                'unit_bisnis_id' => $unit->id,
                'nomor_po' => $nomorPo,
                'tanggal' => $validated['tanggal'],
                'tujuan_type' => $validated['tujuan_type'],
                'tujuan_unit_bisnis_id' => $storeUnit?->id,
                'supplier_id' => $validated['tujuan_type'] === 'external_supplier' ? ($validated['supplier_id'] ?? null) : null,
                'alasan' => $validated['alasan'] ?? null,
                'status' => ! empty($validated['submit']) ? 'DIAJUKAN' : 'DRAFT',
                'revisi_dari_id' => $validated['revisi_dari_id'] ?? null,
                'catatan' => $validated['catatan'] ?? null,
                'dibuat_oleh' => $creator->id,
            ]);

            foreach ($validated['items'] as $item) {
                DetailPembelian::query()->create([
                    'pembelian_id' => $pembelian->id,
                    'barang_id' => (int) $item['barang_id'],
                    'qty_diminta' => (float) $item['qty_diminta'],
                    'qty_diterima' => 0,
                    'estimasi_harga' => isset($item['estimasi_harga']) ? (float) $item['estimasi_harga'] : 0,
                    'catatan' => $item['catatan'] ?? null,
                ]);
            }

            return $pembelian->load(['unitBisnis', 'details.barang']);
        });
    }
}
