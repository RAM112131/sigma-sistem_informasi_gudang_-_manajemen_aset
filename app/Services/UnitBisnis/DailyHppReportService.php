<?php

declare(strict_types=1);

namespace App\Services\UnitBisnis;

use App\Models\HppHistory;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

final class DailyHppReportService
{
    private const int PAGE_SIZE = 50;

    public function forDate(int $unitBisnisId, string $tanggal): LengthAwarePaginator
    {
        return HppHistory::query()
            ->with([
                'barang:id,kode,nama,kategori_id,satuan_id',
                'barang.kategori:id_kategori,nama',
                'barang.satuan:id_satuan,nama',
            ])
            ->where('unit_bisnis_id', $unitBisnisId)
            ->whereDate('tanggal_efektif', $tanggal)
            ->orderBy('barang_id')
            ->paginate(self::PAGE_SIZE)
            ->withQueryString();
    }
}
