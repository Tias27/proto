<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use App\Services\Auth\IpLogin;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Masuk otomatis dari IP terdaftar (fitur demo, config/ip_login.php). */
class IpLoginTest extends TestCase
{
    use RefreshDatabase;

    private function enable(string $rules): void
    {
        config(['ip_login.enabled' => true, 'ip_login.rules' => $rules]);
    }

    public function test_disabled_by_default_shows_no_card_and_rejects_post(): void
    {
        User::factory()->pentester()->create();

        $this->get('/login')->assertOk()->assertDontSee('Perangkat dikenali');
        $this->post(route('login.ip'))->assertForbidden();
        $this->assertGuest();
    }

    public function test_whitelisted_ip_sees_card_and_logs_in_with_audit(): void
    {
        $user = User::factory()->pentester()->create(['name' => 'Pentester IP']);
        $this->enable("10.0.0.0/24={$user->email}");

        $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.7'])->get('/login')
            ->assertOk()->assertSee('Perangkat dikenali')->assertSee('Masuk sebagai Pentester IP')->assertSee('data-countdown="3"', false);

        $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.7'])->post(route('login.ip'))
            ->assertRedirect(route('dashboard', absolute: false));
        $this->assertAuthenticatedAs($user);
        $this->assertDatabaseHas('audit_logs', ['action' => 'auth.login_ip', 'actor_id' => $user->id]);
    }

    public function test_other_ip_and_spoofed_forwarded_header_are_rejected(): void
    {
        $user = User::factory()->pentester()->create();
        $this->enable("10.0.0.7={$user->email}");

        $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.8'])->get('/login')->assertDontSee('Perangkat dikenali');
        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.9'])
            ->withHeader('X-Forwarded-For', '10.0.0.7')->post(route('login.ip'))->assertForbidden();
        $this->assertGuest();
    }

    public function test_inactive_account_is_never_logged_in(): void
    {
        $user = User::factory()->inactive()->create();
        $this->enable("127.0.0.1={$user->email}");

        $this->get('/login')->assertDontSee('Perangkat dikenali');
        $this->post(route('login.ip'))->assertForbidden();
        $this->assertGuest();
    }

    public function test_always_off_in_production(): void
    {
        $user = User::factory()->pentester()->create();
        $this->enable("127.0.0.1={$user->email}");
        $this->assertNotNull(app(IpLogin::class)->userFor('127.0.0.1'));

        $this->app['env'] = 'production';
        $this->assertNull(app(IpLogin::class)->userFor('127.0.0.1'));
    }

    public function test_countdown_is_skipped_right_after_logout(): void
    {
        $user = User::factory()->pentester()->create();
        $this->enable("127.0.0.1={$user->email}");

        $this->actingAs($user)->post(route('logout'));
        $this->get('/login')->assertSee('Perangkat dikenali')->assertSee('data-countdown="0"', false);
    }
}
