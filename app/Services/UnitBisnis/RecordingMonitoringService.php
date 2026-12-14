<?php

declare(strict_types=1);

namespace App\Services\UnitBisnis;

use App\Models\Barang;
use App\Models\DetailPengeluaran;
use App\Models\DivisiPeminta;
use App\Models\Pembelian;
use App\Models\Penerimaan;
use App\Models\Pengeluaran;
use App\Models\Stok;
use App\Models\TransferStok;
use App\Models\UnitBisnis;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

final class RecordingMonitoringService
{
    /**
     * Monitoring dashboard data for Recording GU (strictly qty/status only, no Rupiah/HPP).
     *
     * @return array<string, mixed>
     */
    public function getDashboardData(UnitBisnis $unit): array
    {
        $totalItems = Stok::query()->where('unit_bisnis_id', $unit->id)->count();
        $lowStockCount = Stok::query()
            ->where('unit_bisnis_id', $unit->id)
            ->whereColumn('qty', '<=', 'minimum_stok')
            ->where('minimum_stok', '>', 0)
            ->count();

        $recentPos = Pembelian::query()
            ->where('unit_bisnis_id', $unit->id)
            ->where('tujuan_type', 'internal_store')
            ->withCount('details')
            ->latest('tanggal')
            ->latest('id')
            ->limit(8)
            ->get();

        $incomingTransfers = TransferStok::query()
            ->with(['unitAsal:id,nama', 'pembelian:id,nomor_po'])
            ->withCount('details')
            ->where('unit_tujuan_id', $unit->id)
            ->latest('tanggal')
            ->limit(8)
            ->get();

        return [
            'unit' => $unit,
            'totalItems' => $totalItems,
            'lowStockCount' => $lowStockCount,
            'recentPos' => $recentPos,
            'incomingTransfers' => $incomingTransfers,
        ];
    }

    public function getPenerimaanMonitoring(UnitBisnis $unit): LengthAwarePaginator
    {
        return Penerimaan::query()
            ->with([
                'details:id,penerimaan_id,barang_id,qty_real,satuan_id',
                'details.barang:id,kode,nama',
                'details.satuan:id,nama',
                'supplier:id,nama',
                'pencatat:id,name',
                'pelaksanaFisik:id,name',
            ])
            ->where('unit_bisnis_id', $unit->id)
            ->latest('tanggal_penerimaan')
            ->latest('id')
            ->paginate(15);
    }

    public function getPengeluaranMonitoring(UnitBisnis $unit, ?User $user = null): LengthAwarePaginator
    {
        $allowedKategoris = $user?->allowedRecordingKategoriPenggunaan() ?? [];
        $allowedDivisiIds = $user?->allowedRecordingDivisiIds() ?? [];

        return Pengeluaran::query()
            ->with([
                'details:id,pengeluaran_id,barang_id,qty,satuan_id,divisi_peminta_id,kategori_penggunaan,keterangan_detail',
                'details.barang:id,kode,nama',
                'details.satuan:id,nama',
                'details.divisiPeminta:id,nama',
                'pencatat:id,name',
                'pelaksanaFisik:id,name',
            ])
            ->where('unit_bisnis_id', $unit->id)
            ->when(
                $allowedKategoris !== [] || $allowedDivisiIds !== [],
                static function ($query) use ($user, $allowedKategoris, $allowedDivisiIds): void {
                    $query->where(static function ($inner) use ($user, $allowedKategoris, $allowedDivisiIds): void {
                        if ($user !== null) {
                            $inner->where('dicatat_oleh', $user->id)
                                ->orWhere('pelaksana_fisik_id', $user->id);
                        }
                        $inner->orWhereHas('details', static function ($dq) use ($allowedKategoris, $allowedDivisiIds): void {
                            if ($allowedKategoris !== []) {
                                $dq->whereIn('kategori_penggunaan', $allowedKategoris);
                            }
                            if ($allowedDivisiIds !== []) {
                                $dq->whereIn('divisi_peminta_id', $allowedDivisiIds);
                            }
                        });
                    });
                }
            )
            ->latest('tanggal_pengeluaran')
            ->latest('id')
            ->paginate(15);
    }

    /**
     * @return array<string, mixed>
     */
    public function getPengeluaranFormData(UnitBisnis $unit, User $user): array
    {
        $allowedDivisiIds = $user->allowedRecordingDivisiIds();
        $allowedKategoris = $user->allowedRecordingKategoriPenggunaan();

        $allKategoriLabels = [
            'produksi' => 'Produksi',
            'teknisi' => 'Teknisi',
            'operasional' => 'Operasional',
            'lainnya' => 'Lainnya',
            'belum_diklasifikasikan' => 'Belum Diklasifikasi',
        ];

        $kategoriOptions = $allowedKategoris !== []
            ? array_intersect_key($allKategoriLabels, array_flip($allowedKategoris))
            : $allKategoriLabels;

        $divisis = DivisiPeminta::query()
            ->where('unit_bisnis_id', $unit->id)
            ->where('is_aktif', true)
            ->when($allowedDivisiIds !== [], static fn ($q) => $q->whereIn('id', $allowedDivisiIds))
            ->orderBy('nama')
            ->get(['id', 'kode', 'nama']);

        $barangs = Barang::query()
            ->with('satuan:id,nama,simbol')
            ->where('is_aktif', true)
            ->orderBy('nama')
            ->get(['id', 'kode', 'nama', 'satuan_id']);

        return [
            'divisis' => $divisis,
            'barangs' => $barangs,
            'kategoriOptions' => $kategoriOptions,
            'hasCustomScope' => $allowedDivisiIds !== [] || $allowedKategoris !== [],
        ];
    }

    /**
     * @param  array<string, mixed>  $validated
     */
    public function recordPengeluaranByRecording(UnitBisnis $unit, User $recordingUser, array $validated): Pengeluaran
    {
        $allowedDivisiIds = $recordingUser->allowedRecordingDivisiIds();
        $allowedKategoris = $recordingUser->allowedRecordingKategoriPenggunaan();
        $tanggal = Carbon::parse((string) $validated['tanggal_pengeluaran'])->toDateString();

        return DB::transaction(function () use (
            $unit,
            $recordingUser,
            $validated,
            $tanggal,
            $allowedDivisiIds,
            $allowedKategoris,
        ): Pengeluaran {
            $nomor = sprintf('BPB-REC-%s-%s', now()->format('Ymd'), strtoupper(substr(bin2hex(random_bytes(3)), 0, 5)));

            $header = Pengeluaran::query()->create([
                'nomor_pengeluaran' => $nomor,
                'unit_bisnis_id' => $unit->id,
                'tanggal_pengeluaran' => $tanggal,
                'sumber_pencatatan' => 'recording_lapangan',
                'nomor_bukti_asal' => $validated['nomor_bukti_asal'] ?? null,
                'tanggal_bukti_asal' => $tanggal,
                'pelaksana_fisik_id' => $recordingUser->id,
                'catatan' => $validated['catatan'] ?? null,
                'status' => 'menunggu_rekonsiliasi',
                'dicatat_oleh' => $recordingUser->id,
            ]);

            foreach ($validated['items'] as $item) {
                $divisiId = isset($item['divisi_peminta_id']) && $item['divisi_peminta_id'] !== ''
                    ? (int) $item['divisi_peminta_id']
                    : null;
                $kategori = (string) ($item['kategori_penggunaan'] ?? 'belum_diklasifikasikan');

                if ($allowedDivisiIds !== [] && ($divisiId === null || ! in_array($divisiId, $allowedDivisiIds, true))) {
                    throw new InvalidArgumentException('Divisi peminta berada di luar cakupan akun Recording Anda.');
                }

                if ($allowedKategoris !== [] && ! in_array($kategori, $allowedKategoris, true)) {
                    throw new InvalidArgumentException('Kategori penggunaan berada di luar cakupan akun Recording Anda.');
                }

                $barang = Barang::query()->whereKey((int) $item['barang_id'])->where('is_aktif', true)->firstOrFail();

                DetailPengeluaran::query()->create([
                    'pengeluaran_id' => $header->id,
                    'barang_id' => $barang->id,
                    'qty' => (float) $item['qty'],
                    'satuan_id' => $barang->satuan_id,
                    'divisi_peminta_id' => $divisiId,
                    'keterangan_detail' => $item['catatan'] ?? null,
                    'kategori_penggunaan' => $kategori,
                    'hpp_unit_saat_transaksi' => null,
                    'nilai_pengeluaran' => null,
                ]);
            }

            return $header->fresh(['details.barang', 'details.divisiPeminta']);
        });
    }
}
