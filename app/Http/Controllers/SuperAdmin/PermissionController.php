<?php

declare(strict_types=1);

namespace App\Http\Controllers\SuperAdmin;

use App\Http\Controllers\Controller;
use App\Http\Requests\SuperAdmin\DeletePermissionRequest;
use App\Http\Requests\SuperAdmin\SyncPermissionsRequest;
use App\Models\User;
use App\Services\SuperAdmin\PermissionService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Spatie\Permission\Models\Permission;

final class PermissionController extends Controller
{
    public function __construct(
        private readonly PermissionService $permissionService,
    ) {}

    public function index(): View
    {
        $groups = $this->permissionService->groupedPermissions();
        $permissions = collect($groups)->flatMap(
            static fn (array $group): array => $group['permissions'],
        );

        return view('super-admin.permissions.index', [
            'groups' => $groups,
            'stats' => [
                'detected' => $permissions->where('discovered', true)->count(),
                'saved' => $permissions->where('discovered', true)->where('exists', true)->count(),
                'pending' => $permissions->where('discovered', true)->where('exists', false)->count(),
            ],
        ]);
    }

    public function synchronize(SyncPermissionsRequest $request): RedirectResponse
    {
        $actor = $request->user();
        abort_unless($actor instanceof User, 401);

        $result = $this->permissionService->synchronizeDefinitions(
            $actor,
            $request->ip(),
            $request->userAgent(),
        );

        $message = $result['created'] === []
            ? 'Permission sudah sinkron. Tidak ada permission baru ditemukan.'
            : count($result['created']).' permission baru disinkronkan dari '.$result['total'].' permission yang terdeteksi.';

        return redirect()->route('admin.permissions.index')->with('success', $message);
    }

    public function destroy(DeletePermissionRequest $request, Permission $permission): RedirectResponse
    {
        abort_unless($permission->guard_name === 'web', 404);
        $actor = $request->user();
        abort_unless($actor instanceof User, 401);

        $name = $permission->name;
        $this->permissionService->deleteUnusedPermission(
            $permission,
            $actor,
            $request->ip(),
            $request->userAgent(),
        );

        return redirect()->route('admin.permissions.index')
            ->with('success', "Permission '{$name}' berhasil dihapus.");
    }
}
