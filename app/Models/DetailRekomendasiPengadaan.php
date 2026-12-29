<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class DetailRekomendasiPengadaan extends Model
{
    use HasFactory;

    protected $table = 'detail_rekomendasi_pengadaans';

    protected $fillable = [
        'rekomendasi_id',
        'barang_id',
        'qty_stok_saat_laporan',
        'minimum_stok',
        'qty_pemakaian_periode',
        'qty_rekomendasi',
        'estimasi_hpp',
        'alasan',
        'catatan',
    ];

    protected function casts(): array
    {
        return [
            'qty_stok_saat_laporan' => 'decimal:4',
            'minimum_stok' => 'decimal:4',
            'qty_pemakaian_periode' => 'decimal:4',
            'qty_rekomendasi' => 'decimal:4',
            'estimasi_hpp' => 'decimal:6',
        ];
    }

    public function rekomendasi(): BelongsTo
    {
        return $this->belongsTo(RekomendasiPengadaan::class, 'rekomendasi_id');
    }

    public function barang(): BelongsTo
    {
        return $this->belongsTo(Barang::class, 'barang_id');
    }
}
