<?php

declare(strict_types=1);

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Models\AuditLog;
use App\Models\User;
use App\Services\Shared\MenuService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

final class LoginController extends Controller
{
    public function __construct(
        private readonly MenuService $menuService,
    ) {}

    
    public function create(): View|RedirectResponse
    {
        if (Auth::check()) {
            $user = Auth::user();

            return redirect()->intended(
                $user instanceof User ? $this->dashboardRoute($user) : route('pending-access'),
            );
        }

        return view('auth.login', [
            'appName' => config('app.name', 'SIGMA'),
            'version' => config('app.version', app()->version()),
        ]);
    }

    
    public function store(LoginRequest $request): RedirectResponse
    {
        $request->authenticate();

        $request->session()->regenerate();
        $request->session()->forget('url.intended');

        $user = Auth::user();
        if ($user) {
            session(['user_logged_in_id' => $user->id]);
            $user->loadMissing('roles');


            app()->terminating(function () use ($user, $request): void {
                try {
                    AuditLog::create([
                        'causer_type' => User::class,
                        'causer_id' => $user->id,
                        'action' => 'login',
                        'subject_type' => User::class,
                        'subject_id' => $user->id,
                        'description' => 'Login ke sistem',
                        'ip_address' => $request->ip(),
                        'user_agent' => $request->header('User-Agent'),
                    ]);
                } catch (\Throwable) {

                }
            });
        }
        $userName = $user?->name ?? 'Pengguna';

        $dashboardRoute = $user instanceof User
            ? $this->dashboardRoute($user)
            : route('pending-access');

        return redirect($dashboardRoute)
            ->with('status', 'Selamat datang kembali, '.$userName.'!');
    }

    private function dashboardRoute(User $user): string
    {
        $dashboard = $this->menuService->firstDashboardFor($user);

        return $dashboard === null ? route('pending-access') : route($dashboard);
    }

    
    public function destroy(Request $request): RedirectResponse
    {
        $user = Auth::user();

        Auth::guard('web')->logout();
        $request->session()->forget('user_logged_in_id');
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        if ($user) {
            app()->terminating(function () use ($user, $request): void {
                try {
                    AuditLog::create([
                        'causer_type' => User::class,
                        'causer_id' => $user->id,
                        'action' => 'logout',
                        'subject_type' => User::class,
                        'subject_id' => $user->id,
                        'description' => 'Logout dari sistem',
                        'ip_address' => $request->ip(),
                        'user_agent' => $request->header('User-Agent'),
                    ]);
                } catch (\Throwable) {

                }
            });
        }

        return redirect()->route('welcome')
            ->with('status', 'Anda telah keluar dari sistem.');
    }
}
