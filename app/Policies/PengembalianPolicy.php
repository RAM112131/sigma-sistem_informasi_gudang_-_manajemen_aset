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
        return $this->unitResolver->userCanAccessUnit($user, (int) $pengembalian->unit_bisnis_id);
    }

    public function create(User $user): bool
    {
        $isRecordingGuOnly = $user->hasRole('Recording Gudang Umum')
            && ! $user->hasAnyRole(['Admin Gudang Umum', 'Super Admin', 'super_admin']);

        return ! $isRecordingGuOnly && PermissionAccess::allows($user, 'admin_gu.lembar_kerja.create');
    }

    /**
     * PRD v0.7 RG-02:
     * Posting return to stock is locked behind explicit 'pengembalian.post' permission.
     */
    public function post(User $user, Pengembalian $pengembalian): bool
    {
        if ($pengembalian->status === 'posted' || $pengembalian->status === 'reversed') {
            return false;
        }

        return $user->checkPermissionTo('pengembalian.post', 'web')
            && $this->unitResolver->userCanAccessUnit($user, (int) $pengembalian->unit_bisnis_id, false);
    }
}
