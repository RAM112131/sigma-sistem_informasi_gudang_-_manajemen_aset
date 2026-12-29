<?php

declare(strict_types=1);

namespace App\Models;

use App\Traits\Loggable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class PrintExportProfile extends Model
{
    use HasFactory, Loggable;

    protected $table = 'print_export_profiles';

    protected $fillable = [
        'unit_bisnis_id',
        'nama_perusahaan',
        'judul_header',
        'alamat',
        'orientasi',
        'penandatangan_kiri_label',
        'penandatangan_kiri_nama',
        'penandatangan_kanan_label',
        'penandatangan_kanan_nama',
        'footer_text',
        'is_aktif',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'is_aktif' => 'boolean',
        ];
    }

    public function unitBisnis(): BelongsTo
    {
        return $this->belongsTo(UnitBisnis::class, 'unit_bisnis_id');
    }

    public function updatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }
}
