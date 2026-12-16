<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class CheckAccountStatus
{
    
    public function handle(Request $request, Closure $next): Response
    {
        
        $authenticatedUser = $request->user();

        if (! $authenticatedUser instanceof User) {
            return $next($request);
        }

        $user = User::withTrashed()->find($authenticatedUser->getAuthIdentifier());

        $errorMessage = match (true) {
            $user === null => 'Sesi dihentikan: Akun Anda telah dihapus secara permanen.',
            $user->trashed() => 'Sesi dihentikan: Akun Anda telah dihapus oleh Administrator.',
            ! $user->is_aktif => 'Sesi dihentikan: Akun Anda telah dinonaktifkan.',
            default => null,
        };

        if ($errorMessage === null) {
            return $next($request);
        }

        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login')->with('error', $errorMessage);
    }
}
