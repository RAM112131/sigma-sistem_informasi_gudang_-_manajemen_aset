<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Audit trail of every moving-average recalculation (PRD §8.3).
 */
class HppHistory extends Model
{
    protected $table = 'hpp_histories';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'unit_bisnis_id',
        'barang_id',
        'mutasi_stok_id',
        'tanggal_efektif',
        'qty_sebelum',
        'nilai_sebelum',
        'qty_masuk',
        'nilai_masuk',
        'hpp_sebelum',
        'hpp_sesudah',
        'qty_sesudah',
        'nilai_sesudah',
        'recalculation_version',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'tanggal_efektif' => 'datetime',
            'qty_sebelum' => 'decimal:4',
            'nilai_sebelum' => 'decimal:4',
            'qty_masuk' => 'decimal:4',
            'nilai_masuk' => 'decimal:4',
            'hpp_sebelum' => 'decimal:6',
            'hpp_sesudah' => 'decimal:6',
            'qty_sesudah' => 'decimal:4',
            'nilai_sesudah' => 'decimal:4',
            'recalculation_version' => 'integer',
        ];
    }

    public function unitBisnis(): BelongsTo
    {
        return $this->belongsTo(UnitBisnis::class, 'unit_bisnis_id');
    }

    public function barang(): BelongsTo
    {
        return $this->belongsTo(Barang::class, 'barang_id');
    }

    public function mutasiStok(): BelongsTo
    {
        return $this->belongsTo(MutasiStok::class, 'mutasi_stok_id');
    }
}
