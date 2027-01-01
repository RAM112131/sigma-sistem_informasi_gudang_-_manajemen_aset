<?php

declare(strict_types=1);

namespace App\Models;

use App\Traits\HasSemanticSearch;
use App\Traits\Loggable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

final class Penerimaan extends Model
{
    use HasFactory, HasSemanticSearch, Loggable;

    protected $table = 'penerimaans';

    protected $fillable = [
        'nomor_penerimaan',
        'unit_bisnis_id',
        'pengeluaran_store_id',
        'nomor_pr_eksternal',
        'nomor_po_eksternal',
        'sumber_penerimaan',
        'supplier_id',
        'pemesan',
        'pengambil_barang',
        'metode_pembayaran',
        'tanpa_surat_jalan',
        'alasan_tanpa_sj',
        'tanggal_penerimaan',
        'status',
        'catatan',
        'pelaksana_fisik_id',
        'dicatat_oleh',
        'posted_by',
        'posted_at',
        'zero_cost_confirmed_by',
        'zero_cost_confirmed_at',
        'reversed_by',
        'reversed_at',
        'reversal_reason',
        'file_bukti_path',
    ];

    protected function casts(): array
    {
        return [
            'tanggal_penerimaan' => 'date',
            'tanpa_surat_jalan' => 'boolean',
            'posted_at' => 'datetime',
            'zero_cost_confirmed_at' => 'datetime',
            'reversed_at' => 'datetime',
        ];
    }

    public function unitBisnis(): BelongsTo
    {
        return $this->belongsTo(UnitBisnis::class, 'unit_bisnis_id');
    }

    public function pengeluaranStore(): BelongsTo
    {
        return $this->belongsTo(Pengeluaran::class, 'pengeluaran_store_id');
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class, 'supplier_id');
    }

    public function pelaksanaFisik(): BelongsTo
    {
        return $this->belongsTo(User::class, 'pelaksana_fisik_id');
    }

    public function pencatat(): BelongsTo
    {
        return $this->belongsTo(User::class, 'dicatat_oleh');
    }

    public function postedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'posted_by');
    }

    public function details(): HasMany
    {
        return $this->hasMany(DetailPenerimaan::class, 'penerimaan_id');
    }

    public function scopeForUnitBisnis(Builder $query, int $unitBisnisId): Builder
    {
        return $query->where('unit_bisnis_id', $unitBisnisId);
    }

    public function getSemanticText(): string
    {
        $this->loadMissing(['supplier:id_supplier,nama', 'details.barang:id,kode,nama']);

        $items = $this->details->map(static fn (DetailPenerimaan $d): string => implode(' ', array_filter([
            $d->barang?->kode,
            $d->barang?->nama,
            $d->deskripsi_barang,
        ])))->implode(' ');

        return implode(' ', array_filter([
            $this->nomor_penerimaan,
            $this->nomor_pr_eksternal,
            $this->nomor_po_eksternal,
            $this->supplier?->nama,
            $this->sumber_penerimaan,
            $items,
        ]));
    }
}
