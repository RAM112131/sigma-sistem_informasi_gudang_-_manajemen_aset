<?php

declare(strict_types=1);

namespace App\Http\Controllers\SuperAdmin;

use App\Http\Controllers\Controller;
use App\Http\Requests\SuperAdmin\RestoreDatabaseRequest;
use App\Models\User;
use App\Services\SuperAdmin\DatabaseRestoreService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;

final class SystemRecoveryController extends Controller
{
    public function __construct(
        private readonly DatabaseRestoreService $databaseRestoreService,
    ) {}

    public function index(): View
    {
        return view('super-admin.system-recovery.index');
    }

    public function restore(RestoreDatabaseRequest $request): RedirectResponse
    {
        $actor = $request->user();
        abort_unless($actor instanceof User, 401);

        $auditRecorded = $this->databaseRestoreService->restore(
            $request->validated(),
            $actor,
            $request->ip(),
            $request->userAgent(),
        );

        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        $message = $auditRecorded
            ? 'Database berhasil dipulihkan. Silakan masuk kembali menggunakan akun dari backup.'
            : 'Database berhasil dipulihkan, tetapi catatan audit tidak dapat disimpan. Periksa log aplikasi.';

        return redirect()->route('login')->with('status', $message);
    }
}
