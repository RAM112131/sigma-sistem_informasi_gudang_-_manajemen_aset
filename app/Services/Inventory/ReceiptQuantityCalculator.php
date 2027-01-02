<?php

declare(strict_types=1);

namespace App\Services\Inventory;

use InvalidArgumentException;

final class ReceiptQuantityCalculator
{
    /**
     * Calculate standardized receipt quantities for Store, Admin GU, and other units.
     *
     * Rules:
     * - qty_sj: quantity stated on Surat Jalan / PO reference.
     * - qty_fisik: total physical quantity received (good + damaged).
     * - qty_rusak: damaged physical quantity (0 <= qty_rusak <= qty_fisik).
     * - qty_baik = qty_fisik - qty_rusak
     * - qty_kurang = max(0, qty_sj - qty_fisik)
     * - qty_lebih = max(0, qty_fisik - qty_sj)
     * - qty_masuk_stok = min(qty_sj, qty_baik) (saved to detail_penerimaans.qty_real)
     * - qty_ditahan = max(0, qty_baik - qty_sj) (pending/overage, not posted to stock)
     * - qty_kurang_po = max(0, qty_sj - qty_baik) (unfulfilled PO/SJ qty)
     *
     * When qty_sj is null or <= 0 (e.g. receipt without Surat Jalan),
     * all good quantity enters stock (qty_masuk_stok = qty_baik) with no variance.
     *
     * @return array{
     *     qty_sj: float,
     *     qty_fisik: float,
     *     qty_rusak: float,
     *     qty_baik: float,
     *     qty_kurang: float,
     *     qty_lebih: float,
     *     qty_masuk_stok: float,
     *     qty_ditahan: float,
     *     qty_kurang_po: float,
     *     kondisi: string
     * }
     */
    public function calculate(float|int|string|null $qtySj, float|int|string $qtyFisik, float|int|string|null $qtyRusak = 0): array
    {
        $fisik = round(max(0.0, (float) $qtyFisik), 4);
        $rusak = round(max(0.0, (float) ($qtyRusak ?? 0)), 4);

        if ($rusak > $fisik + 0.0001) {
            throw new InvalidArgumentException('Qty rusak tidak boleh melebihi qty fisik yang diterima.');
        }

        $rusak = min($rusak, $fisik);
        $baik = round(max(0.0, $fisik - $rusak), 4);
        $sj = ($qtySj !== null && (float) $qtySj > 0) ? round((float) $qtySj, 4) : 0.0;

        if ($sj <= 0.0) {
            $kurang = 0.0;
            $lebih = 0.0;
            $masukStok = $baik;
            $ditahan = 0.0;
            $kurangPo = 0.0;
        } else {
            $kurang = round(max(0.0, $sj - $fisik), 4);
            $lebih = round(max(0.0, $fisik - $sj), 4);
            $masukStok = round(min($sj, $baik), 4);
            $ditahan = round(max(0.0, $baik - $sj), 4);
            $kurangPo = round(max(0.0, $sj - $baik), 4);
        }

        $kondisi = match (true) {
            $rusak > 0 && $kurang > 0 => 'Rusak dan Kurang',
            $rusak > 0 && $lebih > 0 => 'Rusak dan Lebih',
            $rusak > 0 => 'Rusak',
            $kurang > 0 => 'Kurang',
            $lebih > 0 => 'Lebih',
            default => 'Baik',
        };

        return [
            'qty_sj' => $sj > 0.0 ? $sj : $fisik,
            'qty_fisik' => $fisik,
            'qty_rusak' => $rusak,
            'qty_baik' => $baik,
            'qty_kurang' => $kurang,
            'qty_lebih' => $lebih,
            'qty_masuk_stok' => $masukStok,
            'qty_ditahan' => $ditahan,
            'qty_kurang_po' => $kurangPo,
            'kondisi' => $kondisi,
        ];
    }
}
