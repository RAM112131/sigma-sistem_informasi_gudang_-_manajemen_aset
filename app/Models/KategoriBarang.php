<?php

declare(strict_types=1);

namespace App\Models;

use App\Traits\Loggable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class KategoriBarang extends Model
{
    use HasFactory, Loggable, SoftDeletes;

    public const string PLACEHOLDER_NAME = 'Belum Dikategorikan';

    protected $table = 'kategori_barangs';

    protected $primaryKey = 'id_kategori';

    protected $fillable = [
        'nama',
        'deskripsi',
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
        return mb_strtolower(trim((string) $this->nama)) === mb_strtolower(self::PLACEHOLDER_NAME);
    }

    public function barangs(): HasMany
    {
        return $this->hasMany(Barang::class, 'kategori_id');
    }
}
