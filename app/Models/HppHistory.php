<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class HppHistory extends Model
{
    use HasFactory;

    protected $table = 'hpp_histories';

    
    protected $fillable = [
        'unit_bisnis_id',
        'barang_id',
        'lokasi_id',
        'tanggal_efektif',
        'qty_awal',
        'hpp_awal',
        'nilai_awal',
        'qty_beli',
        'cost_vlookup',
        'cost_source_detail_id',
        'nilai_beli',
        'qty_koreksi',
        'nilai_koreksi',
        'qty_tersedia',
        'nilai_tersedia',
        'hpp_harian',
        'qty_keluar',
        'nilai_keluar',
        'qty_akhir',
        'nilai_akhir',
        'has_multi_cost_warning',
        'versi_kalkulasi',
        'calculated_by',
        'calculated_at',
    ];

    
    protected function casts(): array
    {
        return [
            'tanggal_efektif' => 'date',
            'qty_awal' => 'decimal:4',
            'hpp_awal' => 'decimal:6',
            'nilai_awal' => 'decimal:4',
            'qty_beli' => 'decimal:4',
            'cost_vlookup' => 'decimal:6',
            'nilai_beli' => 'decimal:4',
            'qty_koreksi' => 'decimal:4',
            'nilai_koreksi' => 'decimal:4',
            'qty_tersedia' => 'decimal:4',
            'nilai_tersedia' => 'decimal:4',
            'hpp_harian' => 'decimal:6',
            'qty_keluar' => 'decimal:4',
            'nilai_keluar' => 'decimal:4',
            'qty_akhir' => 'decimal:4',
            'nilai_akhir' => 'decimal:4',
            'has_multi_cost_warning' => 'boolean',
            'versi_kalkulasi' => 'integer',
            'calculated_at' => 'datetime',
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

    public function lokasi(): BelongsTo
    {
        return $this->belongsTo(LokasiPenyimpanan::class, 'lokasi_id');
    }

    public function costSourceDetail(): BelongsTo
    {
        return $this->belongsTo(DetailPenerimaan::class, 'cost_source_detail_id');
    }

    public function calculatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'calculated_by');
    }

    public function scopeForUnitBisnis(Builder $query, int $unitBisnisId): Builder
    {
        return $query->where('unit_bisnis_id', $unitBisnisId);
    }
}
