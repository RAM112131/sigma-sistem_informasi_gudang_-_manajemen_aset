<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\User;
use App\Services\Shared\MenuService;
use App\Support\Authorization\PermissionAccess;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class PermissionMiddleware
{
    public function handle(Request $request, Closure $next, string $permissions): Response
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        $requiredPermissions = array_values(array_filter(explode('|', $permissions)));

        if (PermissionAccess::allows($user, $requiredPermissions)) {
            return $next($request);
        }

        if ($request->isMethod('GET') && ! $request->expectsJson()) {
            $fallbackRoute = app(MenuService::class)->firstDashboardFor($user);

            if ($fallbackRoute !== null && ! $request->routeIs($fallbackRoute)) {
                return redirect()
                    ->route($fallbackRoute)
                    ->with('error', 'Anda tidak memiliki akses ke halaman tersebut. Dialihkan ke menu yang tersedia.');
            }

            if ($fallbackRoute === null && ! $request->routeIs('pending-access')) {
                return redirect()->route('pending-access');
            }
        }

        abort(403);
    }
}
