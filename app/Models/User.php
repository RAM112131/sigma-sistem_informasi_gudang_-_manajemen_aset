<?php

declare(strict_types=1);

namespace App\Models;

use App\Traits\HasSemanticSearch;
use App\Traits\Loggable;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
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
        'password',
        'is_aktif',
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
        ];
    }

    public function unitBisnis(): BelongsToMany
    {
        return $this->belongsToMany(UnitBisnis::class, 'user_unit_bisnis')
            ->withTimestamps();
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
}
