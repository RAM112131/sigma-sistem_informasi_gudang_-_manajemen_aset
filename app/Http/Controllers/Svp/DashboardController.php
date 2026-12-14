<?php

declare(strict_types=1);

namespace App\Http\Controllers\Svp;

use App\Http\Controllers\Controller;
use App\Services\Svp\SvpPoService;
use Illuminate\View\View;

final class DashboardController extends Controller
{
    public function __construct(
        private readonly SvpPoService $svpPoService,
    ) {}

    public function __invoke(): View
    {
        return view('svp.dashboard', $this->svpPoService->getDashboardData());
    }
}
