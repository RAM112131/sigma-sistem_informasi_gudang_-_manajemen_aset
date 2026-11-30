<?php

declare(strict_types=1);

namespace App\Http\Requests\SuperAdmin;

final class DeleteRoleRequest extends SuperAdminRequest
{
    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [];
    }
}
