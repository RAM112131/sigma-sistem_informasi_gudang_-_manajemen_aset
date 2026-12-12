<?php

declare(strict_types=1);

namespace App\Models;

use App\Services\Inventory\StockLedgerService;
use App\Traits\Loggable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Current balance per unit + barang + lokasi (PRD §8.3).
 *
 * This table is a cache of the movement ledger. It must only be written by
 * {@see StockLedgerService}, never from a form.
 */
class Stok extends Model
{
    use HasFactory, Loggable;

    protected $table = 'stoks';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'unit_bisnis_id',
        'barang_id',
        'lokasi_id',
        'qty',
        'nilai_persediaan',
        'hpp_berjalan',
        'hpp_terakhir',
        'minimum_stok',
        'maksimum_stok',
        'is_aktif',
        'status',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'qty' => 'decimal:4',
            'nilai_persediaan' => 'decimal:4',
            'hpp_berjalan' => 'decimal:6',
            'hpp_terakhir' => 'decimal:2',
            'minimum_stok' => 'decimal:4',
            'maksimum_stok' => 'decimal:4',
            'is_aktif' => 'boolean',
        ];
    }

    public function unitBisnis(): BelongsTo
    {
        return $this->belongsTo(UnitBisnis::class, 'unit_bisnis_id');
    }

    public function barang(): BelongsTo
    {
        return $this->belongsTo(Barang::class, 'barang_id');
    }

    public function lokasi(): BelongsTo
    {
        return $this->belongsTo(LokasiPenyimpanan::class, 'lokasi_id');
    }

    public function scopeAktif(Builder $query): Builder
    {
        return $query->where('is_aktif', true);
    }

    public function scopeForUnitBisnis(Builder $query, int $unitBisnisId): Builder
    {
        return $query->where('unit_bisnis_id', $unitBisnisId);
    }

    public function isLowStock(): bool
    {
        return (float) $this->qty > 0
            && (float) $this->qty <= (float) ($this->minimum_stok ?? 0);
    }
}
