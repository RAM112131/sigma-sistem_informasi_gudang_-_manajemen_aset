<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::transaction(function (): void {
            $now = now();
            $menu = DB::table('menus')
                ->where('key', 'admin.system-recovery')
                ->first();

            $attributes = [
                'label' => 'Pemulihan Database',
                'route_name' => 'admin.system-recovery.index',
                'module_key' => 'admin.system-recovery',
                'group_key' => 'admin',
                'group_label' => 'Administrasi Sistem',
                'icon' => 'database',
                'sort_order' => 70,
                'required_roles' => null,
                'is_active' => true,
                'updated_at' => $now,
            ];

            if ($menu === null) {
                $menuId = DB::table('menus')->insertGetId([
                    'key' => 'admin.system-recovery',
                    ...$attributes,
                    'created_at' => $now,
                ]);
            } else {
                DB::table('menus')->where('id', $menu->id)->update($attributes);
                $menuId = $menu->id;
            }

            DB::table('menu_permissions')->updateOrInsert(
                [
                    'menu_id' => $menuId,
                    'permission_name' => 'admin.system-recovery.restore',
                    'guard_name' => 'web',
                ],
                ['is_navigation' => true],
            );
        });
    }

    public function down(): void
    {
        DB::transaction(function (): void {
            $menuId = DB::table('menus')
                ->where('key', 'admin.system-recovery')
                ->value('id');

            if ($menuId === null) {
                return;
            }

            DB::table('menu_permissions')
                ->where('menu_id', $menuId)
                ->where('permission_name', 'admin.system-recovery.restore')
                ->where('guard_name', 'web')
                ->delete();

            DB::table('menus')->where('id', $menuId)->delete();
        });
    }
};
