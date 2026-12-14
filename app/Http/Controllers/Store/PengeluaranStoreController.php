<?php

declare(strict_types=1);

/**
 * PengeluaranStoreController
 */

namespace App\Http\Controllers\Store;

use App\Http\Controllers\Controller;
use App\Http\Requests\Store\BuatPemindahanLangsungRequest;
use App\Http\Requests\Store\FilterPengeluaranStoreRequest;
use App\Http\Requests\Store\KonfirmasiKirimStoreRequest;
use App\Http\Requests\Store\ProsesPermintaanStoreRequest;
use App\Http\Requests\Store\SearchBarangStoreRequest;
use App\Http\Requests\Store\TolakPermintaanStoreRequest;
use App\Models\Barang;
use App\Models\DetailPengeluaran;
use App\Models\MutasiStok;
use App\Models\Pembelian;
use App\Models\Pengeluaran;
use App\Models\PermintaanBarang;
use App\Models\TransferStok;
use App\Models\User;
use App\Services\Inventory\StockLedgerService;
use App\Services\Shared\UnitBisnisContextResolver;
use App\Services\Store\PengeluaranStoreService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use InvalidArgumentException;

final class PengeluaranStoreController extends Controller
{
    public function __construct(
        private readonly PengeluaranStoreService $pengeluaranService,
        private readonly UnitBisnisContextResolver $unitResolver,
        private readonly StockLedgerService $stockLedgerService,
    ) {}

    public function permintaanIndex(FilterPengeluaranStoreRequest $request): View
    {
        $filters = $request->validated();

        $user = $request->user();
        abort_unless($user instanceof User, 403);
        $canCreatePengeluaran = $this->pengeluaranService->canCreateTransfers($user);

        return $this->renderPermintaanTab($filters, $canCreatePengeluaran);
    }

    public function index(FilterPengeluaranStoreRequest $request): View
    {
        $filters = $request->validated();

        $tab = $filters['tab'] ?? 'permintaan';
        if (! in_array($tab, ['pemindahan', 'permintaan', 'langsung', 'histori'], true)) {
            $tab = 'permintaan';
        }
        $status = $filters['status'] ?? '';
        $search = trim($filters['search'] ?? ($filters['q'] ?? ''));

        $user = $request->user();
        abort_unless($user instanceof User, 403);
        $canCreatePengeluaran = $this->pengeluaranService->canCreateTransfers($user);

        if (in_array($tab, ['pemindahan', 'langsung'], true) && ! $canCreatePengeluaran) {
            $tab = 'permintaan';
        }

        if ($tab === 'permintaan') {
            return $this->renderPermintaanTab($filters, $canCreatePengeluaran);
        }

        ['countMenunggu' => $countMenunggu, 'countSiapProses' => $countSiapProses] = $this->pengeluaranService->getNoticeCounters();

        $printDoc = null;
        if (session('print_sj')) {
            $printDoc = $this->pengeluaranService->getPrintDocument((string) session('print_sj'));
        }

        if ($tab === 'histori') {
            $tglAwal = $filters['tgl_awal'] ?? null;
            $tglAkhir = $filters['tgl_akhir'] ?? null;

            $historiData = $this->pengeluaranService->getHistoriDocuments(
                compact('search', 'status', 'tglAwal', 'tglAkhir')
            );

            $paginatedDocs = $historiData['paginatedDocs'];
            $allTransfers = $historiData['allTransfers'];

            return view('store.pengeluaran.histori', compact(
                'tab',
                'status',
                'search',
                'tglAwal',
                'tglAkhir',
                'countMenunggu',
                'countSiapProses',
                'paginatedDocs',
                'allTransfers',
                'printDoc',
                'canCreatePengeluaran'
            ));
        }

        $storeUnit = $this->unitResolver->resolve($user, 'store');
        abort_if($storeUnit === null, 404, 'Unit Store tidak ditemukan.');

        $internalPengeluarans = Pengeluaran::query()
            ->with(['details.barang:id,kode,nama,satuan_id', 'details.barang.satuan:id,nama', 'pencatat:id,name'])
            ->where('unit_bisnis_id', $storeUnit->id)
            ->latest('tanggal_pengeluaran')
            ->latest('id')
            ->paginate(15);

        $barangs = Barang::query()
            ->with('satuan:id,nama')
            ->where('is_aktif', true)
            ->orderBy('nama')
            ->get(['id', 'kode', 'nama', 'satuan_id']);

        $countMenunggu = Pembelian::query()
            ->where('tujuan_type', 'internal_store')
            ->whereRaw('UPPER(status) = ?', ['DISETUJUI'])
            ->whereDoesntHave('transferStok')
            ->count();

        return view('store.pengeluaran.pemindahan', [
            'tab' => $tab,
            'status' => $status,
            'storeUnit' => $storeUnit,
            'barangs' => $barangs,
            'internalPengeluarans' => $internalPengeluarans,
            'countMenunggu' => $countMenunggu,
            'countSiapProses' => TransferStok::query()
                ->where('unit_asal_id', $storeUnit->id)
                ->whereIn('status', ['DRAFT', 'DISIAPKAN'])
                ->count(),
            'canCreatePengeluaran' => $canCreatePengeluaran,
            'printDoc' => $printDoc,
        ]);
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    private function renderPermintaanTab(array $filters, bool $canCreatePengeluaran): View
    {
        $status = strtoupper(trim((string) ($filters['status'] ?? '')));
        $search = trim((string) ($filters['search'] ?? ($filters['q'] ?? '')));

        $storeUnit = $this->unitResolver->resolve(Auth::user(), 'store');
        abort_if($storeUnit === null, 404, 'Unit Store tidak ditemukan.');

        $approvedPos = Pembelian::query()
            ->with(['unitBisnis:id,nama', 'pembuat:id,name', 'approver:id,name', 'details.barang:id,kode,nama,satuan_id', 'details.barang.satuan:id,nama', 'transferStok'])
            ->where('tujuan_type', 'internal_store')
            ->when(
                $status !== '',
                static fn ($q) => $q->whereRaw('UPPER(status) = ?', [$status]),
                static fn ($q) => $q->whereIn('status', ['DISETUJUI', 'DIPESAN', 'SEBAGIAN_DITERIMA', 'SELESAI'])
            )
            ->when($search !== '', static function ($q) use ($search): void {
                $term = '%'.$search.'%';
                $q->where(static function ($inner) use ($term): void {
                    $inner->where('nomor_po', 'like', $term)
                        ->orWhereHas('unitBisnis', static fn ($uq) => $uq->where('nama', 'like', $term));
                });
            })
            ->latest('approved_at')
            ->latest('id')
            ->paginate(15)
            ->withQueryString();

        $draftTransfers = TransferStok::query()
            ->with(['unitTujuan:id,nama', 'pembelian:id,nomor_po', 'details.barang:id,kode,nama,satuan_id', 'details.barang.satuan:id,nama'])
            ->where('unit_asal_id', $storeUnit->id)
            ->whereIn('status', ['DRAFT', 'DISIAPKAN'])
            ->latest('id')
            ->get();

        $countMenunggu = Pembelian::query()
            ->where('tujuan_type', 'internal_store')
            ->whereRaw('UPPER(status) = ?', ['DISETUJUI'])
            ->whereDoesntHave('transferStok')
            ->count();

        $countSiapProses = $draftTransfers->count();

        return view('store.permintaan.index', [
            'tab' => 'permintaan',
            'status' => $status,
            'search' => $search,
            'countMenunggu' => $countMenunggu,
            'countSiapProses' => $countSiapProses,
            'approvedPos' => $approvedPos,
            'draftTransfers' => $draftTransfers,
            'canCreatePengeluaran' => $canCreatePengeluaran,
        ]);
    }

    public function storeInternal(Request $request): RedirectResponse
    {
        $user = $request->user();
        $storeUnit = $this->unitResolver->resolve($user, 'store');
        abort_if($user === null || $storeUnit === null, 403);

        $validated = $request->validate([
            'tanggal_pengeluaran' => ['required', 'date'],
            'penerima_nama' => ['required', 'string', 'max:150'],
            'nomor_bukti_asal' => ['nullable', 'string', 'max:100'],
            'catatan' => ['nullable', 'string', 'max:1000'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.barang_id' => ['required', 'integer', Rule::exists('barangs', 'id')],
            'items.*.qty' => ['required', 'numeric', 'gt:0'],
            'items.*.catatan' => ['nullable', 'string', 'max:500'],
        ]);

        $tanggal = Carbon::parse((string) $validated['tanggal_pengeluaran'])->toDateString();

        try {
            $header = DB::transaction(function () use ($storeUnit, $user, $validated, $tanggal): Pengeluaran {
                $nomor = sprintf('ISS-STR-%s-%s', now()->format('Ymd'), strtoupper(substr(bin2hex(random_bytes(3)), 0, 5)));
                $catatanHeader = trim('Penerima: '.$validated['penerima_nama'].(! empty($validated['catatan']) ? ' | '.$validated['catatan'] : ''));

                $pengeluaran = Pengeluaran::query()->create([
                    'nomor_pengeluaran' => $nomor,
                    'unit_bisnis_id' => $storeUnit->id,
                    'tanggal_pengeluaran' => $tanggal,
                    'sumber_pencatatan' => 'pengeluaran_internal_store',
                    'nomor_bukti_asal' => $validated['nomor_bukti_asal'] ?? null,
                    'tanggal_bukti_asal' => $tanggal,
                    'pelaksana_fisik_id' => $user->id,
                    'catatan' => $catatanHeader,
                    'status' => 'posted',
                    'dicatat_oleh' => $user->id,
                    'posted_by' => $user->id,
                    'posted_at' => now(),
                ]);

                foreach ($validated['items'] as $item) {
                    $barang = Barang::query()->whereKey((int) $item['barang_id'])->where('is_aktif', true)->firstOrFail();
                    $qty = (float) $item['qty'];

                    $detail = DetailPengeluaran::query()->create([
                        'pengeluaran_id' => $pengeluaran->id,
                        'barang_id' => $barang->id,
                        'qty' => $qty,
                        'satuan_id' => $barang->satuan_id,
                        'divisi_peminta_id' => null,
                        'keterangan_detail' => $item['catatan'] ?? $validated['penerima_nama'],
                        'kategori_penggunaan' => 'operasional',
                        'hpp_unit_saat_transaksi' => null,
                        'nilai_pengeluaran' => null,
                    ]);

                    $this->stockLedgerService->recordOutgoingStock(
                        unit: $storeUnit,
                        barang: $barang,
                        qty: $qty,
                        jenisMutasi: MutasiStok::JENIS_KELUAR,
                        tanggal: $tanggal,
                        referensiType: Pengeluaran::class,
                        referensiId: $pengeluaran->id,
                        catatan: "Pengeluaran Internal Store ({$pengeluaran->nomor_pengeluaran}) - {$validated['penerima_nama']}",
                        userId: $user->id,
                        referensiDetailId: $detail->id,
                    );
                }

                return $pengeluaran;
            });
        } catch (InvalidArgumentException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return redirect()
            ->route('store.pengeluaran.index', ['tab' => 'pemindahan'])
            ->with('success', "Pengeluaran internal Store {$header->nomor_pengeluaran} berhasil diposting.");
    }

    public function prosesPermintaan(ProsesPermintaanStoreRequest $request, PermintaanBarang $permintaan): RedirectResponse
    {
        $validated = $request->validated();

        $nomorKeluar = $this->pengeluaranService->allocateRequest(
            $permintaan,
            $validated['qty_dialokasikan'],
            $validated['nomor_keluar'] ?? null,
            (int) Auth::id(),
        );

        return redirect()->route('store.pengeluaran.index', ['tab' => 'histori'])
            ->with('success', "Pengiriman barang untuk permintaan {$permintaan->nomor_permintaan} berhasil diproses dan dikirim (No. Dokumen: {$nomorKeluar}).")
            ->with('print_sj', $nomorKeluar);
    }

    public function cariBarangPemindahan(SearchBarangStoreRequest $request): JsonResponse
    {
        $validated = $request->validated();

        $results = $this->pengeluaranService->searchBarang(trim($validated['q']));

        return response()->json(['data' => $results]);
    }

    public function buatPemindahanLangsung(BuatPemindahanLangsungRequest $request): RedirectResponse
    {
        $validated = $request->validated();

        $nomorKeluar = $this->pengeluaranService->createDirectTransfer($validated, (int) Auth::id());

        return redirect()->route('store.pengeluaran.index', ['tab' => 'histori'])
            ->with('success', "Pengiriman barang dokumen {$nomorKeluar} berhasil diproses dan dikirim.")
            ->with('print_sj', $nomorKeluar);
    }

    public function tolakPermintaan(TolakPermintaanStoreRequest $request, PermintaanBarang $permintaan): RedirectResponse
    {
        $validated = $request->validated();

        $this->pengeluaranService->rejectRequest($permintaan, $validated['alasan_penolakan']);

        return redirect()->route('store.permintaan.index')
            ->with('success', "Permintaan {$permintaan->nomor_permintaan} ditolak.");
    }

    public function konfirmasiKirim(KonfirmasiKirimStoreRequest $request, TransferStok $transfer): RedirectResponse
    {
        $validated = $request->validated();

        $fotoPath = null;
        if ($request->hasFile('foto_bukti')) {
            $fotoPath = $request->file('foto_bukti')->store('transfer_bukti', 'public');
        }

        $nomorBase = $this->pengeluaranService->confirmShipment(
            $transfer,
            (int) $validated['qty_dikirim'],
            $validated['supir_pengantar'] ?? null,
            $fotoPath,
            (int) Auth::id(),
        );

        return redirect()->route('store.pengeluaran.index', ['tab' => 'histori'])
            ->with('success', "Pengiriman {$transfer->nomor_sj} berhasil dikonfirmasi dikirim.")
            ->with('print_sj', $nomorBase);
    }
}
