<?php

declare(strict_types=1);

namespace App\Models;

use App\Traits\Loggable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

final class PeriodeStok extends Model
{
    use HasFactory, Loggable;

    protected $table = 'periode_stoks';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'unit_bisnis_id',
        'kode_periode',
        'tanggal_mulai',
        'tanggal_selesai',
        'status',
        'dibuka_oleh',
        'ditutup_oleh',
        'ditutup_at',
        'alasan_buka_kembali',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'tanggal_mulai' => 'date',
            'tanggal_selesai' => 'date',
            'ditutup_at' => 'datetime',
        ];
    }

    public function unitBisnis(): BelongsTo
    {
        return $this->belongsTo(UnitBisnis::class, 'unit_bisnis_id');
    }

    public function pembuka(): BelongsTo
    {
        return $this->belongsTo(User::class, 'dibuka_oleh');
    }

    public function penutup(): BelongsTo
    {
        return $this->belongsTo(User::class, 'ditutup_oleh');
    }

    public function saldoPeriodes(): HasMany
    {
        return $this->hasMany(SaldoStokPeriode::class, 'periode_stok_id');
    }

    public function scopeForUnitBisnis(Builder $query, int $unitBisnisId): Builder
    {
        return $query->where('unit_bisnis_id', $unitBisnisId);
    }
}
