<?php

declare(strict_types=1);

namespace App\Models;

use App\Traits\HasSemanticSearch;
use App\Traits\Loggable;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Gudang extends Model
{
    use HasFactory, HasSemanticSearch, Loggable;

    protected $fillable = [
        'kode',
        'nama',
        'jenis',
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
        return $this->belongsToMany(User::class, 'user_gudang');
    }

    public function getSemanticText(): string
    {
        return implode(' ', array_filter([
            'Gudang',
            $this->nama,
            $this->kode,
            $this->jenis_label,
            $this->is_aktif ? 'aktif' : 'nonaktif',
        ]));
    }

    public function barangs(): HasMany
    {
        return $this->hasMany(Barang::class, 'gudang_id');
    }

    public function kategoriBarangs(): HasMany
    {
        return $this->hasMany(KategoriBarang::class, 'gudang_id');
    }

    public function satuans(): HasMany
    {
        return $this->hasMany(Satuan::class, 'gudang_id');
    }

    protected function jenisLabel(): Attribute
    {
        return Attribute::get(fn (): string => match ($this->jenis) {
            'holding', 'global_master', 'gudang_store' => 'Gudang Holding (Master Global)',
            'unit_bisnis', 'gudang_sukahati', 'gudang_umum' => 'Gudang Unit Bisnis',
            default => 'Unit Bisnis ('.title_case($this->jenis).')',
        });
    }
}
