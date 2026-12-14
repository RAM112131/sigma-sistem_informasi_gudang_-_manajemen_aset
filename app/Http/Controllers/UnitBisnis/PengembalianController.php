<?php

declare(strict_types=1);

namespace App\Http\Controllers\UnitBisnis;

use App\Http\Controllers\Controller;
use App\Models\Barang;
use App\Models\DetailPengembalian;
use App\Models\Pengeluaran;
use App\Models\Pengembalian;
use App\Services\Shared\UnitBisnisContextResolver;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

final class PengembalianController extends Controller
{
    public function __construct(
        private readonly UnitBisnisContextResolver $unitResolver,
    ) {}

    public function adminIndex(Request $request): View
    {
        $user = $request->user();
        $unit = $this->unitResolver->resolve($user, 'unit_bisnis');
        abort_if($user === null || $unit === null, 404, 'Unit Bisnis tidak ditemukan.');

        return view('unit-bisnis.admin-gudang-umum.pengembalian.index', $this->sharedPageData($unit->id));
    }

    public function recordingIndex(Request $request): View
    {
        $user = $request->user();
        $unit = $this->unitResolver->resolve($user, 'unit_bisnis');
        abort_if($user === null || $unit === null, 404, 'Unit Bisnis tidak ditemukan.');

        return view('unit-bisnis.recording-gudang-umum.pengembalian.index', $this->sharedPageData($unit->id));
    }

    public function store(Request $request): RedirectResponse
    {
        $user = $request->user();
        $unit = $this->unitResolver->resolve($user, 'unit_bisnis');
        abort_if($user === null || $unit === null, 403);

        $validated = $request->validate([
            'pengeluaran_asal_id' => ['nullable', 'integer', Rule::exists('pengeluarans', 'id')],
            'tanggal_pengembalian' => ['required', 'date'],
            'dikembalikan_oleh_nama' => ['nullable', 'string', 'max:150'],
            'catatan' => ['nullable', 'string', 'max:1000'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.barang_id' => ['required', 'integer', Rule::exists('barangs', 'id')],
            'items.*.qty_dikembalikan' => ['required', 'numeric', 'gt:0'],
            'items.*.qty_layak_pakai' => ['nullable', 'numeric', 'min:0'],
            'items.*.qty_rusak' => ['nullable', 'numeric', 'min:0'],
            'items.*.kondisi' => ['required', 'string', Rule::in(['layak', 'rusak', 'karantina'])],
            'items.*.catatan' => ['nullable', 'string', 'max:500'],
        ]);

        $isRecording = $user->hasRole('Recording Gudang Umum')
            && ! $user->hasAnyRole(['Admin Gudang Umum', 'Super Admin', 'super_admin']);

        $header = DB::transaction(function () use ($unit, $user, $validated, $isRecording): Pengembalian {
            $nomor = sprintf('RET-GU-%s-%s', now()->format('Ymd'), strtoupper(substr(bin2hex(random_bytes(3)), 0, 5)));

            $pengembalian = Pengembalian::query()->create([
                'nomor_pengembalian' => $nomor,
                'unit_bisnis_id' => $unit->id,
                'pengeluaran_asal_id' => $validated['pengeluaran_asal_id'] ?? null,
                'tanggal_pengembalian' => $validated['tanggal_pengembalian'],
                'dikembalikan_oleh_nama' => $validated['dikembalikan_oleh_nama'] ?? null,
                'diperiksa_oleh' => $isRecording ? $user->id : null,
                'dicatat_oleh' => $user->id,
                'status' => $isRecording ? 'menunggu_verifikasi' : 'draft',
                'catatan' => $validated['catatan'] ?? null,
            ]);

            foreach ($validated['items'] as $item) {
                $qtyTotal = (float) $item['qty_dikembalikan'];
                $qtyLayak = isset($item['qty_layak_pakai']) ? (float) $item['qty_layak_pakai'] : ($item['kondisi'] === 'layak' ? $qtyTotal : 0.0);
                $qtyRusak = isset($item['qty_rusak']) ? (float) $item['qty_rusak'] : max(0.0, $qtyTotal - $qtyLayak);

                DetailPengembalian::query()->create([
                    'pengembalian_id' => $pengembalian->id,
                    'barang_id' => (int) $item['barang_id'],
                    'qty_dikembalikan' => $qtyTotal,
                    'qty_layak_pakai' => $qtyLayak,
                    'qty_rusak' => $qtyRusak,
                    'kondisi' => (string) $item['kondisi'],
                    'nilai_unit_referensi' => 0,
                    'catatan' => $item['catatan'] ?? null,
                ]);
            }

            return $pengembalian;
        });

        $routeName = $isRecording
            ? 'unit-bisnis.recording-gu.pengembalian.index'
            : 'unit-bisnis.admin-gu.pengembalian.index';

        return redirect()
            ->route($routeName)
            ->with('success', "Pengembalian {$header->nomor_pengembalian} berhasil dicatat sebagai {$header->status} (menunggu release gate posting stok).");
    }

    /**
     * @return array<string, mixed>
     */
    private function sharedPageData(int $unitId): array
    {
        $pengembalians = Pengembalian::query()
            ->with([
                'pengeluaranAsal:id,nomor_pengeluaran,tanggal_pengeluaran',
                'pemeriksa:id,name',
                'pencatat:id,name',
                'details.barang:id,kode,nama,satuan_id',
                'details.barang.satuan:id,nama',
            ])
            ->where('unit_bisnis_id', $unitId)
            ->latest('tanggal_pengembalian')
            ->latest('id')
            ->paginate(15);

        $postedPengeluarans = Pengeluaran::query()
            ->where('unit_bisnis_id', $unitId)
            ->where('status', 'posted')
            ->latest('tanggal_pengeluaran')
            ->limit(30)
            ->get(['id', 'nomor_pengeluaran', 'tanggal_pengeluaran']);

        $barangs = Barang::query()
            ->with('satuan:id,nama')
            ->where('is_aktif', true)
            ->orderBy('nama')
            ->get(['id', 'kode', 'nama', 'satuan_id']);

        return compact('pengembalians', 'postedPengeluarans', 'barangs');
    }
}
