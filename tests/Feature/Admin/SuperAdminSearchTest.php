<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use App\Models\AuditLog;
use App\Models\Gudang;
use App\Models\User;
use App\Services\SuperAdmin\PermissionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

final class SuperAdminSearchTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array<string, array<int, string>>
     */
    public static function searchRoutes(): array
    {
        return [
            'users' => ['admin.users.search'],
            'gudang' => ['admin.gudang.search'],
            'activity log' => ['admin.activity-log.search'],
        ];
    }

    #[DataProvider('searchRoutes')]
    public function test_guest_is_redirected_to_login_from_search_endpoints(string $routeName): void
    {
        $this->get(route($routeName, ['q' => 'budi']))
            ->assertRedirect(route('login'));
    }

    #[DataProvider('searchRoutes')]
    public function test_non_super_admin_is_forbidden_from_search_endpoints(string $routeName): void
    {
        $this->actingAs(User::factory()->create())
            ->getJson(route($routeName, ['q' => 'budi']))
            ->assertForbidden();
    }

    #[DataProvider('searchRoutes')]
    public function test_search_endpoints_reject_query_shorter_than_three_characters(string $routeName): void
    {
        $admin = $this->createSuperAdmin('admin-short-query');

        $this->actingAs($admin)
            ->getJson(route($routeName, ['q' => 'ab']))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('q');
    }

    public function test_user_search_returns_matching_user(): void
    {
        $admin = $this->createSuperAdmin('admin-user-search');
        User::factory()->create(['name' => 'Budi Santoso', 'username' => 'budi.santoso']);

        $response = $this->actingAs($admin)
            ->getJson(route('admin.users.search', ['q' => 'budi']))
            ->assertOk();

        $response->assertJsonPath('query', 'budi');
        $response->assertJsonPath('message', null);
        $this->assertContains(
            'Budi Santoso',
            collect($response->json('data'))->pluck('primary')->all(),
        );
    }

    public function test_gudang_search_returns_matching_warehouse(): void
    {
        $admin = $this->createSuperAdmin('admin-gudang-search');
        Gudang::query()->create([
            'kode' => 'UJI-01',
            'nama' => 'Gudang Uji Sukahati',
            'jenis' => 'gudang_umum',
            'is_aktif' => true,
        ]);

        $response = $this->actingAs($admin)
            ->getJson(route('admin.gudang.search', ['q' => 'sukahati']))
            ->assertOk();

        $this->assertContains(
            'Gudang Uji Sukahati',
            collect($response->json('data'))->pluck('primary')->all(),
        );
    }

    public function test_activity_log_search_returns_matching_log(): void
    {
        $admin = $this->createSuperAdmin('admin-log-search');
        AuditLog::query()->create([
            'causer_type' => User::class,
            'causer_id' => $admin->id,
            'action' => 'CREATE_USER',
            'subject_type' => User::class,
            'subject_id' => $admin->id,
            'description' => 'Membuat akun Budi Santoso',
        ]);

        $response = $this->actingAs($admin)
            ->getJson(route('admin.activity-log.search', ['q' => 'membuat akun']))
            ->assertOk();

        $this->assertContains(
            'Membuat akun Budi Santoso',
            collect($response->json('data'))->pluck('primary')->all(),
        );
    }

    #[DataProvider('searchRoutes')]
    public function test_search_endpoints_return_validation_message_when_nothing_matches(string $routeName): void
    {
        $admin = $this->createSuperAdmin('admin-no-match-'.str_replace('.', '-', $routeName));

        $response = $this->actingAs($admin)
            ->getJson(route($routeName, ['q' => 'zzzzz']))
            ->assertOk();

        $response->assertJsonPath('data', []);

        $message = $response->json('message');
        $this->assertIsString($message);
        $this->assertNotSame('', $message);
    }

    public function test_user_listing_highlights_the_searched_text(): void
    {
        $admin = $this->createSuperAdmin('admin-highlight');
        User::factory()->create(['name' => 'Budi Santoso', 'username' => 'budi.santoso']);

        $this->actingAs($admin)
            ->get(route('admin.users.index', ['search' => 'budi']))
            ->assertOk()
            ->assertSee('sa-search-match', false)
            ->assertSee('Santoso');
    }

    private function createSuperAdmin(string $username): User
    {
        $role = Role::findOrCreate('Super Admin', 'web');
        $user = User::factory()->create(['username' => $username, 'password' => 'password']);
        $user->assignRole($role);
        app(PermissionService::class)->synchronizeDefinitions();

        return $user->fresh();
    }
}
