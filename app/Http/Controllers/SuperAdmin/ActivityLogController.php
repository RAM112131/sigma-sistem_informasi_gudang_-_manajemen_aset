<?php

declare(strict_types=1);

namespace App\Http\Controllers\SuperAdmin;

use App\Http\Controllers\Controller;
use App\Http\Requests\SuperAdmin\IndexActivityLogRequest;
use App\Services\SuperAdmin\ActivityLogService;
use Illuminate\Contracts\View\View;

final class ActivityLogController extends Controller
{
    public function __construct(
        private readonly ActivityLogService $activityLogService,
    ) {}

    public function index(IndexActivityLogRequest $request): View
    {
        $filters = $request->validated();

        return view('super-admin.activity-log.index', [
            ...$this->activityLogService->getListingData($filters),
            'filters' => $filters,
        ]);
    }
}
