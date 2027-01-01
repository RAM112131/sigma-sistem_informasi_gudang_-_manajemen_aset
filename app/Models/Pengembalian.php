<?php

declare(strict_types=1);

namespace App\Models;

use App\Traits\Loggable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

final class Pengembalian extends Model
{
    use HasFactory, Loggable;

    protected $table = 'pengembalians';

    protected $fillable = [
        'nomor_pengembalian',
        'unit_bisnis_id',
        'divisi_peminta_id',
        'pengeluaran_asal_id',
        'tanggal_pengembalian',
        'dikembalikan_oleh_nama',
        'diperiksa_oleh',
        'dicatat_oleh',
        'posted_by',
        'posted_at',
        'status',
        'catatan',
    ];

    protected function casts(): array
    {
        return [
            'tanggal_pengembalian' => 'datetime',
            'posted_at' => 'datetime',
        ];
    }

    public function unitBisnis(): BelongsTo
    {
        return $this->belongsTo(UnitBisnis::class, 'unit_bisnis_id');
    }

    public function divisiPeminta(): BelongsTo
    {
        return $this->belongsTo(DivisiPeminta::class, 'divisi_peminta_id', 'id_divisi_peminta');
    }

    public function pengeluaranAsal(): BelongsTo
    {
        return $this->belongsTo(Pengeluaran::class, 'pengeluaran_asal_id');
    }

    public function pemeriksa(): BelongsTo
    {
        return $this->belongsTo(User::class, 'diperiksa_oleh');
    }

    public function pencatat(): BelongsTo
    {
        return $this->belongsTo(User::class, 'dicatat_oleh');
    }

    public function postedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'posted_by');
    }

    public function details(): HasMany
    {
        return $this->hasMany(DetailPengembalian::class, 'pengembalian_id');
    }

    public function scopeForUnitBisnis(Builder $query, int $unitBisnisId): Builder
    {
        return $query->where('unit_bisnis_id', $unitBisnisId);
    }
}
