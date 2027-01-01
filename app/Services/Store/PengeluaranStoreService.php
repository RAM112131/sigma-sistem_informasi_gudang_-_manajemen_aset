<?php

declare(strict_types=1);

namespace App\Services\Store;

use App\Models\Barang;
use App\Models\DetailPenerimaan;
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
use Illuminate\Database\UniqueConstraintViolationException;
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
        return PermissionAccess::allows($user, 'store_pengeluaran.create');
    }

    public function canPost(User $user): bool
    {
        return PermissionAccess::allows($user, [
            'store_pengeluaran.create',
            'store_pengeluaran.update',
        ]);
    }

    public function getFormData(?int $unitBisnisId = null, array $oldItems = []): array
    {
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
            'tujuanUnits' => $tujuanUnits,
            'divisis' => $divisis,
            'nomorKeluar' => $this->generateNomorKeluar($unitBisnisId),
            'oldItems' => $this->hydrateOldItems($oldItems, $unitBisnisId),
        ];
    }

    private function hydrateOldItems(array $oldItems, ?int $unitBisnisId): array
    {
        $normalized = collect($oldItems)
            ->filter(static fn (mixed $item): bool => is_array($item))
            ->values();

        if ($normalized->isEmpty()) {
            return array_fill(0, 5, $this->blankFormItem());
        }

        $barangIds = $normalized
            ->pluck('barang_id')
            ->filter(static fn (mixed $id): bool => is_numeric($id) && (int) $id > 0)
            ->map(static fn (mixed $id): int => (int) $id)
            ->unique()
            ->values();

        $barangs = $barangIds->isEmpty()
            ? collect()
            : Barang::query()
                ->with(['kategori:id_kategori,nama', 'satuan:id_satuan,nama'])
                ->whereKey($barangIds)
                ->get(['id', 'kode', 'nama', 'kategori_id', 'satuan_id'])
                ->keyBy('id');
        $availableStock = $this->availableStock($barangIds, $unitBisnisId);
        $hppByBarang = $this->storeHppByBarangId($barangIds, $unitBisnisId);

        $hydrated = $normalized->map(static function (array $item) use ($barangs, $availableStock, $hppByBarang): array {
            $barangId = isset($item['barang_id']) && is_numeric($item['barang_id']) && (int) $item['barang_id'] > 0
                ? (int) $item['barang_id']
                : null;
            $barang = $barangId !== null ? $barangs->get($barangId) : null;
            $selected = $barang instanceof Barang;

            return [
                'id' => $selected ? (int) $barang->id : null,
                'query' => $selected ? (string) $barang->nama : '',
                'code' => $selected ? (string) $barang->kode : '',
                'name' => $selected ? (string) $barang->nama : ($barangId !== null ? 'Barang #'.$barangId : ''),
                'kategori' => $selected ? ($barang->kategori?->nama ?? '—') : '—',
                'satuan' => $selected ? ($barang->satuan?->nama ?? '—') : '—',
                'stok_tersedia' => $selected && $barangId !== null ? (float) ($availableStock[$barangId] ?? 0) : 0,
                'harga_satuan' => $selected && $barangId !== null ? (float) ($hppByBarang[$barangId] ?? 0) : 0,
                'qty' => (float) ($item['qty'] ?? 1),
                'divisi_peminta_id' => (string) ($item['divisi_peminta_id'] ?? ''),
                'keterangan_detail' => (string) ($item['keterangan_detail'] ?? $item['catatan'] ?? ''),
                'results' => [],
                'selected' => $selected,
                'loading' => false,
                'hasSearched' => false,
            ];
        })->values()->all();

        while (count($hydrated) < 5) {
            $hydrated[] = $this->blankFormItem();
        }

        return $hydrated;
    }

    private function blankFormItem(): array
    {
        return [
            'id' => null,
            'query' => '',
            'code' => '',
            'name' => '',
            'kategori' => '—',
            'satuan' => '—',
            'stok_tersedia' => 0,
            'harga_satuan' => 0,
            'qty' => 1,
            'divisi_peminta_id' => '',
            'keterangan_detail' => '',
            'results' => [],
            'selected' => false,
            'loading' => false,
            'hasSearched' => false,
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
                'unitBisnis:id,nama',
                'unitTujuan:id,nama',
                'pencatat:id,name',
                'pelaksanaFisik:id,name',
                'postedBy:id,name',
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
                    ->orWhere('catatan', 'like', $term)
                    ->orWhere('pemohon', 'like', $term)
                    ->orWhere('petugas', 'like', $term)
                    ->orWhere('unit_peminta_teks', 'like', $term)
                    ->orWhere('nomor_bukti_asal', 'like', $term)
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

        $paginator = $query
            ->orderByDesc('tanggal_pengeluaran')
            ->orderByDesc('id')
            ->paginate($perPage)
            ->withQueryString();

        $this->attachReceivingProgress($paginator->getCollection());

        return $paginator;
    }

    public function attachReceivingProgress(Collection $pengeluarans): Collection
    {
        $pengeluaranIds = $pengeluarans->pluck('id')->filter()->values();
        $rows = $pengeluaranIds->isEmpty()
            ? collect()
            : DetailPenerimaan::query()
                ->join('penerimaans as p', 'p.id', '=', 'detail_penerimaans.penerimaan_id')
                ->whereIn('p.pengeluaran_store_id', $pengeluaranIds)
                ->whereIn('p.status', ['draft', 'posted'])
                ->whereNotNull('detail_penerimaans.detail_pengeluaran_id')
                ->selectRaw('detail_penerimaans.detail_pengeluaran_id, p.status, SUM(detail_penerimaans.qty_real) AS total_real, SUM(detail_penerimaans.qty_return) AS total_return')
                ->groupBy('detail_penerimaans.detail_pengeluaran_id', 'p.status')
                ->get();

        $postedRealByDetail = [];
        $draftRealByDetail = [];
        $postedReturnByDetail = [];
        $draftReturnByDetail = [];

        foreach ($rows as $row) {
            $detailId = (int) $row->detail_pengeluaran_id;

            if ($row->status === 'posted') {
                $postedRealByDetail[$detailId] = ($postedRealByDetail[$detailId] ?? 0.0) + (float) ($row->total_real ?? 0);
                $postedReturnByDetail[$detailId] = ($postedReturnByDetail[$detailId] ?? 0.0) + (float) ($row->total_return ?? 0);
            } elseif ($row->status === 'draft') {
                $draftRealByDetail[$detailId] = ($draftRealByDetail[$detailId] ?? 0.0) + (float) ($row->total_real ?? 0);
                $draftReturnByDetail[$detailId] = ($draftReturnByDetail[$detailId] ?? 0.0) + (float) ($row->total_return ?? 0);
            }
        }

        return $pengeluarans->each(static function (Pengeluaran $pengeluaran) use ($postedRealByDetail, $draftRealByDetail, $postedReturnByDetail, $draftReturnByDetail): void {
            $totalQty = 0.0;
            $totalPosted = 0.0;
            $totalDraft = 0.0;
            $totalPostedReturn = 0.0;
            $totalDraftReturn = 0.0;
            $pengeluaran->loadMissing('details:id,pengeluaran_id,qty');
            $details = $pengeluaran->details;

            foreach ($details as $detail) {
                $qty = (float) $detail->qty;
                $detailId = (int) $detail->id;
                $posted = max(0.0, (float) ($postedRealByDetail[$detailId] ?? 0));
                $draft = max(0.0, (float) ($draftRealByDetail[$detailId] ?? 0));
                $postedReturned = max(0.0, (float) ($postedReturnByDetail[$detailId] ?? 0));
                $draftReturned = max(0.0, (float) ($draftReturnByDetail[$detailId] ?? 0));
                $remaining = max(0.0, round($qty - $posted - $draft - $postedReturned - $draftReturned, 4));

                $detail->setAttribute('qty_diterima', $posted);
                $detail->setAttribute('qty_draft', $draft);
                $detail->setAttribute('qty_return', $postedReturned + $draftReturned);
                $detail->setAttribute('qty_sisa', $remaining);

                $totalQty += $qty;
                $totalPosted += $posted;
                $totalDraft += $draft;
                $totalPostedReturn += $postedReturned;
                $totalDraftReturn += $draftReturned;
            }

            $receivingStatus = null;
            if ($pengeluaran->jenis_penerima === 'unit_bisnis' && $pengeluaran->status === 'posted') {
                $totalAccounted = $totalPosted + $totalPostedReturn;
                if ($totalQty > 0 && $totalAccounted + 0.0001 >= $totalQty) {
                    $receivingStatus = 'diterima_lengkap';
                } elseif ($totalAccounted > 0) {
                    $receivingStatus = 'diterima_sebagian';
                } elseif ($totalDraft > 0 || $totalDraftReturn > 0) {
                    $receivingStatus = 'menunggu_posting';
                } else {
                    $receivingStatus = 'belum_diterima';
                }
            }

            $pengeluaran->setAttribute('total_qty', round($totalQty, 4));
            $pengeluaran->setAttribute('total_diterima', round($totalPosted, 4));
            $pengeluaran->setAttribute('total_draft', round($totalDraft, 4));
            $pengeluaran->setAttribute('total_return', round($totalPostedReturn + $totalDraftReturn, 4));
            $pengeluaran->setAttribute('sisa_belum_diterima', max(0.0, round($totalQty - $totalPosted - $totalDraft - $totalPostedReturn - $totalDraftReturn, 4)));
            $pengeluaran->setAttribute('receiving_status', $receivingStatus);
        });
    }

    public function searchBarang(string $term, int $limit = 20, ?int $unitBisnisId = null): Collection
    {
        if ($unitBisnisId === null) {
            return collect();
        }

        $query = Barang::query()
            ->where('barangs.is_aktif', true)
            ->whereHas('stoks', static fn ($stokQuery) => $stokQuery
                ->where('stoks.unit_bisnis_id', $unitBisnisId)
                ->where('stoks.is_aktif', true))
            ->with(['satuan:id_satuan,nama', 'kategori:id_kategori,nama']);

        if ($term !== '') {
            $this->semanticSearch->apply($query, 'barangs', $term, 'q');
        }

        $barangs = $query->orderBy('barangs.nama')
            ->limit($limit)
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

    public function createPengeluaran(
        array $validated,
        ?int $userId = null,
        ?int $unitBisnisId = null,
        ?string $fotoPath = null,
    ): string {
        $storeUnit = $this->findStoreUnit($unitBisnisId);
        abort_if(! $storeUnit instanceof UnitBisnis, 422, 'Unit Store tidak ditemukan.');

        $attempt = 0;
        while (true) {
            $attempt++;

            try {
                return DB::transaction(function () use ($validated, $storeUnit, $userId, $fotoPath): string {
                    $postingDate = now();
                    $tanggal = Carbon::parse((string) ($validated['tanggal_pengeluaran'] ?? $postingDate->toDateString()))->toDateString();
                    $jenisPenerima = (string) ($validated['jenis_penerima'] ?? 'karyawan');
                    $status = (string) ($validated['status'] ?? 'posted') === 'draft' ? 'draft' : 'posted';
                    $shouldPost = $status === 'posted';

                    $nomorKeluar = $this->reserveNomorKeluar($storeUnit->id, $postingDate);

                    $pemohon = trim((string) ($validated['pemohon'] ?? $validated['nama_penerima'] ?? ''));
                    if ($jenisPenerima === 'karyawan' && $pemohon === '') {
                        throw ValidationException::withMessages([
                            'pemohon' => 'Nama penerima karyawan wajib diisi.',
                        ]);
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
                            ->whereKey((int) ($item['barang_id'] ?? 0))
                            ->where('is_aktif', true)
                            ->first();

                        if (! $barang instanceof Barang) {
                            throw ValidationException::withMessages([
                                'items' => 'Barang yang dipilih tidak ditemukan atau sudah nonaktif.',
                            ]);
                        }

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

                        $divisiId = filled($item['divisi_peminta_id'] ?? null) ? (int) $item['divisi_peminta_id'] : null;
                        $divisi = null;
                        if ($divisiId !== null) {
                            $divisi = DivisiPeminta::query()
                                ->whereKey($divisiId)
                                ->where('unit_bisnis_id', $storeUnit->id)
                                ->where('is_aktif', true)
                                ->first();

                            if (! $divisi instanceof DivisiPeminta) {
                                throw ValidationException::withMessages([
                                    'items' => 'Divisi/area penerima tidak ditemukan atau tidak aktif pada unit Store ini.',
                                ]);
                            }
                        }

                        if ($jenisPenerima === 'divisi' && ! $divisi instanceof DivisiPeminta) {
                            throw ValidationException::withMessages([
                                'items' => 'Divisi/area penerima wajib dipilih untuk pengeluaran ke divisi.',
                            ]);
                        }

                        $hppUnit = (float) ($stok->hpp_terakhir ?? 0);
                        $keterangan = trim((string) ($item['keterangan_detail'] ?? $item['catatan'] ?? ''));

                        $prepared[] = [
                            'barang' => $barang,
                            'qty' => $qty,
                            'satuan_id' => isset($item['satuan_id']) && $item['satuan_id'] !== '' ? (int) $item['satuan_id'] : $barang->satuan_id,
                            'divisi_peminta_id' => $divisi?->getKey(),
                            'divisi_nama' => $divisi?->nama,
                            'kategori_penggunaan' => (string) ($item['kategori_penggunaan'] ?? 'belum_diklasifikasikan'),
                            'keterangan_detail' => $keterangan !== '' ? $keterangan : null,
                            'hpp_unit' => $hppUnit,
                        ];
                    }

                    if ($prepared === []) {
                        throw ValidationException::withMessages([
                            'items' => 'Masukkan minimal satu barang dengan jumlah lebih dari 0.',
                        ]);
                    }

                    $catatan = trim((string) ($validated['catatan'] ?? ''));
                    $petugas = trim((string) ($validated['petugas'] ?? ''));
                    $unitPemintaTeks = trim((string) ($validated['unit_peminta_teks'] ?? ''));
                    $nomorBuktiAsal = trim((string) ($validated['nomor_bukti_asal'] ?? ''));
                    $tanggalBuktiAsal = filled($validated['tanggal_bukti_asal'] ?? null)
                        ? Carbon::parse((string) $validated['tanggal_bukti_asal'])->toDateString()
                        : null;
                    $sumberPencatatan = (string) ($validated['sumber_pencatatan'] ?? 'dokumen_internal');

                    $header = Pengeluaran::query()->create([
                        'nomor_pengeluaran' => $nomorKeluar,
                        'unit_bisnis_id' => $storeUnit->id,
                        'jenis_penerima' => $jenisPenerima,
                        'unit_tujuan_id' => $unitTujuan?->id,
                        'hpp_unit_snapshot' => $prepared[0]['hpp_unit'],
                        'tanggal_pengeluaran' => $tanggal,
                        'sumber_pencatatan' => $sumberPencatatan,
                        'nomor_bukti_asal' => $nomorBuktiAsal !== '' ? $nomorBuktiAsal : null,
                        'tanggal_bukti_asal' => $tanggalBuktiAsal,
                        'pemohon' => $pemohon !== '' ? $pemohon : null,
                        'petugas' => $petugas !== '' ? $petugas : null,
                        'unit_peminta_teks' => $unitPemintaTeks !== '' ? $unitPemintaTeks : null,
                        'pelaksana_fisik_id' => $userId,
                        'file_bukti_path' => $fotoPath,
                        'catatan' => $catatan !== '' ? $catatan : null,
                        'status' => $status,
                        'dicatat_oleh' => $userId,
                        'posted_by' => $shouldPost ? $userId : null,
                        'posted_at' => $shouldPost ? $postingDate : null,
                    ]);

                    $ledger = $this->stockLedgerService ?? app(StockLedgerService::class);
                    $tujuanLabel = match ($jenisPenerima) {
                        'unit_bisnis' => $unitTujuan?->nama ?? 'Unit Bisnis',
                        'divisi' => collect($prepared)->pluck('divisi_nama')->filter()->unique()->implode(', ')
                            ?: ($pemohon !== '' ? $pemohon : 'Divisi / Area'),
                        default => $pemohon !== '' ? $pemohon : 'Karyawan',
                    };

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
                                tanggal: $postingDate->toDateString(),
                                referensiType: Pengeluaran::class,
                                referensiId: $header->id,
                                catatan: "Pengeluaran Store ({$header->nomor_pengeluaran}) - {$tujuanLabel}",
                                userId: $userId,
                                referensiDetailId: $detail->id,
                            );
                        }
                    }

                    return $nomorKeluar;
                });
            } catch (UniqueConstraintViolationException $exception) {
                if ($attempt >= 5) {
                    throw $exception;
                }
            }
        }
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

            $postingDate = now();
            $ledger = $this->stockLedgerService ?? app(StockLedgerService::class);
            $firstHpp = null;
            $tujuanLabel = $locked->penerimaLabel();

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
                    tanggal: $postingDate->toDateString(),
                    referensiType: Pengeluaran::class,
                    referensiId: $locked->id,
                    catatan: "Pengeluaran Store ({$locked->nomor_pengeluaran}) - {$tujuanLabel}",
                    userId: $userId,
                    referensiDetailId: $detail->id,
                );
            }

            $locked->update([
                'hpp_unit_snapshot' => $firstHpp ?? $locked->hpp_unit_snapshot,
                'status' => 'posted',
                'posted_by' => $userId,
                'posted_at' => $postingDate,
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
            ->where('status', 'posted')
            ->where('nomor_pengeluaran', 'LIKE', $target.'%')
            ->with([
                'unitBisnis:id,nama',
                'unitTujuan:id,nama',
                'pencatat:id,name',
                'pelaksanaFisik:id,name',
                'details.barang:id,kode,nama,satuan_id,kategori_id',
                'details.barang.kategori:id_kategori,nama',
                'details.barang.satuan:id_satuan,nama',
                'details.satuan:id_satuan,nama',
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
            'jenisPenerima' => $issue->jenis_penerima,
            'petugas' => $issue->petugasLabel(),
            'tujuan' => $issue->penerimaLabel(),
            'pemohon' => trim((string) ($issue->pemohon ?? '')) !== '' ? (string) $issue->pemohon : $issue->penerimaLabel(),
            'sumberPencatatan' => $issue->sumber_pencatatan,
            'nomorBuktiAsal' => $issue->nomor_bukti_asal,
            'tanggalBuktiAsal' => $issue->tanggal_bukti_asal?->format('d/m/Y'),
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
                    'satuan' => $it->satuan?->nama ?? ($it->barang?->satuan?->nama ?? '—'),
                    'qty' => (float) $it->qty,
                    'harga_satuan' => $hargaSatuan,
                    'total_harga' => $totalHarga,
                ];
            })->all(),
        ];
    }

    public function generateNomorKeluar(?int $unitBisnisId = null): string
    {
        $datePrefix = $this->nomorKeluarDatePrefix(now());
        $nextSequence = $this->nextNomorKeluarSequence($datePrefix);
        $token = $this->randomNomorKeluarToken();

        return $datePrefix.$token.'-'.str_pad((string) $nextSequence, 4, '0', STR_PAD_LEFT);
    }

    private function reserveNomorKeluar(int $unitBisnisId, Carbon $postingDate): string
    {
        if (DB::connection()->getDriverName() === 'pgsql') {
            DB::statement('SELECT pg_advisory_xact_lock(?)', [
                crc32('pengeluaran_store_out_'.$unitBisnisId.'_'.$postingDate->toDateString()),
            ]);
        }

        $datePrefix = $this->nomorKeluarDatePrefix($postingDate);
        $nextSequence = $this->nextNomorKeluarSequence($datePrefix, lock: true);
        $token = $this->randomNomorKeluarToken();

        return $datePrefix.$token.'-'.str_pad((string) $nextSequence, 4, '0', STR_PAD_LEFT);
    }

    private function nextNomorKeluarSequence(string $datePrefix, bool $lock = false): int
    {
        $query = Pengeluaran::query()
            ->where('nomor_pengeluaran', 'like', $datePrefix.'%');

        if ($lock) {
            $query->lockForUpdate();
        }

        $numbers = $query->pluck('nomor_pengeluaran');
        $maxSequence = 0;
        $pattern = '/^'.preg_quote($datePrefix, '/').'(?:\d{3})?-(\d+)$/';

        foreach ($numbers as $number) {
            if (preg_match($pattern, (string) $number, $matches) === 1) {
                $maxSequence = max($maxSequence, (int) $matches[1]);
            }
        }

        return $maxSequence + 1;
    }

    private function randomNomorKeluarToken(): string
    {
        return str_pad((string) random_int(0, 999), 3, '0', STR_PAD_LEFT);
    }

    private function nomorKeluarDatePrefix(Carbon $date): string
    {
        return 'OUT-STR-'.$date->format('dmY');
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
