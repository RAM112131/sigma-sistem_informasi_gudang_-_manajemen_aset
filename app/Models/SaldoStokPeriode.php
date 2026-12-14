<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class SaldoStokPeriode extends Model
{
    use HasFactory;

    protected $table = 'saldo_stok_periode';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'periode_stok_id',
        'unit_bisnis_id',
        'barang_id',
        'lokasi_id',
        'qty_awal',
        'hpp_awal',
        'nilai_awal',
        'qty_masuk',
        'nilai_masuk',
        'qty_keluar',
        'nilai_keluar',
        'qty_akhir',
        'hpp_akhir',
        'nilai_akhir',
        'status',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'qty_awal' => 'decimal:4',
            'hpp_awal' => 'decimal:6',
            'nilai_awal' => 'decimal:4',
            'qty_masuk' => 'decimal:4',
            'nilai_masuk' => 'decimal:4',
            'qty_keluar' => 'decimal:4',
            'nilai_keluar' => 'decimal:4',
            'qty_akhir' => 'decimal:4',
            'hpp_akhir' => 'decimal:6',
            'nilai_akhir' => 'decimal:4',
        ];
    }

    public function periodeStok(): BelongsTo
    {
        return $this->belongsTo(PeriodeStok::class, 'periode_stok_id');
    }

    public function unitBisnis(): BelongsTo
    {
        return $this->belongsTo(UnitBisnis::class, 'unit_bisnis_id');
    }

    public function barang(): BelongsTo
    {
        return $this->belongsTo(Barang::class, 'barang_id');
    }

    public function lokasi(): BelongsTo
    {
        return $this->belongsTo(LokasiPenyimpanan::class, 'lokasi_id');
    }

    public function scopeForUnitBisnis(Builder $query, int $unitBisnisId): Builder
    {
        return $query->where('unit_bisnis_id', $unitBisnisId);
    }
}
