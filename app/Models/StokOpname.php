<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

final class StokOpname extends Model
{
    use HasFactory;

    protected $fillable = [
        'nomor_opname',
        'unit_bisnis_id',
        'lokasi_penyimpanan_id',
        'tanggal_opname',
        'periode',
        'jenis_opname',
        'status',
        'snapshot_at',
        'dihitung_oleh',
        'dicatat_oleh',
        'diperiksa_oleh',
        'diajukan_at',
        'keputusan_oleh',
        'keputusan_at',
        'catatan_keputusan',
        'approved_by',
        'approved_at',
        'posted_by',
        'posted_at',
    ];

    protected function casts(): array
    {
        return [
            'tanggal_opname' => 'datetime',
            'periode' => 'date',
            'snapshot_at' => 'datetime',
            'diajukan_at' => 'datetime',
            'keputusan_at' => 'datetime',
            'approved_at' => 'datetime',
            'posted_at' => 'datetime',
        ];
    }

    public function details(): HasMany
    {
        return $this->hasMany(DetailStokOpname::class, 'stok_opname_id');
    }

    public function dibuatOleh(): BelongsTo
    {
        return $this->belongsTo(User::class, 'dicatat_oleh');
    }

    public function dihitungOleh(): BelongsTo
    {
        return $this->belongsTo(User::class, 'dihitung_oleh');
    }

    public function diperiksaOleh(): BelongsTo
    {
        return $this->belongsTo(User::class, 'diperiksa_oleh');
    }

    public function keputusanOleh(): BelongsTo
    {
        return $this->belongsTo(User::class, 'keputusan_oleh');
    }

    public function approvedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function unitBisnis(): BelongsTo
    {
        return $this->belongsTo(UnitBisnis::class, 'unit_bisnis_id');
    }

    public function lokasiPenyimpanan(): BelongsTo
    {
        return $this->belongsTo(LokasiPenyimpanan::class, 'lokasi_penyimpanan_id');
    }

    public function postedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'posted_by');
    }

    public function scopeForUnitBisnis(Builder $query, int $unitBisnisId): Builder
    {
        return $query->where('unit_bisnis_id', $unitBisnisId);
    }
}
