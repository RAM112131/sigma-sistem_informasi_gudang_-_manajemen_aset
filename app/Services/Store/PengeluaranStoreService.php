<?php

declare(strict_types=1);

namespace App\Services\Store;

use App\Models\Barang;
use App\Models\DetailPengeluaran;
use App\Models\DivisiPeminta;
use App\Models\MutasiStok;
use App\Models\Pengeluaran;
use App\Models\Stok;
use App\Models\UnitBisnis;
use App\Models\User;
use App\Services\Inventory\StockLedgerService;
use App\Services\SemanticSearchService;
use App\Support\Authorization\PermissionAccess;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final readonly class PengeluaranStoreService
{
    public function __construct(
        private SemanticSearchService $semanticSearch,
        private ?StockLedgerService $stockLedgerService = null,
    ) {}

    public function canCreate(User $user): bool
    {
        return PermissionAccess::allows($user, ['store_pengeluaran.create', 'store.distribusi']);
    }

    public function canPost(User $user): bool
    {
        return PermissionAccess::allows($user, [
            'store_pengeluaran.create',
            'store_pengeluaran.update',
            'store.distribusi',
        ]);
    }

    private function storeHppByBarangId(Collection|array $barangIds, ?int $unitBisnisId = null): Collection
    {
        $ids = collect($barangIds)->unique()->filter()->values();
        if ($ids->isEmpty() || $unitBisnisId === null) {
            return collect();
        }

        return Stok::query()
            ->where('unit_bisnis_id', $unitBisnisId)
            ->whereIn('barang_id', $ids)
            ->where('is_aktif', true)
            ->pluck('hpp_terakhir', 'barang_id')
            ->map(static fn (mixed $hpp): float => (float) ($hpp ?? 0));
    }

    public function availableStock(Collection|array $barangIds, ?int $unitBisnisId = null): Collection
    {
        $ids = collect($barangIds)->unique()->filter()->values();
        if ($ids->isEmpty()) {
            return collect();
        }

        if ($unitBisnisId === null) {
            return $ids->mapWithKeys(static fn ($barangId): array => [$barangId => 0]);
        }

        $stocks = Stok::query()
            ->where('unit_bisnis_id', $unitBisnisId)
            ->whereIn('barang_id', $ids)
            ->where('is_aktif', true)
            ->pluck('qty', 'barang_id');

        $draftReservations = DetailPengeluaran::query()
            ->join('pengeluarans as p', 'p.id', '=', 'detail_pengeluarans.pengeluaran_id')
            ->where('p.unit_bisnis_id', $unitBisnisId)
            ->where('p.status', 'draft')
            ->whereIn('detail_pengeluarans.barang_id', $ids)
            ->select('detail_pengeluarans.barang_id')
            ->selectRaw('SUM(detail_pengeluarans.qty) AS total')
            ->groupBy('detail_pengeluarans.barang_id')
            ->pluck('total', 'detail_pengeluarans.barang_id');

        return $ids->mapWithKeys(static function ($barangId) use ($stocks, $draftReservations): array {
            $physicalStock = max(0.0, (float) ($stocks[$barangId] ?? 0));
            $reserved = max(0.0, (float) ($draftReservations[$barangId] ?? 0));

            return [$barangId => max(0.0, $physicalStock - $reserved)];
        });
    }

    public function getFormData(?int $unitBisnisId = null): array
    {
        $unitUsers = User::query()
            ->where('is_aktif', true)
            ->orderBy('name')
            ->get(['id', 'name']);

        $tujuanUnits = UnitBisnis::query()
            ->where('is_aktif', true)
            ->when(
                $unitBisnisId !== null,
                static fn ($query) => $query->whereKeyNot($unitBisnisId),
            )
            ->orderBy('nama')
            ->get(['id', 'nama']);

        $divisis = DivisiPeminta::query()
            ->where('is_aktif', true)
            ->when(
                $unitBisnisId !== null,
                static fn ($query) => $query->where('unit_bisnis_id', $unitBisnisId),
            )
            ->orderBy('nama')
            ->get(['id_divisi_peminta', 'nama']);

        return [
            'unitUsers' => $unitUsers,
            'tujuanUnits' => $tujuanUnits,
            'divisis' => $divisis,
            'nomorKeluar' => $this->generateNomorKeluar($unitBisnisId),
        ];
    }

    public function getHistoriListing(array $filters, int $perPage = 15, ?int $unitBisnisId = null): LengthAwarePaginator
    {
        $search = trim((string) ($filters['search'] ?? ''));
        $status = trim((string) ($filters['status'] ?? ''));
        $tglAwal = $filters['tgl_awal'] ?? null;
        $tglAkhir = $filters['tgl_akhir'] ?? null;

        $query = Pengeluaran::query()
            ->with([
                'unitTujuan:id,nama',
                'pencatat:id,name',
                'pelaksanaFisik:id,name',
                'details.barang:id,kode,nama,satuan_id,kategori_id',
                'details.barang.satuan:id_satuan,nama',
                'details.barang.kategori:id_kategori,nama',
                'details.satuan:id_satuan,nama',
                'details.divisiPeminta:id_divisi_peminta,nama',
            ])
            ->when(
                $unitBisnisId === null,
                static fn ($query) => $query->whereRaw('1 = 0'),
                static fn ($query) => $query->where('unit_bisnis_id', $unitBisnisId),
            );

        if ($status !== '') {
            $query->whereRaw('LOWER(status) = ?', [strtolower($status)]);
        }

        if ($search !== '') {
            $term = '%'.$search.'%';
            $query->where(static function ($inner) use ($term): void {
                $inner->where('nomor_pengeluaran', 'like', $term)
                    ->orWhere('nomor_bukti_asal', 'like', $term)
                    ->orWhere('catatan', 'like', $term)
                    ->orWhereHas('unitTujuan', static fn ($uq) => $uq->where('nama', 'like', $term))
                    ->orWhereHas('details.barang', static fn ($bq) => $bq
                        ->where('nama', 'like', $term)
                        ->orWhere('kode', 'like', $term));
            });
        }

        if (! empty($tglAwal)) {
            $query->whereDate('tanggal_pengeluaran', '>=', $tglAwal);
        }

        if (! empty($tglAkhir)) {
            $query->whereDate('tanggal_pengeluaran', '<=', $tglAkhir);
        }

        return $query
            ->orderByDesc('tanggal_pengeluaran')
            ->orderByDesc('id')
            ->paginate($perPage)
            ->withQueryString();
    }

    public function searchBarang(string $term, int $limit = 20, ?int $unitBisnisId = null): Collection
    {
        $query = Barang::query()
            ->where('is_aktif', true)
            ->with(['satuan:id_satuan,nama', 'kategori:id_kategori,nama']);

        if ($term !== '') {
            $this->semanticSearch->apply($query, 'barangs', $term, 'q');
        }

        $barangs = $query->limit($limit)
            ->get(['id', 'kode', 'nama', 'satuan_id', 'kategori_id']);

        $availableStock = $this->availableStock($barangs->pluck('id'), $unitBisnisId);
        $hppByBarang = $this->storeHppByBarangId($barangs->pluck('id'), $unitBisnisId);

        return $barangs->map(static fn (Barang $barang): array => [
            'id' => $barang->id,
            'kode' => $barang->kode,
            'nama' => $barang->nama,
            'kategori' => $barang->kategori?->nama,
            'satuan' => $barang->satuan?->nama,
            'stok_tersedia' => (float) ($availableStock[$barang->id] ?? 0),
            'harga_satuan' => (float) ($hppByBarang[$barang->id] ?? 0),
        ]);
    }

    public function createPengeluaran(array $validated, ?int $userId = null, ?int $unitBisnisId = null): string
    {
        $storeUnit = $this->findStoreUnit($unitBisnisId);
        abort_if(! $storeUnit instanceof UnitBisnis, 422, 'Unit Store tidak ditemukan.');

        $nomorKeluar = ! empty($validated['nomor_pengeluaran'] ?? $validated['nomor_keluar'] ?? null)
            ? strtoupper(trim((string) ($validated['nomor_pengeluaran'] ?? $validated['nomor_keluar'])))
            : $this->generateNomorKeluar($storeUnit->id);

        $jenisPenerima = (string) ($validated['jenis_penerima'] ?? 'karyawan');
        $status = (string) ($validated['status'] ?? 'posted');
        $shouldPost = $status === 'posted';

        DB::transaction(function () use ($validated, $nomorKeluar, $storeUnit, $userId, $jenisPenerima, $status, $shouldPost): void {
            $tanggal = Carbon::parse((string) ($validated['tanggal_pengeluaran'] ?? now()->toDateString()))->toDateString();
            $catatan = trim((string) ($validated['catatan'] ?? ''));

            $penerimaNama = trim((string) ($validated['pemohon'] ?? $validated['nama_penerima'] ?? ''));
            if ($jenisPenerima === 'karyawan') {
                if ($penerimaNama === '') {
                    throw ValidationException::withMessages([
                        'pemohon' => 'Nama penerima karyawan wajib diisi.',
                    ]);
                }
                if (! str_contains($catatan, 'Penerima:')) {
                    $catatan = trim("Penerima: {$penerimaNama}".($catatan !== '' ? " | {$catatan}" : ''));
                }
            }

            $unitTujuan = null;
            if ($jenisPenerima === 'unit_bisnis') {
                $unitTujuan = UnitBisnis::query()
                    ->whereKey((int) ($validated['unit_tujuan_id'] ?? 0))
                    ->where('is_aktif', true)
                    ->first();

                if (! $unitTujuan instanceof UnitBisnis || (int) $unitTujuan->id === (int) $storeUnit->id) {
                    throw ValidationException::withMessages([
                        'unit_tujuan_id' => 'Unit tujuan pengeluaran tidak valid.',
                    ]);
                }
            }

            $prepared = [];
            foreach ((array) ($validated['items'] ?? []) as $item) {
                $qty = (float) ($item['qty'] ?? 0);
                if ($qty <= 0) {
                    continue;
                }

                $barang = Barang::query()
                    ->whereKey((int) $item['barang_id'])
                    ->where('is_aktif', true)
                    ->firstOrFail();

                $stok = Stok::query()
                    ->where('unit_bisnis_id', $storeUnit->id)
                    ->where('barang_id', $barang->id)
                    ->lockForUpdate()
                    ->first();

                if (! $stok instanceof Stok || ! $stok->is_aktif) {
                    throw ValidationException::withMessages([
                        'items' => "Barang '{$barang->nama}' belum tersedia di stok unit {$storeUnit->nama}.",
                    ]);
                }

                $saldo = (float) $stok->qty;
                if (! $shouldPost) {
                    $reserved = (float) DetailPengeluaran::query()
                        ->join('pengeluarans as p', 'p.id', '=', 'detail_pengeluarans.pengeluaran_id')
                        ->where('p.unit_bisnis_id', $storeUnit->id)
                        ->where('p.status', 'draft')
                        ->where('detail_pengeluarans.barang_id', $barang->id)
                        ->sum('detail_pengeluarans.qty');
                    $saldo = max(0.0, $saldo - $reserved);
                }

                if ($saldo + 0.0001 < $qty) {
                    throw ValidationException::withMessages([
                        'items' => "Stok Store tidak mencukupi untuk {$barang->nama} (tersedia {$saldo}, diminta {$qty}).",
                    ]);
                }

                $divisiId = null;
                if ($jenisPenerima === 'divisi') {
                    $divisiId = (int) ($item['divisi_peminta_id'] ?? 0);
                    $validDivisi = $divisiId > 0 && DivisiPeminta::query()
                        ->whereKey($divisiId)
                        ->where('unit_bisnis_id', $storeUnit->id)
                        ->where('is_aktif', true)
                        ->exists();

                    if (! $validDivisi) {
                        throw ValidationException::withMessages([
                            'items' => 'Divisi/area penerima wajib dipilih untuk pengeluaran ke divisi.',
                        ]);
                    }
                }

                $prepared[] = [
                    'barang' => $barang,
                    'qty' => $qty,
                    'satuan_id' => $item['satuan_id'] ?? $barang->satuan_id,
                    'divisi_peminta_id' => $divisiId,
                    'kategori_penggunaan' => (string) ($item['kategori_penggunaan'] ?? 'belum_diklasifikasikan'),
                    'keterangan_detail' => $item['keterangan_detail'] ?? $item['catatan'] ?? null,
                    'hpp_unit' => (float) ($stok->hpp_terakhir ?? 0),
                ];
            }

            if ($prepared === []) {
                throw ValidationException::withMessages([
                    'items' => 'Masukkan minimal satu barang dengan jumlah lebih dari 0.',
                ]);
            }

            $header = Pengeluaran::query()->create([
                'nomor_pengeluaran' => $nomorKeluar,
                'unit_bisnis_id' => $storeUnit->id,
                'jenis_penerima' => $jenisPenerima,
                'unit_tujuan_id' => $unitTujuan?->id,
                'hpp_unit_snapshot' => $prepared[0]['hpp_unit'],
                'tanggal_pengeluaran' => $tanggal,
                'sumber_pencatatan' => $validated['sumber_pencatatan'] ?? 'dokumen_internal',
                'nomor_bukti_asal' => $validated['nomor_bukti_asal'] ?? null,
                'tanggal_bukti_asal' => $validated['tanggal_bukti_asal'] ?? null,
                'pelaksana_fisik_id' => $validated['pelaksana_fisik_id'] ?? null,
                'catatan' => $catatan !== '' ? $catatan : null,
                'status' => $status,
                'dicatat_oleh' => $userId,
                'posted_by' => $shouldPost ? $userId : null,
                'posted_at' => $shouldPost ? now() : null,
            ]);

            $ledger = $this->stockLedgerService ?? app(StockLedgerService::class);
            $tujuanLabel = $unitTujuan?->nama ?? ($penerimaNama !== '' ? $penerimaNama : 'Internal Store');

            foreach ($prepared as $item) {
                $barang = $item['barang'];
                $qty = $item['qty'];
                $hppUnit = $item['hpp_unit'];

                $detail = DetailPengeluaran::query()->create([
                    'pengeluaran_id' => $header->id,
                    'barang_id' => $barang->id,
                    'qty' => $qty,
                    'satuan_id' => $item['satuan_id'],
                    'divisi_peminta_id' => $item['divisi_peminta_id'],
                    'keterangan_detail' => $item['keterangan_detail'],
                    'kategori_penggunaan' => $item['kategori_penggunaan'],
                    'hpp_unit_snapshot' => $hppUnit,
                    'hpp_unit_saat_transaksi' => $hppUnit,
                    'nilai_pengeluaran' => round($qty * $hppUnit, 4),
                ]);

                if ($shouldPost) {
                    $ledger->recordOutgoingStock(
                        unit: $storeUnit,
                        barang: $barang,
                        qty: $qty,
                        jenisMutasi: MutasiStok::JENIS_KELUAR,
                        tanggal: $tanggal,
                        referensiType: Pengeluaran::class,
                        referensiId: $header->id,
                        catatan: "Pengeluaran Store ({$header->nomor_pengeluaran}) - {$tujuanLabel}",
                        userId: $userId,
                        referensiDetailId: $detail->id,
                    );
                }
            }
        });

        return $nomorKeluar;
    }

    public function postDraft(Pengeluaran $pengeluaran, ?int $userId = null, ?int $unitBisnisId = null): Pengeluaran
    {
        $storeUnit = $this->findStoreUnit($unitBisnisId);
        abort_if(! $storeUnit instanceof UnitBisnis, 422, 'Unit Store tidak ditemukan.');

        return DB::transaction(function () use ($pengeluaran, $storeUnit, $userId): Pengeluaran {
            $locked = Pengeluaran::query()
                ->with([
                    'details.barang',
                    'details.divisiPeminta:id_divisi_peminta,nama',
                    'unitTujuan:id,nama',
                ])
                ->whereKey($pengeluaran->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ((int) $locked->unit_bisnis_id !== (int) $storeUnit->id || $locked->status !== 'draft') {
                throw new \InvalidArgumentException('Hanya draft pengeluaran milik unit Store ini yang dapat diposting.');
            }

            $tanggal = Carbon::parse((string) $locked->tanggal_pengeluaran)->toDateString();
            $ledger = $this->stockLedgerService ?? app(StockLedgerService::class);
            $firstHpp = null;

            foreach ($locked->details as $detail) {
                if (! ($detail->barang instanceof Barang)) {
                    continue;
                }

                $stok = Stok::query()
                    ->where('unit_bisnis_id', $storeUnit->id)
                    ->where('barang_id', $detail->barang_id)
                    ->lockForUpdate()
                    ->first();

                $saldo = $stok instanceof Stok ? (float) $stok->qty : 0.0;
                if (! $stok instanceof Stok || ! $stok->is_aktif || $saldo + 0.0001 < (float) $detail->qty) {
                    throw ValidationException::withMessages([
                        'items' => "Stok Store tidak mencukupi untuk {$detail->barang->nama} (tersedia {$saldo}, diminta {$detail->qty}).",
                    ]);
                }

                $hppUnit = (float) ($stok->hpp_terakhir ?? 0);
                $firstHpp ??= $hppUnit;

                $detail->update([
                    'hpp_unit_snapshot' => $hppUnit,
                    'hpp_unit_saat_transaksi' => $hppUnit,
                    'nilai_pengeluaran' => round((float) $detail->qty * $hppUnit, 4),
                ]);

                $ledger->recordOutgoingStock(
                    unit: $storeUnit,
                    barang: $detail->barang,
                    qty: (float) $detail->qty,
                    jenisMutasi: MutasiStok::JENIS_KELUAR,
                    tanggal: $tanggal,
                    referensiType: Pengeluaran::class,
                    referensiId: $locked->id,
                    catatan: "Pengeluaran Store ({$locked->nomor_pengeluaran}) - {$locked->penerimaLabel()}",
                    userId: $userId,
                    referensiDetailId: $detail->id,
                );
            }

            $locked->update([
                'hpp_unit_snapshot' => $firstHpp ?? $locked->hpp_unit_snapshot,
                'status' => 'posted',
                'posted_by' => $userId,
                'posted_at' => now(),
            ]);

            return $locked->fresh(['details.barang', 'unitTujuan']);
        });
    }

    public function getPrintDocument(string $target, ?int $unitBisnisId = null): ?array
    {
        if ($unitBisnisId === null) {
            return null;
        }

        $issue = Pengeluaran::query()
            ->where('unit_bisnis_id', $unitBisnisId)
            ->where('nomor_pengeluaran', 'LIKE', $target.'%')
            ->with([
                'unitBisnis:id,nama',
                'unitTujuan:id,nama',
                'pencatat:id,name',
                'pelaksanaFisik:id,name',
                'details.barang:id,kode,nama,satuan_id,kategori_id',
                'details.barang.satuan:id_satuan,nama',
                'details.barang.kategori:id_kategori,nama',
                'details.divisiPeminta:id_divisi_peminta,nama',
            ])
            ->first();

        if (! $issue instanceof Pengeluaran) {
            return null;
        }

        return [
            'nomorKeluar' => $issue->nomor_pengeluaran,
            'waktu' => ($issue->tanggal_pengeluaran ?? $issue->created_at)?->translatedFormat('d F Y') ?? '—',
            'nomorPr' => null,
            'isLangsung' => true,
            'showKepada' => true,
            'petugas' => $issue->pelaksanaFisik?->name ?? $issue->pencatat?->name ?? 'Admin Store',
            'tujuan' => $issue->penerimaLabel(),
            'pemohon' => $issue->penerimaLabel(),
            'catatan' => $issue->catatan ?? '',
            'totalJenis' => $issue->details->count(),
            'totalQty' => (float) $issue->details->sum('qty'),
            'items' => $issue->details->values()->map(static function (DetailPengeluaran $it, int $idx): array {
                $hargaSatuan = (float) ($it->hpp_unit_snapshot ?? $it->hpp_unit_saat_transaksi ?? 0);
                $totalHarga = (float) ($it->nilai_pengeluaran ?? round((float) $it->qty * $hargaSatuan, 4));

                return [
                    'no' => $idx + 1,
                    'kode' => $it->barang?->kode ?? '—',
                    'nama' => $it->barang?->nama ?? '—',
                    'kategori' => $it->barang?->kategori?->nama ?? '—',
                    'satuan' => $it->barang?->satuan?->nama ?? '—',
                    'qty' => (float) $it->qty,
                    'harga_satuan' => $hargaSatuan,
                    'total_harga' => $totalHarga,
                ];
            })->all(),
        ];
    }

    public function generateNomorKeluar(?int $unitBisnisId = null): string
    {
        $date = now()->format('dmY');
        $rand = str_pad((string) random_int(100, 999), 3, '0', STR_PAD_LEFT);
        $prefix = 'OUT-STR-'.$date;

        $todayCount = Pengeluaran::query()
            ->where('nomor_pengeluaran', 'like', $prefix.'%')
            ->when(
                $unitBisnisId !== null,
                static fn ($query) => $query->where('unit_bisnis_id', $unitBisnisId),
                static fn ($query) => $query->whereRaw('1 = 0'),
            )
            ->count();

        $seq = str_pad((string) ($todayCount + 1), 4, '0', STR_PAD_LEFT);

        return $prefix.$rand.'-'.$seq;
    }

    private function findStoreUnit(?int $unitBisnisId): ?UnitBisnis
    {
        if ($unitBisnisId === null) {
            return null;
        }

        return UnitBisnis::query()
            ->whereKey($unitBisnisId)
            ->where('is_aktif', true)
            ->whereRaw('LOWER(nama) LIKE ?', ['%store%'])
            ->first();
    }
}
