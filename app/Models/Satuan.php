<?php

declare(strict_types=1);

namespace App\Models;

use App\Traits\Loggable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Satuan extends Model
{
    use HasFactory, Loggable, SoftDeletes;

    protected $table = 'satuans';

    protected $fillable = [
        'kode',
        'nama',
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

    public function barangs(): HasMany
    {
        return $this->hasMany(Barang::class, 'satuan_id');
    }

    public function detailPembelians(): HasMany
    {
        return $this->hasMany(DetailPembelian::class, 'satuan_id');
    }

    public function detailTransferStoks(): HasMany
    {
        return $this->hasMany(DetailTransferStok::class, 'satuan_id');
    }

    public function detailPenerimaans(): HasMany
    {
        return $this->hasMany(DetailPenerimaan::class, 'satuan_id');
    }

    public function detailPengeluarans(): HasMany
    {
        return $this->hasMany(DetailPengeluaran::class, 'satuan_id');
    }
}
