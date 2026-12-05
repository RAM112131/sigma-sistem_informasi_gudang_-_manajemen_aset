<?php

declare(strict_types=1);

namespace App\Models;

use App\Traits\Loggable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class MutasiStok extends Model
{
    use HasFactory, Loggable;

    protected $table = 'mutasi_stoks';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'unit_bisnis_id',
        'barang_id',
        'lokasi_id',
        'tanggal',
        'jenis_mutasi',
        'referensi_type',
        'referensi_id',
        'qty_perubahan',
        'saldo_sebelum',
        'saldo_sesudah',
        'harga_satuan',
        'keterangan',
        'created_by',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'tanggal' => 'date',
            'qty_perubahan' => 'decimal:3',
            'saldo_sebelum' => 'decimal:3',
            'saldo_sesudah' => 'decimal:3',
            'harga_satuan' => 'decimal:2',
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

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function referensi(): MorphTo
    {
        return $this->morphTo();
    }

    public function scopeForUnitBisnis(Builder $query, int $unitBisnisId): Builder
    {
        return $query->where('unit_bisnis_id', $unitBisnisId);
    }
}
