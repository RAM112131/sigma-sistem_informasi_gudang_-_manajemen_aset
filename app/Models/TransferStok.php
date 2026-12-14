<?php

declare(strict_types=1);

namespace App\Models;

use App\Traits\Loggable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

final class TransferStok extends Model
{
    use HasFactory, Loggable;

    protected $table = 'transfer_stoks';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'nomor_sj',
        'pembelian_id',
        'unit_asal_id',
        'unit_tujuan_id',
        'tanggal',
        'status',
        'supir_pengantar',
        'catatan',
        'dibuat_oleh',
        'dikirim_oleh',
        'diterima_oleh',
        'dikirim_at',
        'diterima_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'tanggal' => 'date',
            'dikirim_at' => 'datetime',
            'diterima_at' => 'datetime',
        ];
    }

    public function pembelian(): BelongsTo
    {
        return $this->belongsTo(Pembelian::class, 'pembelian_id');
    }

    public function unitAsal(): BelongsTo
    {
        return $this->belongsTo(UnitBisnis::class, 'unit_asal_id');
    }

    public function unitTujuan(): BelongsTo
    {
        return $this->belongsTo(UnitBisnis::class, 'unit_tujuan_id');
    }

    public function pembuat(): BelongsTo
    {
        return $this->belongsTo(User::class, 'dibuat_oleh');
    }

    public function pengirim(): BelongsTo
    {
        return $this->belongsTo(User::class, 'dikirim_oleh');
    }

    public function penerima(): BelongsTo
    {
        return $this->belongsTo(User::class, 'diterima_oleh');
    }

    public function details(): HasMany
    {
        return $this->hasMany(DetailTransferStok::class, 'transfer_stok_id');
    }

    public function penerimaans(): HasMany
    {
        return $this->hasMany(Penerimaan::class, 'transfer_id');
    }

    public function scopeForUnitBisnis(Builder $query, int $unitBisnisId): Builder
    {
        return $query->where(static function (Builder $q) use ($unitBisnisId): void {
            $q->where('unit_asal_id', $unitBisnisId)
                ->orWhere('unit_tujuan_id', $unitBisnisId);
        });
    }
}
