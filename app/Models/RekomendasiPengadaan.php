<?php

declare(strict_types=1);

namespace App\Models;

use App\Traits\Loggable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

final class RekomendasiPengadaan extends Model
{
    use HasFactory, Loggable;

    protected $table = 'rekomendasi_pengadaans';

    public const string TUJUAN_STORE = 'store';

    public const string TUJUAN_SUPPLIER_LUAR = 'supplier_luar';

    protected $fillable = [
        'nomor_rekomendasi',
        'unit_bisnis_id',
        'tanggal_laporan',
        'periode_awal',
        'periode_akhir',
        'status',
        'tujuan',
        'catatan',
        'nomor_pr_eksternal',
        'nomor_po_eksternal',
        'dibuat_oleh',
        'finalized_by',
        'finalized_at',
    ];

    public function tujuanLabel(): string
    {
        $value = trim((string) $this->tujuan);

        return match ($value) {
            '' => '—',
            self::TUJUAN_SUPPLIER_LUAR => 'Supplier Luar',
            self::TUJUAN_STORE => 'Store',
            default => $value,
        };
    }

    protected function casts(): array
    {
        return [
            'tanggal_laporan' => 'date',
            'periode_awal' => 'date',
            'periode_akhir' => 'date',
            'finalized_at' => 'datetime',
        ];
    }

    public function unitBisnis(): BelongsTo
    {
        return $this->belongsTo(UnitBisnis::class, 'unit_bisnis_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'dibuat_oleh');
    }

    public function finalizedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'finalized_by');
    }

    public function details(): HasMany
    {
        return $this->hasMany(DetailRekomendasiPengadaan::class, 'rekomendasi_id');
    }

    public function scopeForUnitBisnis(Builder $query, int $unitBisnisId): Builder
    {
        return $query->where('unit_bisnis_id', $unitBisnisId);
    }
}
