<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Pembelian;
use App\Models\User;
use App\Services\Shared\UnitBisnisContextResolver;
use App\Support\Authorization\PermissionAccess;

final readonly class PembelianPolicy
{
    public function __construct(
        private UnitBisnisContextResolver $unitResolver,
    ) {}

    public function viewAny(User $user): bool
    {
        return PermissionAccess::allows($user, [
            'svp.po.read',
            'admin_gu.po.read',
            'recording_gu.po.read',
            'store_transfer.read',
        ]);
    }

    public function view(User $user, Pembelian $pembelian): bool
    {
        if ($user->hasAnyRole(['Super Admin', 'super_admin'])) {
            return true;
        }

        if ($user->hasRole('SVP') && PermissionAccess::allows($user, 'svp.po.read')) {
            return true;
        }

        if (PermissionAccess::allows($user, 'store_transfer.read')
            && $pembelian->tujuan_type === 'internal_store'
            && $pembelian->tujuan_unit_bisnis_id !== null
            && in_array($pembelian->status, ['DISETUJUI', 'SEBAGIAN_DITERIMA', 'SELESAI'], true)
            && $this->unitResolver->userCanAccessUnit($user, (int) $pembelian->tujuan_unit_bisnis_id, false)) {
            return true;
        }

        if (PermissionAccess::allows($user, ['admin_gu.po.read', 'recording_gu.po.read'])) {
            return $this->unitResolver->userCanAccessUnit($user, (int) $pembelian->unit_bisnis_id, false);
        }

        return false;
    }

    public function create(User $user, ?string $tujuanType = null): bool
    {
        $hasCreatePermission = PermissionAccess::allows($user, ['admin_gu.po.create', 'recording_gu.po.create']);
        if (! $hasCreatePermission) {
            return false;
        }

        $isRecordingGuOnly = $user->hasRole('Recording Gudang Umum')
            && ! $user->hasAnyRole(['Admin Gudang Umum', 'Super Admin', 'super_admin']);

        if ($isRecordingGuOnly && $tujuanType === 'external_supplier') {
            return false;
        }

        return true;
    }

    public function submit(User $user, Pembelian $pembelian): bool
    {
        if (! PermissionAccess::allows($user, ['admin_gu.po.create', 'recording_gu.po.create'])) {
            return false;
        }

        if ($pembelian->status !== 'DRAFT') {
            return false;
        }

        return $this->unitResolver->userCanAccessUnit($user, (int) $pembelian->unit_bisnis_id);
    }

    public function revise(User $user, Pembelian $pembelian): bool
    {
        if (! PermissionAccess::allows($user, ['admin_gu.po.create', 'recording_gu.po.create'])) {
            return false;
        }

        if ($pembelian->status !== 'DITOLAK') {
            return false;
        }

        return $this->unitResolver->userCanAccessUnit($user, (int) $pembelian->unit_bisnis_id);
    }

    /**
     * PRD v0.7 Sec 3, 3.3, 12.1 #4:
     * Only SVP with explicit svp.po.approve approves/rejects GU POs; SuperAdmin is not an automatic approver
     * and creators may never approve their own PO.
     */
    public function approve(User $user, Pembelian $pembelian): bool
    {
        if ($pembelian->status !== 'DIAJUKAN') {
            return false;
        }

        if ((int) $pembelian->dibuat_oleh === (int) $user->getKey()) {
            return false;
        }

        return $user->hasRole('SVP') && $user->checkPermissionTo('svp.po.approve', 'web');
    }

    public function reject(User $user, Pembelian $pembelian): bool
    {
        return $this->approve($user, $pembelian);
    }
}
