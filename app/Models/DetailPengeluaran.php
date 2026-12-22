<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class DetailPengeluaran extends Model
{
    use HasFactory;

    protected $table = 'detail_pengeluarans';

    protected $fillable = [
        'pengeluaran_id',
        'barang_id',
        'qty',
        'satuan_id',
        'divisi_peminta_id',
        'keterangan_detail',
        'kategori_penggunaan',
        'hpp_unit_snapshot',
        'hpp_unit_saat_transaksi',
        'nilai_pengeluaran',
    ];

    
    protected function casts(): array
    {
        return [
            'qty' => 'decimal:4',
            'hpp_unit_snapshot' => 'decimal:6',
            'hpp_unit_saat_transaksi' => 'decimal:6',
            'nilai_pengeluaran' => 'decimal:4',
        ];
    }

    public function pengeluaran(): BelongsTo
    {
        return $this->belongsTo(Pengeluaran::class, 'pengeluaran_id');
    }

    public function barang(): BelongsTo
    {
        return $this->belongsTo(Barang::class, 'barang_id');
    }

    public function satuan(): BelongsTo
    {
        return $this->belongsTo(Satuan::class, 'satuan_id');
    }

    public function divisiPeminta(): BelongsTo
    {
        return $this->belongsTo(DivisiPeminta::class, 'divisi_peminta_id');
    }
}
