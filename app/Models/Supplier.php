<?php

declare(strict_types=1);

namespace App\Models;

use App\Traits\Loggable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

final class Supplier extends Model
{
    use HasFactory, Loggable, SoftDeletes;

    protected $fillable = [
        'gudang_id',
        'kode',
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

    public function gudang(): BelongsTo
    {
        return $this->belongsTo(Gudang::class);
    }

    public function purchaseOrders(): HasMany
    {
        return $this->hasMany(PurchaseOrder::class);
    }

    public function scopeForGudang(Builder $query, int $gudangId): Builder
    {
        return $query->where(function (Builder $scope) use ($gudangId): void {
            $scope->where('gudang_id', $gudangId)->orWhereNull('gudang_id');
        });
    }
}
