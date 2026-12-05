<?php

declare(strict_types=1);

namespace App\Http\Controllers\SuperAdmin;

use App\Http\Controllers\Controller;
use App\Http\Requests\SuperAdmin\DeleteUserRequest;
use App\Http\Requests\SuperAdmin\IndexUserRequest;
use App\Http\Requests\SuperAdmin\SearchSuperAdminRequest;
use App\Http\Requests\SuperAdmin\StoreUserRequest;
use App\Http\Requests\SuperAdmin\UpdateUserRequest;
use App\Models\User;
use App\Services\SemanticSearchService;
use App\Services\SuperAdmin\UserService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

final class UserController extends Controller
{
    public function __construct(
        private readonly UserService $userService,
    ) {}

    public function index(IndexUserRequest $request): View
    {
        $filters = $request->validated();

        return view('super-admin.users.index', [
            'users' => $this->userService->paginate($filters),
            'filters' => $filters,
            'roles' => $this->userService->roleOptions(),
        ]);
    }

    public function search(SearchSuperAdminRequest $request, SemanticSearchService $search): JsonResponse
    {
        $query = $request->validated('q');
        $data = $search->suggest('users', $query);

        return response()->json([
            'query' => $query,
            'data' => $data,
            'message' => $data === [] ? "Tidak ditemukan pengguna yang cocok untuk \"{$query}\"." : null,
        ]);
    }

    public function create(Request $request): View
    {
        return view('super-admin.users.form', [
            ...$this->userService->formData(),
            'oldInput' => $request->session()->getOldInput(),
        ]);
    }

    public function store(StoreUserRequest $request): RedirectResponse
    {
        $actor = $request->user();
        abort_unless($actor instanceof User, 401);

        $user = $this->userService->create(
            $request->validated(),
            $actor,
            $request->ip(),
            $request->userAgent(),
        );

        return redirect()->route('admin.users.index')
            ->with('success', "Pengguna '{$user->name}' berhasil dibuat.");
    }

    public function edit(Request $request, User $user): View
    {
        return view('super-admin.users.form', [
            ...$this->userService->formData($user),
            'oldInput' => $request->session()->getOldInput(),
        ]);
    }

    public function update(UpdateUserRequest $request, User $user): RedirectResponse
    {
        $actor = $request->user();
        abort_unless($actor instanceof User, 401);

        $user = $this->userService->update(
            $user,
            $request->validated(),
            $actor,
            $request->ip(),
            $request->userAgent(),
        );

        return redirect()->route('admin.users.index')
            ->with('success', "Pengguna '{$user->name}' berhasil diperbarui.");
    }

    public function destroy(DeleteUserRequest $request, User $user): RedirectResponse
    {
        $actor = $request->user();
        abort_unless($actor instanceof User, 401);

        $name = $user->name;
        $this->userService->delete($user, $actor, $request->ip(), $request->userAgent());

        return redirect()->route('admin.users.index')
            ->with('success', "Pengguna '{$name}' berhasil dihapus.");
    }
}
