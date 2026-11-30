<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class PermissionOrRoleMiddleware
{
    public function handle(Request $request, Closure $next, string $rolesOrPermissions): Response
    {
        $user = $request->user();
        abort_unless($user !== null, 401);

        $abilities = array_values(array_filter(explode('|', $rolesOrPermissions)));
        $roles = ['Super Admin', 'super_admin'];
        $permissions = array_values(array_diff($abilities, $roles));
        $permissions = array_values(array_unique(array_merge(
            $permissions,
            ...array_map(
                fn (string $permission): array => $this->permissionAliases($permission),
                $permissions,
            ),
        )));

        abort_unless(
            $user->hasAnyRole($roles)
                || $user->canAny($permissions)
                || $this->legacyRoleAccess($request, $user),
            403,
        );

        return $next($request);
    }

    /**
     * Legacy permissions remain valid capabilities while new matrix entries use
     * the canonical resource.read/resource.create naming.
     *
     * @return list<string>
     */
    private function permissionAliases(string $permission): array
    {
        return match ($permission) {
            'barang.read' => [
                'barang.view',
                'barang.manage',
                'barang.import',
                'kategori.read',
                'satuan.read',
                'area.read',
            ],
            'kategori.read' => ['kategori.manage', 'kategori.create'],
            'satuan.read' => ['satuan.manage', 'satuan.create'],
            'store_stok.read' => ['store.view', 'store.read'],
            'store_penerimaan.read' => ['store.view', 'store.read', 'store.penerimaan'],
            'store_penerimaan.create' => ['store.create', 'store.penerimaan'],
            'store_pengeluaran.read' => ['store.distribusi'],
            'store_pengeluaran.create', 'store_pengeluaran.update' => ['store.distribusi'],
            'store_laporan.read' => ['store_laporan.export', 'laporan.read', 'laporan.view', 'laporan.export'],
            'stokunitbisnis.read' => ['stokunitbisnis.view', 'barang.read', 'barang.view'],
            'stokunitbisnis.create' => ['stok_awal.import'],
            'stok_opname.read' => ['stok_opname.input'],
            'penerimaan.read' => ['penerimaan.input'],
            'penerimaan.create' => ['penerimaan.input'],
            'pengeluaran.read' => ['pengeluaran.input'],
            'pengeluaran.create' => ['pengeluaran.input'],
            'retur.read' => ['retur.input'],
            'retur.create' => ['retur.input'],
            'laporan.read' => ['laporan.view'],
            default => [],
        };
    }

    private function legacyRoleAccess(Request $request, object $user): bool
    {
        if (! $user->getAllPermissions()->isEmpty()) {
            return false;
        }

        $routeName = (string) $request->route()?->getName();

        if (str_contains($routeName, 'recording-gu')) {
            return $user->hasAnyRole(['Recording Gudang Umum', 'recording_gudang_umum']);
        }

        if (str_contains($routeName, 'admin-gu')) {
            return $user->hasAnyRole(['Admin Gudang Umum', 'admin_gudang_umum']);
        }

        if (str_starts_with($routeName, 'store.')) {
            return $user->hasAnyRole(['Admin Gudang Store', 'admin_gudang_store']);
        }

        return $user->hasAnyRole([
            'Admin Gudang Store',
            'admin_gudang_store',
            'Admin Gudang Umum',
            'admin_gudang_umum',
            'Recording Gudang Umum',
            'recording_gudang_umum',
        ]);
    }
}
