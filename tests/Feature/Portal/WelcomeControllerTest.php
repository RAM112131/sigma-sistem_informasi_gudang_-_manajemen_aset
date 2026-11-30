<?php

declare(strict_types=1);

namespace Tests\Feature\Portal;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

final class WelcomeControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_landing_page_displays_the_active_module_count(): void
    {
        $response = $this->get(route('welcome'));

        $response->assertOk()
            ->assertViewIs('welcome')
            ->assertViewHas('activeModuleCount', 7)
            ->assertSee('<strong class="stat-number">7</strong>', false);

        $this->assertSame(7, substr_count($response->getContent(), 'class="module-card"'));
    }

    public function test_only_the_visible_hero_slide_is_loaded_with_the_initial_page(): void
    {
        $response = $this->get(route('welcome'));

        $response->assertOk()
            ->assertSee('src="'.asset('images/image2.avif').'"', false)
            ->assertSee('data-src="'.asset('images/image1.avif').'"', false)
            ->assertSee('data-src="'.asset('images/image3.avif').'"', false)
            ->assertDontSee(' src="'.asset('images/image1.avif').'"', false)
            ->assertDontSee(' src="'.asset('images/image3.avif').'"', false);
    }

    public function test_authenticated_user_is_redirected_to_their_role_dashboard(): void
    {
        $user = User::factory()->create();
        $user->assignRole(Role::findOrCreate('Super Admin', 'web'));

        $this->actingAs($user)
            ->get(route('welcome'))
            ->assertRedirect(route('admin.dashboard'));
    }
}
