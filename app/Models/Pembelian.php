<?php

declare(strict_types=1);

namespace App\Models;

use App\Traits\Loggable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

final class Pembelian extends Model
{
    use HasFactory, Loggable;

    protected $table = 'pembelians';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'nomor_po',
        'unit_bisnis_id',
        'tujuan_type',
        'tujuan_unit_bisnis_id',
        'supplier_id',
        'tanggal',
        'sumber_permintaan_id',
        'alasan',
        'catatan',
        'status',
        'revisi_dari_id',
        'dibuat_oleh',
        'submitted_at',
        'approved_by',
        'approved_at',
        'decision_note',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'tanggal' => 'date',
            'submitted_at' => 'datetime',
            'approved_at' => 'datetime',
        ];
    }

    public function unitBisnis(): BelongsTo
    {
        return $this->belongsTo(UnitBisnis::class, 'unit_bisnis_id');
    }

    public function tujuanUnitBisnis(): BelongsTo
    {
        return $this->belongsTo(UnitBisnis::class, 'tujuan_unit_bisnis_id');
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class, 'supplier_id');
    }

    public function sumberPermintaan(): BelongsTo
    {
        return $this->belongsTo(PermintaanBarang::class, 'sumber_permintaan_id');
    }

    public function revisiDari(): BelongsTo
    {
        return $this->belongsTo(self::class, 'revisi_dari_id');
    }

    public function revisiLanjutan(): HasMany
    {
        return $this->hasMany(self::class, 'revisi_dari_id');
    }

    public function pembuat(): BelongsTo
    {
        return $this->belongsTo(User::class, 'dibuat_oleh');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function details(): HasMany
    {
        return $this->hasMany(DetailPembelian::class, 'pembelian_id');
    }

    public function transfers(): HasMany
    {
        return $this->hasMany(TransferStok::class, 'pembelian_id');
    }

    public function transferStok(): HasOne
    {
        return $this->hasOne(TransferStok::class, 'pembelian_id');
    }

    public function penerimaans(): HasMany
    {
        return $this->hasMany(Penerimaan::class, 'pembelian_id');
    }

    public function scopeForUnitBisnis(Builder $query, int $unitBisnisId): Builder
    {
        return $query->where('unit_bisnis_id', $unitBisnisId);
    }
}
