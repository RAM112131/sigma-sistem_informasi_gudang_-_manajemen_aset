<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Penerimaan;
use App\Models\User;
use App\Services\Shared\UnitBisnisContextResolver;
use App\Support\Authorization\PermissionAccess;

final readonly class PenerimaanPolicy
{
    public function __construct(
        private UnitBisnisContextResolver $unitResolver,
    ) {}

    public function viewAny(User $user): bool
    {
        return PermissionAccess::allows($user, [
            'admin_gu.lembar_kerja.read',
            'recording_gu.penerimaan.read',
            'store_penerimaan.read',
        ]);
    }

    public function view(User $user, Penerimaan $penerimaan): bool
    {
        if (! $this->viewAny($user)) {
            return false;
        }

        return $this->unitResolver->userCanAccessUnit($user, (int) $penerimaan->unit_bisnis_id);
    }

    public function create(User $user, string $scope = 'unit_bisnis'): bool
    {
        if ($scope === 'store') {
            return PermissionAccess::allows($user, 'store_penerimaan.create');
        }

        $isRecordingGuOnly = $user->hasRole('Recording Gudang Umum')
            && ! $user->hasAnyRole(['Admin Gudang Umum', 'Super Admin', 'super_admin']);

        return ! $isRecordingGuOnly && PermissionAccess::allows($user, 'admin_gu.lembar_kerja.create');
    }

    public function post(User $user, Penerimaan $penerimaan): bool
    {
        if ($penerimaan->status !== 'draft') {
            return false;
        }

        $isRecordingGuOnly = $user->hasRole('Recording Gudang Umum')
            && ! $user->hasAnyRole(['Admin Gudang Umum', 'Super Admin', 'super_admin']);

        if ($isRecordingGuOnly) {
            return false;
        }

        return $this->unitResolver->userCanAccessUnit($user, (int) $penerimaan->unit_bisnis_id)
            && PermissionAccess::allows($user, ['admin_gu.lembar_kerja.create', 'store_penerimaan.create']);
    }

    public function delete(User $user, Penerimaan $penerimaan): bool
    {
        if ($penerimaan->status !== 'draft') {
            return false;
        }

        $isRecordingGuOnly = $user->hasRole('Recording Gudang Umum')
            && ! $user->hasAnyRole(['Admin Gudang Umum', 'Super Admin', 'super_admin']);

        if ($isRecordingGuOnly) {
            return false;
        }

        return $this->unitResolver->userCanAccessUnit($user, (int) $penerimaan->unit_bisnis_id)
            && PermissionAccess::allows($user, ['admin_gu.lembar_kerja.create', 'store_penerimaan.create']);
    }
}
