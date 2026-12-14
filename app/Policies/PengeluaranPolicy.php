<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Pengeluaran;
use App\Models\User;
use App\Services\Shared\UnitBisnisContextResolver;
use App\Support\Authorization\PermissionAccess;

final readonly class PengeluaranPolicy
{
    public function __construct(
        private UnitBisnisContextResolver $unitResolver,
    ) {}

    public function viewAny(User $user): bool
    {
        return PermissionAccess::allows($user, [
            'admin_gu.lembar_kerja.read',
            'recording_gu.pengeluaran.read',
        ]);
    }

    public function view(User $user, Pengeluaran $pengeluaran): bool
    {
        if (! $this->viewAny($user)) {
            return false;
        }

        return $this->unitResolver->userCanAccessUnit($user, (int) $pengeluaran->unit_bisnis_id);
    }

    public function create(User $user): bool
    {
        $isRecordingGuOnly = $user->hasRole('Recording Gudang Umum')
            && ! $user->hasAnyRole(['Admin Gudang Umum', 'Super Admin', 'super_admin']);

        return ! $isRecordingGuOnly && PermissionAccess::allows($user, 'admin_gu.lembar_kerja.create');
    }

    public function createDraftByRecording(User $user): bool
    {
        return PermissionAccess::allows($user, ['recording_gu.pengeluaran.create', 'admin_gu.lembar_kerja.create']);
    }

    public function post(User $user, Pengeluaran $pengeluaran): bool
    {
        if (! in_array($pengeluaran->status, ['draft', 'menunggu_rekonsiliasi'], true)) {
            return false;
        }

        return $this->create($user)
            && $this->unitResolver->userCanAccessUnit($user, (int) $pengeluaran->unit_bisnis_id);
    }
}
