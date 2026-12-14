<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class DetailTransferStok extends Model
{
    use HasFactory;

    protected $table = 'detail_transfer_stoks';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'transfer_stok_id',
        'barang_id',
        'satuan_id',
        'qty_dikirim',
        'qty_diterima',
        'hpp_asal_snapshot',
        'catatan',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'qty_dikirim' => 'decimal:4',
            'qty_diterima' => 'decimal:4',
            'hpp_asal_snapshot' => 'decimal:6',
        ];
    }

    public function transferStok(): BelongsTo
    {
        return $this->belongsTo(TransferStok::class, 'transfer_stok_id');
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
