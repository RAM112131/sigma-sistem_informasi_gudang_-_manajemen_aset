<?php

declare(strict_types=1);

namespace App\Models;

use App\Traits\Loggable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class UnitBisnis extends Model
{
    use HasFactory, Loggable, SoftDeletes;

    public const array JENIS_LABELS = [
        'store' => 'Store / Sentral',
        'gudang_umum' => 'Gudang Umum',
        'operasional' => 'Unit Operasional',
    ];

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

    protected function kode(): Attribute
    {
        return Attribute::make(
            set: static fn (?string $value): ?string => $value !== null ? strtoupper(trim($value)) : null,
        );
    }

    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'user_unit_bisnis')
            ->withTimestamps();
    }

    public function scopeAktif(Builder $query): Builder
    {
        return $query->where('is_aktif', true);
    }

    public function jenisLabel(): string
    {
        return self::JENIS_LABELS[$this->jenis] ?? ucfirst(str_replace('_', ' ', (string) $this->jenis));
    }
}

