<?php

declare(strict_types=1);

namespace App\Models;

use App\Traits\HasSemanticSearch;
use App\Traits\Loggable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class UnitBisnis extends Model
{
    use HasFactory, HasSemanticSearch, Loggable, SoftDeletes;

    protected $table = 'unit_bisnis';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'kode',
        'nama',
        'jenis',
        'alamat',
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

    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'user_unit_bisnis')
            ->withTimestamps();
    }

    public function divisiPemintas(): HasMany
    {
        return $this->hasMany(DivisiPeminta::class, 'unit_bisnis_id');
    }

    public function lokasiPenyimpanan(): HasMany
    {
        return $this->hasMany(LokasiPenyimpanan::class, 'unit_bisnis_id');
    }

    public function stoks(): HasMany
    {
        return $this->hasMany(Stok::class, 'unit_bisnis_id');
    }

    public function mutasiStoks(): HasMany
    {
        return $this->hasMany(MutasiStok::class, 'unit_bisnis_id');
    }

    public function hppHistories(): HasMany
    {
        return $this->hasMany(HppHistory::class, 'unit_bisnis_id');
    }

    public function periodeStok(): HasMany
    {
        return $this->hasMany(PeriodeStok::class, 'unit_bisnis_id');
    }

    public function scopeAktif(Builder $query): Builder
    {
        return $query->where('is_aktif', true);
    }

    public function getSemanticText(): string
    {
        return implode(' ', array_filter([
            $this->nama,
            $this->alamat,
            $this->keterangan,
        ]));
    }
}
