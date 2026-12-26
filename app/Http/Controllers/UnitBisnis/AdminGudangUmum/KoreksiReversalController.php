<?php

declare(strict_types=1);

namespace App\Http\Controllers\UnitBisnis\AdminGudangUmum;

use App\Http\Controllers\Controller;
use App\Models\MutasiStok;
use App\Models\Penerimaan;
use App\Models\Pengeluaran;
use App\Models\UnitBisnis;
use App\Services\Shared\UnitBisnisContextResolver;
use App\Services\UnitBisnis\TransactionReversalService;
use App\Support\Authorization\PermissionAccess;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

final class KoreksiReversalController extends Controller
{
    public function __construct(
        private readonly UnitBisnisContextResolver $unitResolver,
        private readonly TransactionReversalService $reversalService,
    ) {}

    public function index(Request $request): View
    {
        Gate::authorize('viewAny', Penerimaan::class);
        $unit = $this->unit($request);
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:120'],
            'jenis' => ['nullable', Rule::in(['penerimaan', 'pengeluaran'])],
            'dari' => ['nullable', 'date'],
            'sampai' => ['nullable', 'date', 'after_or_equal:dari'],
        ]);

        $transactions = $this->postedTransactionQuery($unit, $filters)
            ->orderByDesc('tanggal')
            ->orderByDesc('id')
            ->paginate(20)
            ->withQueryString();

        return view('unit-bisnis.admin-gudang-umum.transaksi.koreksi.index', [
            'unit' => $unit,
            'transactions' => $transactions,
            'filters' => $filters,
        ]);
    }

    public function create(Request $request): View
    {
        abort_unless(PermissionAccess::allows($request->user(), 'admin_gu.koreksi.reverse'), 403);
        $unit = $this->unit($request);
        $selection = $request->validate([
            'jenis' => ['nullable', Rule::in(['penerimaan', 'pengeluaran'])],
            'id' => ['nullable', 'integer', 'min:1'],
        ]);
        $selected = null;

        if (isset($selection['jenis'], $selection['id'])) {
            $selected = $selection['jenis'] === 'penerimaan'
                ? Penerimaan::query()->where('unit_bisnis_id', $unit->getKey())->where('status', 'posted')->findOrFail($selection['id'])
                : Pengeluaran::query()->where('unit_bisnis_id', $unit->getKey())->where('status', 'posted')->findOrFail($selection['id']);
        }

        return view('unit-bisnis.admin-gudang-umum.transaksi.koreksi.create', [
            'unit' => $unit,
            'selected' => $selected,
            'selectedType' => $selection['jenis'] ?? null,
            'recentTransactions' => $this->postedTransactionQuery($unit, [])
                ->orderByDesc('tanggal')
                ->orderByDesc('id')
                ->limit(50)
                ->get(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        abort_unless(PermissionAccess::allows($request->user(), 'admin_gu.koreksi.reverse'), 403);
        $validated = $request->validate([
            'jenis' => ['required', Rule::in(['penerimaan', 'pengeluaran'])],
            'transaksi_id' => ['required', 'integer', 'min:1'],
            'alasan' => ['required', 'string', 'min:5', 'max:1000'],
        ]);
        $actor = $request->user();
        $unit = $this->unit($request);

        if ($validated['jenis'] === 'penerimaan') {
            $document = Penerimaan::query()
                ->where('unit_bisnis_id', $unit->getKey())
                ->where('status', 'posted')
                ->findOrFail($validated['transaksi_id']);

            $reversed = $this->reversalService->reverseReceipt($unit, $actor, $document, $validated['alasan']);
            $number = $reversed->nomor_penerimaan;
        } else {
            $document = Pengeluaran::query()
                ->where('unit_bisnis_id', $unit->getKey())
                ->where('status', 'posted')
                ->findOrFail($validated['transaksi_id']);

            $reversed = $this->reversalService->reverseIssue($unit, $actor, $document, $validated['alasan']);
            $number = $reversed->nomor_pengeluaran;
        }

        return redirect()
            ->route('unit-bisnis.admin-gu.transaksi.koreksi.history')
            ->with('success', "Transaksi {$number} berhasil direversal. HPP sejak tanggal transaksi telah dihitung ulang.");
    }

    public function history(Request $request): View
    {
        Gate::authorize('viewAny', Penerimaan::class);
        $unit = $this->unit($request);
        $reversals = MutasiStok::query()
            ->with(['barang:id,kode,nama', 'creator:id,name', 'reversalOf', 'referensi'])
            ->where('unit_bisnis_id', $unit->getKey())
            ->where('jenis_mutasi', MutasiStok::JENIS_REVERSAL)
            ->whereNotNull('reversal_of_id')
            ->orderByDesc('tanggal')
            ->orderByDesc('id')
            ->paginate(20)
            ->withQueryString();

        return view('unit-bisnis.admin-gudang-umum.transaksi.koreksi.history', [
            'unit' => $unit,
            'reversals' => $reversals,
        ]);
    }

    private function postedTransactionQuery(UnitBisnis $unit, array $filters): QueryBuilder
    {
        $receipts = DB::table('penerimaans')
            ->where('unit_bisnis_id', $unit->getKey())
            ->where('status', 'posted')
            ->selectRaw("'penerimaan' AS jenis, id, nomor_penerimaan AS nomor, tanggal_penerimaan AS tanggal, sumber_penerimaan AS sumber, catatan");

        $issues = DB::table('pengeluarans')
            ->where('unit_bisnis_id', $unit->getKey())
            ->where('status', 'posted')
            ->selectRaw("'pengeluaran' AS jenis, id, nomor_pengeluaran AS nomor, tanggal_pengeluaran AS tanggal, sumber_pencatatan AS sumber, catatan");

        $union = $receipts->unionAll($issues);
        $query = DB::query()->fromSub($union, 'transaksi');

        return $query
            ->when($filters['jenis'] ?? null, fn (QueryBuilder $builder, string $type) => $builder->where('jenis', $type))
            ->when($filters['q'] ?? null, function (QueryBuilder $builder, string $search): void {
                $builder->where(function (QueryBuilder $nested) use ($search): void {
                    $nested->where('nomor', 'like', "%{$search}%")
                        ->orWhere('catatan', 'like', "%{$search}%");
                });
            })
            ->when($filters['dari'] ?? null, fn (QueryBuilder $builder, string $date) => $builder->whereDate('tanggal', '>=', $date))
            ->when($filters['sampai'] ?? null, fn (QueryBuilder $builder, string $date) => $builder->whereDate('tanggal', '<=', $date));
    }

    private function unit(Request $request): UnitBisnis
    {
        $unit = $this->unitResolver->resolve($request->user(), 'unit_bisnis');
        abort_if(! $unit instanceof UnitBisnis, 404, 'Unit Gudang Umum tidak ditemukan.');

        return $unit;
    }
}
