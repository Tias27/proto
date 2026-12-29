<?php

namespace Tests\Feature\Auth;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\RateLimiter;
use Tests\TestCase;

class AuthenticationTest extends TestCase
{
    use RefreshDatabase;

    public function test_login_screen_renders_without_registration_link(): void
    {
        $this->get('/login')->assertOk()->assertSee('Masuk')->assertDontSee('Register')
            ->assertSee('Hubungi Admin untuk reset kata sandi');
        $this->get('/register')->assertNotFound();
        $this->get('/forgot-password')->assertNotFound();
    }

    public function test_user_can_login_and_login_is_audited(): void
    {
        $user = User::factory()->pentester()->create();

        $this->post('/login', ['email' => $user->email, 'password' => 'password'])
            ->assertRedirect(route('dashboard', absolute: false));

        $this->assertAuthenticatedAs($user);
        $this->assertNotNull($user->fresh()->last_login_at);
        $this->assertDatabaseHas('audit_logs', ['action' => 'auth.login', 'actor_id' => $user->id]);
    }

    public function test_failure_message_does_not_distinguish_unknown_email_wrong_password_or_inactive(): void
    {
        $user = User::factory()->create();
        $inactive = User::factory()->inactive()->create();

        $wrong = $this->from('/login')->post('/login', ['email' => $user->email, 'password' => 'salah'])->getSession()->get('errors')->first('email');
        $unknown = $this->from('/login')->post('/login', ['email' => 'tidak-ada@example.test', 'password' => 'salah'])->getSession()->get('errors')->first('email');
        $off = $this->from('/login')->post('/login', ['email' => $inactive->email, 'password' => 'password'])->getSession()->get('errors')->first('email');

        $this->assertGuest();
        $this->assertSame('Email atau kata sandi tidak sesuai.', $wrong);
        $this->assertSame($wrong, $unknown);
        $this->assertSame($wrong, $off);
        $this->assertSame(3, AuditLog::where('action', 'auth.login_failed')->count());
    }

    public function test_login_is_throttled_after_five_failed_attempts(): void
    {
        RateLimiter::clear('x');
        $user = User::factory()->create();
        for ($i = 0; $i < 5; $i++) {
            $this->post('/login', ['email' => $user->email, 'password' => 'salah']);
        }
        $response = $this->from('/login')->post('/login', ['email' => $user->email, 'password' => 'password']);

        $this->assertGuest();
        $this->assertStringContainsString('Terlalu banyak percobaan', $response->getSession()->get('errors')->first('email'));
    }

    public function test_logout_destroys_session(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->post('/logout')->assertRedirect(route('login'));
        $this->assertGuest();
        $this->assertDatabaseHas('audit_logs', ['action' => 'auth.logout', 'actor_id' => $user->id]);
    }

    public function test_guest_is_redirected_to_login(): void
    {
        $this->get('/dashboard')->assertRedirect(route('login'));
    }

    public function test_deactivated_user_with_existing_session_is_logged_out(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);
        $user->forceFill(['is_active' => false])->save();

        $this->get('/dashboard')->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_temporary_password_must_be_changed_before_using_the_app(): void
    {
        $user = User::factory()->create(['must_change_password' => true]);

        $this->actingAs($user)->get('/dashboard')->assertRedirect(route('profile.edit'));

        $this->actingAs($user)->put('/password', [
            'current_password' => 'password',
            'password' => 'BaruSekali123',
            'password_confirmation' => 'BaruSekali123',
        ])->assertRedirect(route('profile.edit'));

        $this->assertFalse($user->fresh()->must_change_password);
        $this->actingAs($user->fresh())->get('/dashboard')->assertOk();
    }

    public function test_weak_password_is_rejected(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->from('/profile')->put('/password', [
            'current_password' => 'password', 'password' => 'lemah', 'password_confirmation' => 'lemah',
        ])->assertSessionHasErrorsIn('updatePassword', 'password');
    }
}
