<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Support\Authorization\PermissionAccess;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class PermissionMiddleware
{
    public function handle(Request $request, Closure $next, string $permissions): Response
    {
        $user = $request->user();
        abort_unless($user !== null, 401);

        abort_unless(
            PermissionAccess::allows(
                $user,
                array_values(array_filter(explode('|', $permissions))),
            ),
            403,
        );

        return $next($request);
    }
}
