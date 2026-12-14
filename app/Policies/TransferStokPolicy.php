<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Pembelian;
use App\Models\TransferStok;
use App\Models\User;
use App\Services\Shared\UnitBisnisContextResolver;
use App\Support\Authorization\PermissionAccess;

final readonly class TransferStokPolicy
{
    public function __construct(
        private UnitBisnisContextResolver $unitResolver,
    ) {}

    public function view(User $user, TransferStok $transfer): bool
    {
        if ($user->hasAnyRole(['Super Admin', 'super_admin'])) {
            return true;
        }

        if (PermissionAccess::allows($user, ['store_transfer.read', 'store_pengeluaran.read'])
            && $this->unitResolver->userCanAccessUnit($user, (int) $transfer->unit_asal_id, false)) {
            return true;
        }

        if (PermissionAccess::allows($user, ['admin_gu.pemindahan.read', 'admin_gu.lembar_kerja.read'])
            && $this->unitResolver->userCanAccessUnit($user, (int) $transfer->unit_tujuan_id, false)) {
            return true;
        }

        return false;
    }

    public function createFromPo(User $user, Pembelian $pembelian): bool
    {
        if (! PermissionAccess::allows($user, 'store_transfer.create')) {
            return false;
        }

        if ($pembelian->tujuan_type !== 'internal_store'
            || ! in_array($pembelian->status, ['DISETUJUI', 'SEBAGIAN_DITERIMA'], true)
            || $pembelian->tujuan_unit_bisnis_id === null) {
            return false;
        }

        return $this->unitResolver->userCanAccessUnit($user, (int) $pembelian->tujuan_unit_bisnis_id);
    }

    /**
     * PRD v0.7 Sec 5.4 & 10.22-24:
     * Only AdminGU at the destination unit may post incoming transfer receipts.
     */
    public function receive(User $user, TransferStok $transfer): bool
    {
        if (! PermissionAccess::allows($user, 'admin_gu.lembar_kerja.create')) {
            return false;
        }

        $isRecordingGuOnly = $user->hasRole('Recording Gudang Umum')
            && ! $user->hasAnyRole(['Admin Gudang Umum', 'Super Admin', 'super_admin']);

        if ($isRecordingGuOnly) {
            return false;
        }

        if (! in_array(strtolower((string) $transfer->status), ['dikirim', 'diterima_sebagian'], true)) {
            return false;
        }

        return $this->unitResolver->userCanAccessUnit($user, (int) $transfer->unit_tujuan_id);
    }
}
