<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ExampleTest extends TestCase
{
    use RefreshDatabase;

    public function test_home_sends_customers_to_their_portal_and_staff_to_the_admin_console()
    {
        $this->get(route('home'))->assertRedirect('/portal');
        $this->get('/portal')->assertRedirect('/portal/login');
        $this->actingAs(User::factory()->create())->get(route('home'))->assertRedirect('/admin');
    }

    public function test_unknown_pages_404_but_other_sites_sent_here_by_the_walled_garden_go_to_quick_pay()
    {
        $this->get('/no-such-page')->assertNotFound();
        $this->get('http://news.example.com/today')->assertRedirect(rtrim((string) config('app.url'), '/').'/pay');
    }

    public function test_public_registration_is_disabled()
    {
        $this->get('/register')->assertNotFound();
    }
}
