<?php

declare(strict_types=1);

namespace App\Http\Controllers\SuperAdmin;

use App\Http\Controllers\Controller;
use App\Http\Requests\SuperAdmin\IndexActivityLogRequest;
use App\Http\Requests\SuperAdmin\SearchSuperAdminRequest;
use App\Services\SemanticSearchService;
use App\Services\SuperAdmin\ActivityLogService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;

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

    public function search(SearchSuperAdminRequest $request, SemanticSearchService $search): JsonResponse
    {
        $query = $request->validated('q');
        $data = $search->suggest('audit_logs', $query);

        return response()->json([
            'query' => $query,
            'data' => $data,
            'message' => $data === [] ? "Tidak ditemukan aktivitas yang cocok untuk \"{$query}\"." : null,
        ]);
    }
}
