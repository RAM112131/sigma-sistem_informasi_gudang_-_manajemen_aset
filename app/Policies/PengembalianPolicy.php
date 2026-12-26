<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Pengembalian;
use App\Models\User;
use App\Services\Shared\UnitBisnisContextResolver;
use App\Support\Authorization\PermissionAccess;

final readonly class PengembalianPolicy
{
    public function __construct(
        private UnitBisnisContextResolver $unitResolver,
    ) {}

    public function view(User $user, Pengembalian $pengembalian): bool
    {
        return PermissionAccess::allows($user, [
            'admin_gu.pengembalian.read',
            'admin_gu.pengembalian.create',
            'admin_gu.lembar_kerja.read',
            'admin_gu.lembar_kerja.create',
        ]) && $this->unitResolver->userCanAccessUnit($user, (int) $pengembalian->unit_bisnis_id);
    }

    public function create(User $user): bool
    {
        $isRecordingGuOnly = $user->hasRole('Recording Gudang Umum')
            && ! $user->hasAnyRole(['Admin Gudang Umum', 'Super Admin', 'super_admin']);

        return ! $isRecordingGuOnly && PermissionAccess::allows($user, [
            'admin_gu.pengembalian.create',
            'admin_gu.lembar_kerja.create',
        ]);
    }

    
    public function post(User $user, Pengembalian $pengembalian): bool
    {
        if ($pengembalian->status === 'posted' || $pengembalian->status === 'reversed') {
            return false;
        }

        return $user->checkPermissionTo('pengembalian.post', 'web')
            && $this->unitResolver->userCanAccessUnit($user, (int) $pengembalian->unit_bisnis_id, false);
    }
}
