<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\UnitBisnis;
use App\Models\User;
use App\Services\Shared\UnitBisnisContextResolver;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class SetActiveUnitBisnis
{
    public const SESSION_KEY = 'active_unit_bisnis_id';

    public function __construct(private readonly UnitBisnisContextResolver $resolver) {}

    /**
     * Resolve the active business unit from route/query/session and persist it.
     *
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next, string $scope = 'all'): Response
    {
        $user = $request->user();

        $requested = $this->requestedUnitId($request);
        $sessionUnitId = $request->session()->get(self::SESSION_KEY);
        $sessionUnitId = is_numeric($sessionUnitId) ? (int) $sessionUnitId : null;

        $activeUnit = $this->resolveAllowedUnit($user, $scope, $requested ?? $sessionUnitId);

        if ($activeUnit instanceof UnitBisnis) {
            $request->session()->put(self::SESSION_KEY, $activeUnit->id);
            $request->attributes->set('activeUnitBisnis', $activeUnit);
            view()->share('activeUnitBisnis', $activeUnit);
        }

        return $next($request);
    }

    private function requestedUnitId(Request $request): ?int
    {
        $candidate = $request->route('unitBisnis');

        if ($candidate instanceof UnitBisnis) {
            return $candidate->id;
        }

        if (is_numeric($candidate)) {
            return (int) $candidate;
        }

        $query = $request->query('unit_id');

        return is_numeric($query) ? (int) $query : null;
    }

    private function resolveAllowedUnit(?User $user, string $scope, ?int $requestedUnitId): ?UnitBisnis
    {
        $normalizedScope = in_array($scope, ['store', 'unit_bisnis'], true) ? $scope : null;

        if ($user instanceof User) {
            $user->loadMissing(['unitBisnis' => static fn ($query) => $query
                ->where('is_aktif', true)
                ->orderBy('unit_bisnis.id')]);

            $assigned = $user->unitBisnis;

            if ($requestedUnitId !== null && $assigned->contains('id', $requestedUnitId)) {
                return $assigned->firstWhere('id', $requestedUnitId);
            }

            if ($normalizedScope !== null) {
                return $this->resolver->resolve($user, $normalizedScope, $requestedUnitId);
            }

            return $assigned->first() ?? $this->resolver->resolve($user, 'store', $requestedUnitId);
        }

        if ($normalizedScope !== null) {
            return $this->resolver->resolve(null, $normalizedScope, $requestedUnitId);
        }

        return $this->resolver->resolve(null, 'store', $requestedUnitId);
    }
}
