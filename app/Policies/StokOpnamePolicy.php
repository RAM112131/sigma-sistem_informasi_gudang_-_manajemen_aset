<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\StokOpname;
use App\Models\User;
use App\Services\Shared\UnitBisnisContextResolver;
use App\Support\Authorization\PermissionAccess;

final readonly class StokOpnamePolicy
{
    public function __construct(
        private UnitBisnisContextResolver $unitResolver,
    ) {}

    public function view(User $user, StokOpname $opname): bool
    {
        if (! PermissionAccess::allows($user, 'admin_gu.stok_opname.read')) {
            return false;
        }

        return $this->unitResolver->userCanAccessUnit($user, (int) $opname->unit_bisnis_id);
    }

    public function saveDraft(User $user, ?StokOpname $opname = null): bool
    {
        $isRecordingGuOnly = $user->hasRole('Recording Gudang Umum')
            && ! $user->hasAnyRole(['Admin Gudang Umum', 'Super Admin', 'super_admin']);

        if ($isRecordingGuOnly || ! PermissionAccess::allows($user, 'admin_gu.stok_opname.create')) {
            return false;
        }

        if ($opname === null) {
            return true;
        }

        return $opname->status === 'draft'
            && $this->unitResolver->userCanAccessUnit($user, (int) $opname->unit_bisnis_id);
    }

    /**
     * PRD v0.7 Sec 5.8 & RG-03:
     * Opname stock adjustment requires explicit 'opname.adjust.approve' permission.
     */
    public function approveAdjustment(User $user, ?StokOpname $opname = null): bool
    {
        if (! $user->checkPermissionTo('opname.adjust.approve', 'web')) {
            return false;
        }

        if ($opname === null) {
            return true;
        }

        return $this->unitResolver->userCanAccessUnit($user, (int) $opname->unit_bisnis_id, false);
    }
}
