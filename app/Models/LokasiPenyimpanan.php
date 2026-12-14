<?php

declare(strict_types=1);

namespace App\Models;

use App\Traits\Loggable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class LokasiPenyimpanan extends Model
{
    use HasFactory, Loggable, SoftDeletes;

    protected $table = 'lokasi_penyimpanan';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'unit_bisnis_id',
        'kode',
        'nama',
        'keterangan',
        'is_aktif',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_aktif' => 'boolean',
        ];
    }

    public function unitBisnis(): BelongsTo
    {
        return $this->belongsTo(UnitBisnis::class, 'unit_bisnis_id');
    }

    public function stoks(): HasMany
    {
        return $this->hasMany(Stok::class, 'lokasi_id');
    }

    public function mutasiStoks(): HasMany
    {
        return $this->hasMany(MutasiStok::class, 'lokasi_id');
    }

    public function saldoStokPeriodes(): HasMany
    {
        return $this->hasMany(SaldoStokPeriode::class, 'lokasi_id');
    }

    public function hppHistories(): HasMany
    {
        return $this->hasMany(HppHistory::class, 'lokasi_id');
    }

    public function stokOpnames(): HasMany
    {
        return $this->hasMany(StokOpname::class, 'lokasi_penyimpanan_id');
    }

    public function scopeAktif(Builder $query): Builder
    {
        return $query->where('is_aktif', true);
    }
}
