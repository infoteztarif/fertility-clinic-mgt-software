<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuthenticationTest extends TestCase
{
    use RefreshDatabase;

    public function test_active_user_signs_in(): void
    {
        $user = User::factory()->create();

        $this->post('/login', ['email' => $user->email, 'password' => 'password'])->assertRedirect(route('ivf.home'));

        $this->assertAuthenticatedAs($user);
    }

    public function test_suspended_user_cannot_sign_in(): void
    {
        $user = User::factory()->suspended()->create();

        $this->post('/login', ['email' => $user->email, 'password' => 'password'])->assertSessionHasErrors('email');

        $this->assertGuest();
    }

    public function test_user_suspended_after_sign_in_loses_the_session(): void
    {
        $this->actingAs(User::factory()->suspended()->create())->get('/')->assertRedirect(route('login'));

        $this->assertGuest();
    }

    public function test_sixth_attempt_is_blocked_after_five_failures(): void
    {
        $user = User::factory()->create();
        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->post('/login', ['email' => $user->email, 'password' => 'wrong']);
        }

        $this->post('/login', ['email' => $user->email, 'password' => 'password'])->assertSessionHasErrors('email');

        $this->assertGuest();
    }

    public function test_login_page_does_not_expose_the_demo_password_outside_local(): void
    {
        $this->get('/login')->assertOk()->assertDontSee('admin123');
    }

    public function test_seeded_demo_admin_signs_in(): void
    {
        $this->seed(DatabaseSeeder::class);

        $this->post('/login', ['email' => 'admin@aura-ivf.com', 'password' => 'admin123']);

        $this->assertAuthenticated();
    }

    public function test_seeder_creates_no_demo_accounts_in_production(): void
    {
        $this->app['env'] = 'production';

        $this->app->make(DatabaseSeeder::class)->run();

        $this->assertDatabaseCount('users', 0);
    }

    public function test_command_creates_an_administrator(): void
    {
        $this->artisan('clinic:create-admin', ['name' => 'Asha', 'email' => 'asha@example.com'])
            ->expectsQuestion('Password (at least 8 characters)', 'long-secret')
            ->assertSuccessful();

        $this->assertTrue(User::firstWhere('email', 'asha@example.com')->canAccessTab('settings'));
    }

    public function test_csrf_protection_has_no_exceptions(): void
    {
        $middleware = $this->app->make(ValidateCsrfToken::class);

        $this->assertSame([], $middleware->getExcludedPaths());
    }
}
