<?php

declare(strict_types=1);

namespace App\Models;

use App\Traits\Loggable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

final class Pengeluaran extends Model
{
    use HasFactory, Loggable;

    protected $table = 'pengeluarans';

    protected $fillable = [
        'nomor_pengeluaran',
        'unit_bisnis_id',
        'tanggal_pengeluaran',
        'sumber_pencatatan',
        'nomor_bukti_asal',
        'tanggal_bukti_asal',
        'pelaksana_fisik_id',
        'file_bukti_path',
        'catatan',
        'status',
        'dicatat_oleh',
        'posted_by',
        'posted_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'tanggal_pengeluaran' => 'date',
            'tanggal_bukti_asal' => 'date',
            'posted_at' => 'datetime',
        ];
    }

    public function unitBisnis(): BelongsTo
    {
        return $this->belongsTo(UnitBisnis::class, 'unit_bisnis_id');
    }

    public function pelaksanaFisik(): BelongsTo
    {
        return $this->belongsTo(User::class, 'pelaksana_fisik_id');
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
        return $this->hasMany(DetailPengeluaran::class, 'pengeluaran_id');
    }

    public function pengembalians(): HasMany
    {
        return $this->hasMany(Pengembalian::class, 'pengeluaran_asal_id');
    }

    public function scopeForUnitBisnis(Builder $query, int $unitBisnisId): Builder
    {
        return $query->where('unit_bisnis_id', $unitBisnisId);
    }
}
