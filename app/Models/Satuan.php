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

    public const string PLACEHOLDER_NAME = 'Belum Ditentukan';

    protected $table = 'satuans';

    protected $primaryKey = 'id_satuan';

    protected $fillable = [
        'nama',
        'nama_panjang',
        'is_aktif',
    ];

    protected function casts(): array
    {
        return [
            'is_aktif' => 'boolean',
        ];
    }

    public function isPlaceholder(): bool
    {
        $placeholder = mb_strtolower(self::PLACEHOLDER_NAME);

        return mb_strtolower(trim((string) $this->nama)) === $placeholder
            || mb_strtolower(trim((string) $this->nama_panjang)) === $placeholder;
    }

    public function barangs(): HasMany
    {
        return $this->hasMany(Barang::class, 'satuan_id');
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
