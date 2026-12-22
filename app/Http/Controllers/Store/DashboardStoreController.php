<?php

declare(strict_types=1);

namespace App\Http\Controllers\Store;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Shared\UnitBisnisContextResolver;
use App\Services\Store\DashboardStoreService;
use Illuminate\Http\Request;
use Illuminate\View\View;

final class DashboardStoreController extends Controller
{
    public function __construct(
        private readonly DashboardStoreService $dashboardService,
        private readonly UnitBisnisContextResolver $unitResolver,
    ) {}

    public function __invoke(Request $request): View
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        $storeUnit = $this->unitResolver->resolve($user, 'store');
        $dashboardData = $this->dashboardService->getDashboardData($storeUnit?->id);

        return view('store.dashboard', [
            'user' => $user,
            ...$dashboardData,
        ]);
    }
}
