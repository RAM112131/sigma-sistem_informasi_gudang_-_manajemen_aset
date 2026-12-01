<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('menus', static function (Blueprint $table): void {
            $table->id();
            $table->string('key')->unique();
            $table->string('label');
            $table->string('route_name');
            $table->string('module_key')->index();
            $table->string('group_key')->index();
            $table->string('group_label');
            $table->string('icon')->default('dashboard');
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->json('required_roles')->nullable();
            $table->boolean('is_active')->default(true)->index();
            $table->timestamps();
        });

        Schema::create('menu_permissions', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('menu_id')->constrained()->cascadeOnDelete();
            $table->string('permission_name');
            $table->string('guard_name')->default('web');
            $table->boolean('is_navigation')->default(false);
            $table->unique(['menu_id', 'permission_name', 'guard_name']);
            $table->index(['permission_name', 'guard_name']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('menu_permissions');
        Schema::dropIfExists('menus');
    }
};
