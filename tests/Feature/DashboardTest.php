<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_are_redirected_to_the_login_page()
    {
        $response = $this->get(route('dashboard'));
        $response->assertRedirect(route('login'));
    }

    public function test_authenticated_users_can_visit_the_dashboard()
    {
        $user = User::factory()->owner()->create();
        $this->actingAs($user);

        $response = $this->get(route('dashboard'));
        $response->assertOk();
    }

    public function test_every_admin_menu_screen_opens_for_staff()
    {
        $this->actingAs(User::factory()->owner()->create());

        foreach (Route::getRoutes()->getRoutesByName() as $name => $route) {
            if (str_starts_with($name, 'admin.') && in_array('GET', $route->methods()) && $route->parameterNames() === []) {
                $this->get(route($name))->assertOk();
            }
        }
    }

    public function test_guests_cannot_open_admin_screens()
    {
        $this->get(route('admin.settings.edit', 'company'))->assertRedirect(route('login'));
    }
}
