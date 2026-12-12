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

    public function scopeAktif(Builder $query): Builder
    {
        return $query->where('is_aktif', true);
    }

    /**
     * Resolve (and create when missing) the fallback bin of a business unit.
     * Every stock row must reference a bin so the unique balance key is sound.
     */
    public static function defaultForUnit(int $unitBisnisId): self
    {
        return self::query()->firstOrCreate(
            ['unit_bisnis_id' => $unitBisnisId, 'kode' => 'UNASSIGNED'],
            [
                'nama' => 'Belum Ditentukan',
                'keterangan' => 'Lokasi default untuk saldo yang belum dipetakan ke rak.',
                'is_aktif' => true,
            ],
        );
    }
}
