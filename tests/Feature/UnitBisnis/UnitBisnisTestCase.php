<?php

declare(strict_types=1);

namespace Tests\Feature\UnitBisnis;

use Database\Seeders\RolePermissionSeeder;
use Tests\TestCase;

abstract class UnitBisnisTestCase extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolePermissionSeeder::class);
    }
}
