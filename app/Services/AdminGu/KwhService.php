<?php

declare(strict_types=1);

namespace App\Services\AdminGu;

use App\Models\Gudang;
use App\Models\KwhCatatan;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class KwhService
{
    public function pageData(Gudang $gudang, array $filters): LengthAwarePaginator
    {
        $month = $filters['bulan'] ?? null;
        $monthStart = $month !== null
            ? Carbon::createFromFormat('Y-m', (string) $month)->startOfMonth()->toDateString()
            : null;
        $monthEnd = $month !== null
            ? Carbon::createFromFormat('Y-m', (string) $month)->endOfMonth()->toDateString()
            : null;

        return KwhCatatan::query()
            ->where('gudang_id', $gudang->getKey())
            ->when($monthStart !== null, fn ($query) => $query->whereBetween('tanggal', [$monthStart, $monthEnd]))
            ->with('pencatat:id,name')
            ->orderByDesc('tanggal')
            ->paginate(15)
            ->withQueryString();
    }

    public function save(User $user, Gudang $gudang, array $validated): KwhCatatan
    {
        return DB::transaction(function () use ($user, $gudang, $validated): KwhCatatan {
            $previous = KwhCatatan::query()
                ->where('gudang_id', $gudang->getKey())
                ->where('tanggal', '<', $validated['tanggal'])
                ->orderByDesc('tanggal')
                ->first();

            $previousLwbp = (float) ($previous?->lwbp_meter ?? 0);
            $previousWbp = (float) ($previous?->wbp_meter ?? 0);
            $lwbp = (float) $validated['lwbp_meter'];
            $wbp = (float) $validated['wbp_meter'];

            if ($lwbp < $previousLwbp || $wbp < $previousWbp) {
                throw ValidationException::withMessages([
                    'tanggal' => 'Meter baru tidak boleh lebih kecil dari pencatatan sebelumnya.',
                ]);
            }

            $selisihLwbp = round(($lwbp - $previousLwbp) * (float) $validated['ct_factor'], 2);
            $selisihWbp = round(($wbp - $previousWbp) * (float) $validated['ct_factor'], 2);
            $nominalLwbp = round($selisihLwbp * (float) $validated['tarif_lwbp'], 2);
            $nominalWbp = round($selisihWbp * (float) $validated['tarif_wbp'], 2);

            return KwhCatatan::updateOrCreate(
                [
                    'gudang_id' => $gudang->getKey(),
                    'tanggal' => $validated['tanggal'],
                ],
                [
                    'lwbp_meter' => $lwbp,
                    'wbp_meter' => $wbp,
                    'selisih_lwbp' => $selisihLwbp,
                    'selisih_wbp' => $selisihWbp,
                    'ct_factor' => $validated['ct_factor'],
                    'tarif_lwbp' => $validated['tarif_lwbp'],
                    'tarif_wbp' => $validated['tarif_wbp'],
                    'nominal_lwbp' => $nominalLwbp,
                    'nominal_wbp' => $nominalWbp,
                    'total_biaya' => $nominalLwbp + $nominalWbp,
                    'keterangan' => $validated['keterangan'] ?? null,
                    'pencatat_id' => $user->getKey(),
                ],
            );
        }, attempts: 3);
    }
}
