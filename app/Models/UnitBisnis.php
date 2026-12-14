<?php

declare(strict_types=1);

namespace App\Models;

use App\Traits\HasSemanticSearch;
use App\Traits\Loggable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class UnitBisnis extends Model
{
    use HasFactory, HasSemanticSearch, Loggable, SoftDeletes;

    protected $table = 'unit_bisnis';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'kode',
        'nama',
        'jenis',
        'alamat',
        'keterangan',
        'is_aktif',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_aktif' => 'boolean',
        ];
    }

    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'model_has_roles', 'unit_bisnis_id', 'model_id')
            ->wherePivot('model_type', User::class);
    }

    public function divisiPemintas(): HasMany
    {
        return $this->hasMany(DivisiPeminta::class, 'unit_bisnis_id');
    }

    public function lokasiPenyimpanan(): HasMany
    {
        return $this->hasMany(LokasiPenyimpanan::class, 'unit_bisnis_id');
    }

    public function stoks(): HasMany
    {
        return $this->hasMany(Stok::class, 'unit_bisnis_id');
    }

    public function mutasiStoks(): HasMany
    {
        return $this->hasMany(MutasiStok::class, 'unit_bisnis_id');
    }

    public function permintaanBarangs(): HasMany
    {
        return $this->hasMany(PermintaanBarang::class, 'unit_bisnis_id');
    }

    public function pembelians(): HasMany
    {
        return $this->hasMany(Pembelian::class, 'unit_bisnis_id');
    }

    public function pembelianMasuks(): HasMany
    {
        return $this->hasMany(Pembelian::class, 'tujuan_unit_bisnis_id');
    }

    public function transferKeluar(): HasMany
    {
        return $this->hasMany(TransferStok::class, 'unit_asal_id');
    }

    public function transferMasuk(): HasMany
    {
        return $this->hasMany(TransferStok::class, 'unit_tujuan_id');
    }

    public function penerimaans(): HasMany
    {
        return $this->hasMany(Penerimaan::class, 'unit_bisnis_id');
    }

    public function pengeluarans(): HasMany
    {
        return $this->hasMany(Pengeluaran::class, 'unit_bisnis_id');
    }

    public function pengembalians(): HasMany
    {
        return $this->hasMany(Pengembalian::class, 'unit_bisnis_id');
    }

    public function stokOpnames(): HasMany
    {
        return $this->hasMany(StokOpname::class, 'unit_bisnis_id');
    }

    public function periodeStoks(): HasMany
    {
        return $this->hasMany(PeriodeStok::class, 'unit_bisnis_id');
    }

    public function saldoStokPeriodes(): HasMany
    {
        return $this->hasMany(SaldoStokPeriode::class, 'unit_bisnis_id');
    }

    public function hppHistories(): HasMany
    {
        return $this->hasMany(HppHistory::class, 'unit_bisnis_id');
    }

    public function kwhRecords(): HasMany
    {
        return $this->hasMany(KwhRecord::class, 'unit_bisnis_id');
    }

    public function auditLogs(): HasMany
    {
        return $this->hasMany(AuditLog::class, 'unit_bisnis_id');
    }

    public function scopeAktif(Builder $query): Builder
    {
        return $query->where('is_aktif', true);
    }

    public function getSemanticText(): string
    {
        return implode(' ', array_filter([
            $this->nama,
            $this->alamat,
            $this->keterangan,
        ]));
    }
}
