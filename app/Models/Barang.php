<?php

declare(strict_types=1);

namespace App\Models;

use App\Traits\HasSemanticSearch;
use App\Traits\Loggable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Barang extends Model
{
    use HasFactory, HasSemanticSearch, Loggable, SoftDeletes;

    protected $fillable = [
        'scope',
        'kategori_id',
        'satuan_id',
        'kode',
        'nama',
        'minimum_stok',
        'harga_satuan',
        'deskripsi',
        'foto_path',
        'is_aktif',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'minimum_stok' => 'integer',
            'harga_satuan' => 'decimal:2',
            'is_aktif' => 'boolean',
        ];
    }

    public function kategori(): BelongsTo
    {
        return $this->belongsTo(KategoriBarang::class, 'kategori_id');
    }

    public function satuan(): BelongsTo
    {
        return $this->belongsTo(Satuan::class, 'satuan_id');
    }

    public function stoks(): HasMany
    {
        return $this->hasMany(Stok::class, 'barang_id');
    }

    public function mutasiStoks(): HasMany
    {
        return $this->hasMany(MutasiStok::class, 'barang_id');
    }

    public function detailPermintaans(): HasMany
    {
        return $this->hasMany(DetailPermintaan::class, 'barang_id');
    }

    public function detailPembelians(): HasMany
    {
        return $this->hasMany(DetailPembelian::class, 'barang_id');
    }

    public function detailTransferStoks(): HasMany
    {
        return $this->hasMany(DetailTransferStok::class, 'barang_id');
    }

    public function detailPenerimaans(): HasMany
    {
        return $this->hasMany(DetailPenerimaan::class, 'barang_id');
    }

    public function detailPengeluarans(): HasMany
    {
        return $this->hasMany(DetailPengeluaran::class, 'barang_id');
    }

    public function detailPengembalians(): HasMany
    {
        return $this->hasMany(DetailPengembalian::class, 'barang_id');
    }

    public function detailStokOpnames(): HasMany
    {
        return $this->hasMany(DetailStokOpname::class, 'barang_id');
    }

    public function saldoStokPeriodes(): HasMany
    {
        return $this->hasMany(SaldoStokPeriode::class, 'barang_id');
    }

    public function hppHistories(): HasMany
    {
        return $this->hasMany(HppHistory::class, 'barang_id');
    }

    public function getSemanticText(): string
    {
        $this->loadMissing(['kategori', 'satuan']);

        return implode(' ', array_filter([
            $this->kode,
            $this->nama,
            $this->kategori?->nama,
            $this->satuan?->nama,
            $this->deskripsi,
        ]));
    }

    /**
     * Scope to filter barang by operational module ('store' or 'unit_bisnis').
     */
    public function scopeForScope(Builder $query, string $scope): Builder
    {
        return $query->where('scope', $scope);
    }
}
