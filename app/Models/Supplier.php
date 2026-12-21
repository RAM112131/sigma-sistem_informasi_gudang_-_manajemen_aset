<?php

declare(strict_types=1);

namespace App\Models;

use App\Traits\Loggable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Supplier extends Model
{
    use HasFactory, Loggable, SoftDeletes;

    protected $table = 'suppliers';

    protected $primaryKey = 'id_supplier';

    protected $fillable = [
        'nama',
        'kontak',
        'telepon',
        'email',
        'alamat',
        'is_aktif',
    ];

    protected function casts(): array
    {
        return [
            'is_aktif' => 'boolean',
        ];
    }

    public function pembelians(): HasMany
    {
        return $this->hasMany(Pembelian::class, 'supplier_id');
    }

    public function penerimaans(): HasMany
    {
        return $this->hasMany(Penerimaan::class, 'supplier_id');
    }

    public function scopeAktif(Builder $query): Builder
    {
        return $query->where('is_aktif', true);
    }
}
