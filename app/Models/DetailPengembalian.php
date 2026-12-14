<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class DetailPengembalian extends Model
{
    use HasFactory;

    protected $table = 'detail_pengembalians';

    protected $fillable = [
        'pengembalian_id',
        'barang_id',
        'qty_dikembalikan',
        'qty_layak_pakai',
        'qty_rusak',
        'kondisi',
        'nilai_unit_referensi',
        'catatan',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'qty_dikembalikan' => 'decimal:4',
            'qty_layak_pakai' => 'decimal:4',
            'qty_rusak' => 'decimal:4',
            'nilai_unit_referensi' => 'decimal:6',
        ];
    }

    public function pengembalian(): BelongsTo
    {
        return $this->belongsTo(Pengembalian::class, 'pengembalian_id');
    }

    public function barang(): BelongsTo
    {
        return $this->belongsTo(Barang::class, 'barang_id');
    }
}
