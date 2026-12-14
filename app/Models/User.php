<?php

declare(strict_types=1);

namespace App\Models;

use App\Traits\HasSemanticSearch;
use App\Traits\Loggable;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Spatie\Permission\Traits\HasRoles;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, HasRoles, HasSemanticSearch, Loggable, Notifiable, SoftDeletes;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'username',
        'email',
        'no_telepon',
        'password',
        'is_aktif',
        'recording_scopes',
        'last_login_at',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'is_aktif' => 'boolean',
            'recording_scopes' => 'array',
            'last_login_at' => 'datetime',
        ];
    }

    public function unitBisnis(): BelongsToMany
    {
        return $this->belongsToMany(UnitBisnis::class, 'model_has_roles', 'model_id', 'unit_bisnis_id')
            ->wherePivot('model_type', self::class)
            ->whereNotNull('model_has_roles.unit_bisnis_id');
    }

    public function auditLogs(): MorphMany
    {
        return $this->morphMany(AuditLog::class, 'causer');
    }

    public function permintaanBarangs(): HasMany
    {
        return $this->hasMany(PermintaanBarang::class, 'dibuat_oleh');
    }

    public function pembelians(): HasMany
    {
        return $this->hasMany(Pembelian::class, 'dibuat_oleh');
    }

    public function penerimaans(): HasMany
    {
        return $this->hasMany(Penerimaan::class, 'dicatat_oleh');
    }

    public function pengeluarans(): HasMany
    {
        return $this->hasMany(Pengeluaran::class, 'dicatat_oleh');
    }

    public function pengembalians(): HasMany
    {
        return $this->hasMany(Pengembalian::class, 'dicatat_oleh');
    }

    public function stokOpnames(): HasMany
    {
        return $this->hasMany(StokOpname::class, 'dicatat_oleh');
    }

    public function mutasiStoks(): HasMany
    {
        return $this->hasMany(MutasiStok::class, 'created_by');
    }

    public function kwhRecords(): HasMany
    {
        return $this->hasMany(KwhRecord::class, 'dicatat_oleh');
    }

    public function getSemanticText(): string
    {
        $text = "Pengguna bernama {$this->name}, dengan username {$this->username}.";

        if (! $this->exists) {
            return $text;
        }

        $this->loadMissing(['roles:id,name']);

        $roles = $this->roles->pluck('name')->filter()->values();
        if ($roles->isNotEmpty()) {
            $text .= ' Role: '.$roles->join(', ').'.';
        }

        return $text;
    }

    /**
     * @return list<string>
     */
    public function allowedRecordingKategoriPenggunaan(): array
    {
        $scopes = is_array($this->recording_scopes) ? $this->recording_scopes : [];

        return array_values(array_unique(array_filter(
            array_map('strval', (array) ($scopes['kategori_penggunaan'] ?? []))
        )));
    }

    /**
     * @return list<int>
     */
    public function allowedRecordingDivisiIds(): array
    {
        $scopes = is_array($this->recording_scopes) ? $this->recording_scopes : [];

        return array_values(array_unique(array_filter(
            array_map('intval', (array) ($scopes['divisi_peminta_ids'] ?? []))
        )));
    }
}
