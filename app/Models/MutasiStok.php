<?php

declare(strict_types=1);

namespace App\Models;

use App\Traits\Loggable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * Immutable stock movement ledger (PRD §8.3).
 *
 * Posted rows are never deleted; cancellation is recorded as a reversal row.
 */
class MutasiStok extends Model
{
    use HasFactory, Loggable;

    public const string JENIS_STOK_AWAL = 'stok_awal';

    public const string JENIS_MASUK = 'masuk';

    public const string JENIS_KELUAR = 'keluar';

    public const string JENIS_OPNAME = 'penyesuaian_opname';

    public const string JENIS_TRANSFER_MASUK = 'transfer_masuk';

    public const string JENIS_TRANSFER_KELUAR = 'transfer_keluar';

    public const string JENIS_PINDAH_LOKASI = 'pindah_lokasi';

    public const string JENIS_RETUR = 'retur';

    public const string JENIS_REVERSAL = 'reversal';

    public const string ARAH_MASUK = 'masuk';

    public const string ARAH_KELUAR = 'keluar';

    public const string ARAH_PENYESUAIAN = 'penyesuaian';

    public const string STATUS_POSTED = 'posted';

    public const string STATUS_REVERSED = 'reversed';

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
        'arah',
        'referensi_type',
        'referensi_id',
        'sumber_detail_id',
        'qty_perubahan',
        'nilai_mutasi',
        'saldo_sebelum',
        'saldo_sesudah',
        'saldo_nilai_setelah',
        'harga_satuan',
        'keterangan',
        'status',
        'posted_at',
        'created_by',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'tanggal' => 'date',
            'qty_perubahan' => 'decimal:4',
            'nilai_mutasi' => 'decimal:4',
            'saldo_sebelum' => 'decimal:4',
            'saldo_sesudah' => 'decimal:4',
            'saldo_nilai_setelah' => 'decimal:4',
            'harga_satuan' => 'decimal:2',
            'posted_at' => 'datetime',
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

    public function scopePosted(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_POSTED);
    }
}
