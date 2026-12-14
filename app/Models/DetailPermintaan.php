<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class DetailPermintaan extends Model
{
    use HasFactory;

    protected $table = 'detail_permintaans';

    protected $fillable = [
        'permintaan_id',
        'barang_id',
        'qty_diminta',
        'qty_disetujui',
        'catatan',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'qty_diminta' => 'decimal:4',
            'qty_disetujui' => 'decimal:4',
        ];
    }

    public function permintaan(): BelongsTo
    {
        return $this->belongsTo(PermintaanBarang::class, 'permintaan_id');
    }

    public function barang(): BelongsTo
    {
        return $this->belongsTo(Barang::class, 'barang_id');
    }
}
