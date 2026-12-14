<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class DetailStokOpname extends Model
{
    use HasFactory;

    protected $table = 'detail_stok_opname';

    protected $fillable = [
        'stok_opname_id',
        'barang_id',
        'qty_sistem',
        'qty_fisik',
        'selisih_qty',
        'hpp_referensi',
        'nilai_selisih',
        'alasan_selisih',
        'status_tindak_lanjut',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'qty_sistem' => 'decimal:4',
            'qty_fisik' => 'decimal:4',
            'selisih_qty' => 'decimal:4',
            'hpp_referensi' => 'decimal:6',
            'nilai_selisih' => 'decimal:4',
        ];
    }

    public function stokOpname(): BelongsTo
    {
        return $this->belongsTo(StokOpname::class, 'stok_opname_id');
    }

    public function barang(): BelongsTo
    {
        return $this->belongsTo(Barang::class, 'barang_id');
    }
}
