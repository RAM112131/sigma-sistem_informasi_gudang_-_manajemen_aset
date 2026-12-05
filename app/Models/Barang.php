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
        'master_barang_id',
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

    public function masterBarang(): BelongsTo
    {
        return $this->belongsTo(MasterBarang::class, 'master_barang_id');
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
