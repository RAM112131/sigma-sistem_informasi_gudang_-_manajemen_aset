<?php

declare(strict_types=1);

namespace App\Http\Requests\SuperAdmin;

use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Routing\Route;

abstract class SuperAdminRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();
        $route = $this->route();

        if (! $user instanceof User || ! $route instanceof Route) {
            return false;
        }

        $permissions = [];

        foreach ($route->gatherMiddleware() as $middleware) {
            if (is_string($middleware) && str_starts_with($middleware, 'permission:')) {
                array_push($permissions, ...explode('|', substr($middleware, strlen('permission:'))));
            }
        }

        return $permissions !== [] && $user->canAny($permissions);
    }
}
