<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class DetailPembelian extends Model
{
    use HasFactory;

    protected $table = 'detail_pembelians';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'pembelian_id',
        'barang_id',
        'satuan_id',
        'qty_diminta',
        'qty_diterima',
        'estimasi_harga',
        'estimasi_total',
        'catatan',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'qty_diminta' => 'decimal:4',
            'qty_diterima' => 'decimal:4',
            'estimasi_harga' => 'decimal:6',
            'estimasi_total' => 'decimal:4',
        ];
    }

    public function pembelian(): BelongsTo
    {
        return $this->belongsTo(Pembelian::class, 'pembelian_id');
    }

    public function barang(): BelongsTo
    {
        return $this->belongsTo(Barang::class, 'barang_id');
    }

    public function satuan(): BelongsTo
    {
        return $this->belongsTo(Satuan::class, 'satuan_id');
    }
}
