<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

final class Menu extends Model
{
    protected $fillable = [
        'key',
        'label',
        'route_name',
        'module_key',
        'group_key',
        'group_label',
        'icon',
        'sort_order',
        'required_roles',
        'is_active',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'sort_order' => 'integer',
            'required_roles' => 'array',
            'is_active' => 'boolean',
        ];
    }

    public function permissionDefinitions(): HasMany
    {
        return $this->hasMany(MenuPermission::class);
    }
}
