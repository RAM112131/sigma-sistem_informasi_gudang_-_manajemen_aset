<?php

declare(strict_types=1);

namespace App\Http\Controllers\UnitBisnis;

use App\Http\Controllers\Controller;
use App\Http\Requests\UnitBisnis\AdminGudangUmum\UpdateLaporanFisikStatusRequest;
use App\Http\Requests\UnitBisnis\RecordingGudangUmum\StoreLaporanFisikRequest;
use App\Models\DivisiPeminta;
use App\Models\Stok;
use App\Models\User;
use App\Services\Shared\UnitBisnisContextResolver;
use App\Services\UnitBisnis\OperasionalGudangUmumService;
use App\Support\Authorization\PermissionAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use InvalidArgumentException;

final class OperasionalGudangUmumController extends Controller
{
    public function __construct(
        private readonly OperasionalGudangUmumService $operasionalService,
        private readonly UnitBisnisContextResolver $unitResolver,
    ) {}

    public function index(Request $request): View|RedirectResponse
    {
        $user = $request->user();
        $unit = $this->unitResolver->resolve($user, 'unit_bisnis');
        abort_if($user === null || $unit === null, 404, 'Unit Bisnis tidak ditemukan.');

        $isAdminReviewer = PermissionAccess::allows($user, ['admin_gu.lembar_kerja.read', 'admin_gu.lembar_kerja.create']);
        $canUpdateStatus = PermissionAccess::allows($user, 'admin_gu.lembar_kerja.create');

        abort_unless($isAdminReviewer || PermissionAccess::allows($user, [
            'recording_gu.operasional.read',
            'recording_gu.operasional.report',
            'recording_gu.penerimaan.read',
            'recording_gu.pengeluaran.read',
            'recording_gu.pengeluaran.create',
            'recording_gu.pengembalian.read',
            'recording_gu.pengembalian.create',
        ]), 403);

        $allReportTypes = ['penerimaan', 'pengeluaran', 'pengembalian', 'opname'];
        $canReadAllReports = $isAdminReviewer || PermissionAccess::allows($user, [
            'recording_gu.operasional.read',
            'recording_gu.operasional.report',
        ]);
        $allowedReportTypes = $canReadAllReports ? $allReportTypes : [];
        if (! $canReadAllReports) {
            if (PermissionAccess::allows($user, 'recording_gu.penerimaan.read')) {
                $allowedReportTypes[] = 'penerimaan';
            }
            if (PermissionAccess::allows($user, [
                'recording_gu.pengeluaran.read',
                'recording_gu.pengeluaran.create',
            ])) {
                $allowedReportTypes[] = 'pengeluaran';
            }
            if (PermissionAccess::allows($user, [
                'recording_gu.pengembalian.read',
                'recording_gu.pengembalian.create',
            ])) {
                $allowedReportTypes[] = 'pengembalian';
            }
        }

        $barangs = Stok::query()
            ->with(['barang.satuan'])
            ->where('unit_bisnis_id', $unit->id)
            ->where('is_aktif', true)
            ->whereHas('barang', static fn ($query) => $query->where('is_aktif', true))
            ->orderBy('barang_id')
            ->get()
            ->pluck('barang')
            ->filter()
            ->sortBy('nama')
            ->values();

        $allowedDivisiIds = $user->allowedRecordingDivisiIds();
        $divisis = DivisiPeminta::query()
            ->where('unit_bisnis_id', $unit->id)
            ->where('is_aktif', true)
            ->when(
                $allowedDivisiIds !== [],
                static fn ($query) => $query->whereIn('id_divisi_peminta', $allowedDivisiIds),
            )
            ->orderBy('nama')
            ->get(['id_divisi_peminta', 'nama']);
        $allCategories = [
            'produksi' => 'Produksi',
            'teknisi' => 'Teknisi',
            'operasional' => 'Operasional',
            'lainnya' => 'Lainnya',
            'belum_diklasifikasikan' => 'Belum diklasifikasikan',
        ];
        $allowedCategories = $user->allowedRecordingKategoriPenggunaan();
        $kategoriOptions = $allowedCategories === []
            ? $allCategories
            : array_intersect_key($allCategories, array_flip($allowedCategories));

        $filters = $request->only(['jenis_filter', 'status', 'search']);
        $filters['jenis'] = $filters['jenis_filter'] ?? null;
        unset($filters['jenis_filter']);
        if (! $canReadAllReports) {
            $filters['allowed_jenis'] = $allowedReportTypes;
        }
        $requestedJenis = $request->query('jenis');
        $reportableTypes = [];
        if (! $isAdminReviewer) {
            if (PermissionAccess::allows($user, 'recording_gu.operasional.report')) {
                $reportableTypes = $allReportTypes;
            } else {
                if (PermissionAccess::allows($user, 'recording_gu.pengeluaran.create')) {
                    $reportableTypes[] = 'pengeluaran';
                }
                if (PermissionAccess::allows($user, 'recording_gu.pengembalian.create')) {
                    $reportableTypes[] = 'pengembalian';
                }
            }
        }
        $availableJenis = $reportableTypes !== [] ? $reportableTypes : $allowedReportTypes;
        $jenis = is_string($requestedJenis) && in_array($requestedJenis, $availableJenis, true)
            ? $requestedJenis
            : ($availableJenis[0] ?? 'pengeluaran');
        $legacyReportPermission = match ($jenis) {
            'pengeluaran' => 'recording_gu.pengeluaran.create',
            'pengembalian' => 'recording_gu.pengembalian.create',
            default => null,
        };
        $reportPermissions = ['recording_gu.operasional.report'];
        if ($legacyReportPermission !== null) {
            $reportPermissions[] = $legacyReportPermission;
        }

        return view('unit-bisnis.recording-gudang-umum.operasional.index', [
            'unit' => $unit,
            'jenis' => $jenis,
            'isAdminReviewer' => $isAdminReviewer,
            'canUpdateStatus' => $canUpdateStatus,
            'canReport' => ! $isAdminReviewer && PermissionAccess::allows($user, $reportPermissions),
            'reportableJenis' => $reportableTypes,
            'historyJenis' => $allowedReportTypes,
            'buktiOperasionals' => $this->operasionalService->getReports($unit, $filters),
            'barangs' => $barangs,
            'divisis' => $divisis,
            'kategoriOptions' => $kategoriOptions,
        ]);
    }

    public function store(StoreLaporanFisikRequest $request): RedirectResponse
    {
        $user = $request->user();
        $unit = $this->unitResolver->resolve($user, 'unit_bisnis');
        abort_if(! $user instanceof User || $unit === null, 403);

        try {
            $report = $this->operasionalService->reportPhysicalActivity($unit, $user, $request->validated());
        } catch (InvalidArgumentException $exception) {
            return back()->withInput()->with('error', $exception->getMessage());
        }

        return redirect()
            ->route('unit-bisnis.operasional-gu.index', ['jenis' => $report->changes['jenis']])
            ->with('success', 'Bukti aktivitas fisik berhasil dikirim ke Admin GU. Laporan ini tidak mengubah saldo stok.');
    }

    public function updateStatus(
        UpdateLaporanFisikStatusRequest $request,
        int $reportId,
    ): RedirectResponse {
        $user = $request->user();
        $unit = $this->unitResolver->resolve($user, 'unit_bisnis');
        abort_if(! $user instanceof User || $unit === null, 403);

        try {
            $this->operasionalService->updateReportStatus($unit, $user, $reportId, $request->validated());
        } catch (InvalidArgumentException $exception) {
            return back()->withInput()->with('error', $exception->getMessage());
        }

        $returnFilters = array_filter(
            $request->only(['jenis_filter', 'status_filter', 'search']),
            static fn (mixed $value): bool => is_string($value) && trim($value) !== '',
        );
        if (isset($returnFilters['status_filter'])) {
            $returnFilters['status'] = $returnFilters['status_filter'];
            unset($returnFilters['status_filter']);
        }

        return redirect()
            ->route('unit-bisnis.operasional-gu.index', $returnFilters)
            ->with('success', 'Tindak lanjut laporan bukti fisik berhasil disimpan.');
    }
}
