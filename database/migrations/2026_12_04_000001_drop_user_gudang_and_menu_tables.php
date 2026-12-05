<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::dropIfExists('user_gudang');
        Schema::dropIfExists('menu_permissions');
        Schema::dropIfExists('menus');
    }

    public function down(): void
    {
        if (! Schema::hasTable('menus')) {
            Schema::create('menus', function (Blueprint $table): void {
                $table->id();
                $table->string('key')->unique();
                $table->string('label');
                $table->string('route_name');
                $table->string('module_key');
                $table->string('group_key');
                $table->string('group_label');
                $table->string('icon');
                $table->unsignedInteger('sort_order')->default(0);
                $table->json('required_roles')->nullable();
                $table->boolean('is_active')->default(true);
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('menu_permissions')) {
            Schema::create('menu_permissions', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('menu_id')->constrained('menus')->cascadeOnDelete();
                $table->string('permission_name');
                $table->string('guard_name')->default('web');
                $table->boolean('is_navigation')->default(false);
                $table->timestamps();

                $table->unique(['menu_id', 'permission_name', 'guard_name']);
                $table->index(['permission_name', 'guard_name']);
            });
        }

        if (! Schema::hasTable('user_gudang') && Schema::hasTable('gudangs')) {
            Schema::create('user_gudang', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
                $table->foreignId('gudang_id')->constrained('gudangs')->cascadeOnDelete();
                $table->timestamps();

                $table->unique(['user_id', 'gudang_id']);
            });
        }
    }
};
