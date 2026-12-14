<?php

declare(strict_types=1);

namespace App\Models;

use App\Traits\Loggable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class DivisiPeminta extends Model
{
    use HasFactory, Loggable;

    protected $table = 'divisi_pemintas';

    protected $fillable = [
        'unit_bisnis_id',
        'kode',
        'nama',
        'jenis_entitas',
        'dapat_mengajukan',
        'dapat_menerima',
        'nama_penanggung_jawab',
        'keterangan',
        'is_aktif',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'dapat_mengajukan' => 'boolean',
            'dapat_menerima' => 'boolean',
            'is_aktif' => 'boolean',
        ];
    }

    public function unitBisnis(): BelongsTo
    {
        return $this->belongsTo(UnitBisnis::class, 'unit_bisnis_id');
    }

    public function permintaanBarangs(): HasMany
    {
        return $this->hasMany(PermintaanBarang::class, 'divisi_peminta_id');
    }

    public function detailPengeluarans(): HasMany
    {
        return $this->hasMany(DetailPengeluaran::class, 'divisi_peminta_id');
    }
}
