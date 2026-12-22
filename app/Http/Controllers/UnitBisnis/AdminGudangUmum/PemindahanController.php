<?php

declare(strict_types=1);

namespace App\Http\Controllers\UnitBisnis\AdminGudangUmum;

use App\Http\Controllers\Controller;
use App\Http\Requests\UnitBisnis\AdminGudangUmum\FilterPemindahanRequest;
use App\Models\User;
use App\Services\Shared\UnitBisnisContextResolver;
use App\Services\UnitBisnis\AdminGudangUmumService;
use App\Services\UnitBisnis\LembarKerjaHarianService;
use Illuminate\View\View;

final class PemindahanController extends Controller
{
    public function __construct(
        private readonly AdminGudangUmumService $adminService,
        private readonly UnitBisnisContextResolver $unitResolver,
        private readonly LembarKerjaHarianService $lembarKerjaService,
    ) {}

    public function index(FilterPemindahanRequest $request): View
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        $unit = $this->unitResolver->resolve($user, 'unit_bisnis');
        abort_if($unit === null, 404, 'Unit Bisnis tidak ditemukan.');

        $filters = $request->validated();
        $pageData = $this->adminService->getTransferPageData(
            $filters['status'] ?? null,
            $unit,
        );

        return view(
            'unit-bisnis.admin-gudang-umum.pemindahan.index',
            [
                ...$pageData,
                'gudang' => $unit,
                'pendingStorePengeluarans' => $this->lembarKerjaService->getPendingStorePengeluarans($unit),
                'canConfirmReceipt' => false,
                'listingRoute' => 'unit-bisnis.admin-gu.pemindahan.index',
                'confirmationRoute' => null,
            ],
        );
    }
}
