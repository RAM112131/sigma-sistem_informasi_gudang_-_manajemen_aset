<?php

declare(strict_types=1);

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Portal\LandingModuleCatalog;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;

final class WelcomeController extends Controller
{
    public function __construct(
        private readonly LandingModuleCatalog $landingModuleCatalog,
    ) {}

    /**
     * Tampilkan halaman welcome/landing publik SIGMA (Sistem Informasi Gudang & Manajemen Aset).
     */
    public function __invoke(): View|RedirectResponse
    {
        $user = Auth::user();

        if ($user instanceof User) {
            return redirect()->route($this->dashboardRouteName($user));
        }

        $appName = (string) config('app.name', 'SIGMA');
        $version = (string) config('app.version', app()->version());

        $modules = $this->landingModuleCatalog->activeModules();
        $activeModuleCount = count($modules);

        return view('welcome', compact('appName', 'version', 'modules', 'activeModuleCount'));
    }

    private function dashboardRouteName(User $user): string
    {
        if ($user->hasAnyRole(['Super Admin', 'super_admin'])) {
            return 'admin.dashboard';
        }

        if ($user->hasAnyRole(['Admin Gudang Store', 'admin_gudang_store'])) {
            return 'store.dashboard';
        }

        if ($user->hasAnyRole(['Recording Gudang Umum', 'recording_gudang_umum'])) {
            return 'unit-bisnis.recording-gu.dashboard';
        }

        if ($user->hasAnyRole(['Admin Gudang Umum', 'admin_gudang_umum'])) {
            return 'unit-bisnis.admin-gu.dashboard';
        }

        return 'pending-access';
    }
}
