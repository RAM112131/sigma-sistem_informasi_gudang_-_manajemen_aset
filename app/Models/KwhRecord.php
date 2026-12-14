<?php

declare(strict_types=1);

namespace App\Models;

use App\Traits\Loggable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class KwhRecord extends Model
{
    use HasFactory, Loggable;

    protected $table = 'kwh_records';

    protected $fillable = [
        'unit_bisnis_id',
        'tanggal_catat',
        'meter_lwbp',
        'selisih_lwbp',
        'meter_wbp',
        'selisih_wbp',
        'ct_factor',
        'tarif_lwbp',
        'tarif_wbp',
        'nominal_lwbp',
        'nominal_wbp',
        'total_biaya',
        'keterangan',
        'dicatat_oleh',
        'status',
        'posted_by',
        'posted_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'tanggal_catat' => 'date',
            'meter_lwbp' => 'decimal:4',
            'selisih_lwbp' => 'decimal:4',
            'meter_wbp' => 'decimal:4',
            'selisih_wbp' => 'decimal:4',
            'ct_factor' => 'decimal:2',
            'tarif_lwbp' => 'decimal:6',
            'tarif_wbp' => 'decimal:6',
            'nominal_lwbp' => 'decimal:4',
            'nominal_wbp' => 'decimal:4',
            'total_biaya' => 'decimal:4',
            'posted_at' => 'datetime',
        ];
    }

    public function unitBisnis(): BelongsTo
    {
        return $this->belongsTo(UnitBisnis::class, 'unit_bisnis_id');
    }

    public function pencatat(): BelongsTo
    {
        return $this->belongsTo(User::class, 'dicatat_oleh');
    }

    public function postedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'posted_by');
    }

    public function scopeForUnitBisnis(Builder $query, int $unitBisnisId): Builder
    {
        return $query->where('unit_bisnis_id', $unitBisnisId);
    }
}
