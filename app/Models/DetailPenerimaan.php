<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

final class DetailPenerimaan extends Model
{
    use HasFactory;

    protected $table = 'detail_penerimaans';

    protected $fillable = [
        'penerimaan_id',
        'detail_pengeluaran_id',
        'barang_id',
        'deskripsi_barang',
        'qty_receipt',
        'qty_fisik',
        'qty_baik',
        'qty_real',
        'qty_return',
        'tindak_lanjut_return',
        'alasan_return',
        'kondisi',
        'qty_rusak',
        'qty_kurang',
        'qty_lebih',
        'qty_ditahan',
        'qty_kurang_po',
        'pemakai',
        'satuan_id',
        'cost',
        'total_netto',
        'user_create_text',
        'date_create_source',
        'catatan',
        'urutan_sumber',
        'source_sheet',
        'source_row_number',
    ];

    protected function casts(): array
    {
        return [
            'qty_receipt' => 'decimal:4',
            'qty_fisik' => 'decimal:4',
            'qty_baik' => 'decimal:4',
            'qty_real' => 'decimal:4',
            'qty_return' => 'decimal:4',
            'qty_rusak' => 'decimal:4',
            'qty_kurang' => 'decimal:4',
            'qty_lebih' => 'decimal:4',
            'qty_ditahan' => 'decimal:4',
            'qty_kurang_po' => 'decimal:4',
            'cost' => 'decimal:6',
            'total_netto' => 'decimal:4',
            'date_create_source' => 'datetime',
        ];
    }

    public function penerimaan(): BelongsTo
    {
        return $this->belongsTo(Penerimaan::class, 'penerimaan_id');
    }

    public function detailPengeluaran(): BelongsTo
    {
        return $this->belongsTo(DetailPengeluaran::class, 'detail_pengeluaran_id');
    }

    public function barang(): BelongsTo
    {
        return $this->belongsTo(Barang::class, 'barang_id');
    }

    public function satuan(): BelongsTo
    {
        return $this->belongsTo(Satuan::class, 'satuan_id');
    }

    public function hppHistories(): HasMany
    {
        return $this->hasMany(HppHistory::class, 'cost_source_detail_id');
    }
}
