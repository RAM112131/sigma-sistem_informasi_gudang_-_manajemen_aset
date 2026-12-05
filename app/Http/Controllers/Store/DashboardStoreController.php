<?php

declare(strict_types=1);

namespace App\Http\Controllers\Store;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Store\DashboardStoreService;
use Illuminate\Http\Request;
use Illuminate\View\View;

final class DashboardStoreController extends Controller
{
    public function __construct(
        private readonly DashboardStoreService $dashboardService,
    ) {}

    /**
     * Display Dashboard Gudang Store (Armada / Holding).
     */
    public function __invoke(Request $request): View
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        $dashboardData = $this->dashboardService->getDashboardData();

        return view('store.dashboard', [
            'user' => $user,
            ...$dashboardData,
        ]);
    }
}
