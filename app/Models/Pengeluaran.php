<?php

declare(strict_types=1);

namespace App\Models;

use App\Traits\Loggable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

final class Pengeluaran extends Model
{
    use HasFactory, Loggable;

    protected $table = 'pengeluarans';

    protected $fillable = [
        'nomor_pengeluaran',
        'unit_bisnis_id',
        'jenis_penerima',
        'unit_tujuan_id',
        'hpp_unit_snapshot',
        'tanggal_pengeluaran',
        'sumber_pencatatan',
        'nomor_bukti_asal',
        'tanggal_bukti_asal',
        'pemohon',
        'petugas',
        'unit_peminta_teks',
        'pelaksana_fisik_id',
        'file_bukti_path',
        'catatan',
        'status',
        'dicatat_oleh',
        'posted_by',
        'posted_at',
        'reversed_by',
        'reversed_at',
        'reversal_reason',
    ];

    protected function casts(): array
    {
        return [
            'tanggal_pengeluaran' => 'date',
            'tanggal_bukti_asal' => 'date',
            'hpp_unit_snapshot' => 'decimal:6',
            'posted_at' => 'datetime',
            'reversed_at' => 'datetime',
        ];
    }

    public function unitBisnis(): BelongsTo
    {
        return $this->belongsTo(UnitBisnis::class, 'unit_bisnis_id');
    }

    public function unitTujuan(): BelongsTo
    {
        return $this->belongsTo(UnitBisnis::class, 'unit_tujuan_id');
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

    public function reversedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reversed_by');
    }

    public function details(): HasMany
    {
        return $this->hasMany(DetailPengeluaran::class, 'pengeluaran_id');
    }

    public function pengembalians(): HasMany
    {
        return $this->hasMany(Pengembalian::class, 'pengeluaran_asal_id');
    }

    public function scopeForUnitBisnis(Builder $query, int $unitBisnisId): Builder
    {
        return $query->where('unit_bisnis_id', $unitBisnisId);
    }

    public function petugasLabel(): string
    {
        $petugas = trim((string) ($this->petugas ?? ''));

        if ($petugas !== '') {
            return $petugas;
        }

        return $this->pelaksanaFisik?->name ?? $this->pencatat?->name ?? 'Admin Store';
    }

    public function penerimaLabel(): string
    {
        return match ($this->jenis_penerima) {
            'unit_bisnis' => $this->unitTujuan?->nama ?? 'Unit Bisnis',
            'divisi' => $this->details
                ->map(static fn (DetailPengeluaran $detail): ?string => $detail->divisiPeminta?->nama)
                ->filter()
                ->unique()
                ->implode(', ') ?: (trim((string) ($this->pemohon ?? '')) ?: 'Divisi / Area'),
            default => trim((string) ($this->pemohon ?? '')) ?: 'Karyawan',
        };
    }
}
