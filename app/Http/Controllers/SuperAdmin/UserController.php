<?php

declare(strict_types=1);

namespace App\Http\Controllers\SuperAdmin;

use App\Http\Controllers\Controller;
use App\Http\Requests\SuperAdmin\DeleteUserRequest;
use App\Http\Requests\SuperAdmin\IndexUserRequest;
use App\Http\Requests\SuperAdmin\StoreUserRequest;
use App\Http\Requests\SuperAdmin\UpdateUserRequest;
use App\Models\User;
use App\Services\SuperAdmin\UserService;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

final class UserController extends Controller
{
    public function __construct(
        private readonly UserService $userService,
    ) {}

    /**
     * Display a listing of system user accounts.
     */
    public function index(IndexUserRequest $request): View
    {
        $filters = $request->validated();

        $data = $this->userService->getListingData($filters);

        $viewName = view()->exists('super-admin.users.index') ? 'super-admin.users.index' : 'admin.users.index';

        return view($viewName, $data);
    }

    /**
     * Display the user creation form.
     */
    public function create(): View
    {
        return $this->formView();
    }

    /**
     * Display the user editing form.
     */
    public function edit(User $user): View
    {
        return $this->formView($user);
    }

    /**
     * Store a newly created system user account.
     */
    public function store(StoreUserRequest $request): RedirectResponse
    {
        $actor = $request->user();
        abort_unless($actor instanceof User, 401);

        $this->userService->create(
            $request->validated(),
            $actor,
            $request->ip(),
            $request->userAgent(),
        );

        return redirect()->route('admin.users.index')->with('success', 'User berhasil ditambahkan.');
    }

    /**
     * Update the specified system user account.
     */
    public function update(UpdateUserRequest $request, User $user): RedirectResponse
    {
        $actor = $request->user();
        abort_unless($actor instanceof User, 401);

        $this->userService->update(
            $user,
            $request->validated(),
            $actor,
            $request->ip(),
            $request->userAgent(),
        );

        return redirect()->route('admin.users.index')->with('success', 'User berhasil diperbarui.');
    }

    /**
     * Remove the specified system user account.
     */
    public function destroy(DeleteUserRequest $request, User $user): RedirectResponse
    {
        $actor = $request->user();
        abort_unless($actor instanceof User, 401);

        if (! $this->userService->delete($user, $actor, $request->ip(), $request->userAgent())) {
            $message = $user->is($actor)
                ? 'Anda tidak dapat menghapus akun Anda sendiri.'
                : 'Sistem harus memiliki minimal satu Super Admin aktif.';

            return redirect()->route('admin.users.index')->with('error', $message);
        }

        return redirect()->route('admin.users.index')->with('success', 'User berhasil dihapus.');
    }

    /**
     * Helper to render create and edit form views consistently.
     */
    private function formView(?User $user = null): View
    {
        $viewName = view()->exists('super-admin.users.form') ? 'super-admin.users.form' : 'admin.users.form';
        $oldInput = session()->has('errors') ? session()->getOldInput() : [];

        return view($viewName, $this->userService->getFormData($user, $oldInput));
    }
}
