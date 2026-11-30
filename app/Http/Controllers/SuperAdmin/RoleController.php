<?php

declare(strict_types=1);

namespace App\Http\Controllers\SuperAdmin;

use App\Http\Controllers\Controller;
use App\Http\Requests\SuperAdmin\DeleteRoleRequest;
use App\Http\Requests\SuperAdmin\StoreRoleRequest;
use App\Http\Requests\SuperAdmin\UpdateRoleRequest;
use App\Models\User;
use App\Services\SuperAdmin\RoleService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Spatie\Permission\Models\Role;

final class RoleController extends Controller
{
    public function __construct(
        private readonly RoleService $roleService,
    ) {}

    public function index(): View
    {
        return view('super-admin.roles.index', [
            'roles' => $this->roleService->paginate(),
        ]);
    }

    public function create(): View
    {
        return view('super-admin.roles.form', $this->roleService->formData());
    }

    public function store(StoreRoleRequest $request): RedirectResponse
    {
        $actor = $request->user();
        abort_unless($actor instanceof User, 401);

        $role = $this->roleService->create(
            $request->validated(),
            $actor,
            $request->ip(),
            $request->userAgent(),
        );

        return redirect()->route('admin.roles.index')
            ->with('success', "Role '{$role->name}' berhasil dibuat.");
    }

    public function edit(Role $role): View
    {
        abort_unless($role->guard_name === 'web', 404);

        return view('super-admin.roles.form', $this->roleService->formData($role));
    }

    public function update(UpdateRoleRequest $request, Role $role): RedirectResponse
    {
        abort_unless($role->guard_name === 'web', 404);
        $actor = $request->user();
        abort_unless($actor instanceof User, 401);

        $role = $this->roleService->update(
            $role,
            $request->validated(),
            $actor,
            $request->ip(),
            $request->userAgent(),
        );

        return redirect()->route('admin.roles.index')
            ->with('success', "Role '{$role->name}' berhasil diperbarui.");
    }

    public function destroy(DeleteRoleRequest $request, Role $role): RedirectResponse
    {
        abort_unless($role->guard_name === 'web', 404);
        $actor = $request->user();
        abort_unless($actor instanceof User, 401);

        $name = $role->name;
        $this->roleService->delete($role, $actor, $request->ip(), $request->userAgent());

        return redirect()->route('admin.roles.index')
            ->with('success', "Role '{$name}' berhasil dihapus.");
    }
}
