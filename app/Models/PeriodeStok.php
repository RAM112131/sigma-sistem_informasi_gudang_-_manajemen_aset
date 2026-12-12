<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Stock period (monthly by default) per business unit (PRD §8.10).
 */
class PeriodeStok extends Model
{
    protected $table = 'periode_stok';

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

    public function saldo(): HasMany
    {
        return $this->hasMany(SaldoStokPeriode::class, 'periode_stok_id');
    }

    public function dibukaOleh(): BelongsTo
    {
        return $this->belongsTo(User::class, 'dibuka_oleh');
    }

    public function ditutupOleh(): BelongsTo
    {
        return $this->belongsTo(User::class, 'ditutup_oleh');
    }
}
