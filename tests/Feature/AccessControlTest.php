<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AccessControlTest extends TestCase
{
    use RefreshDatabase;

    public function test_dashboard_differs_per_role(): void
    {
        $this->actingAs(User::factory()->pentester()->create())->get('/dashboard')->assertOk()->assertSee('Perlu tindakan Anda')->assertSee('Belum ada laporan.');
        $this->actingAs(User::factory()->reviewer()->create())->get('/dashboard')->assertOk()->assertSee('Antrean laporan yang sudah diteruskan');
        $this->actingAs(User::factory()->admin()->create())->get('/dashboard')->assertOk()->assertSee('Kesehatan sistem');
    }

    public function test_only_admin_can_open_user_management(): void
    {
        $this->actingAs(User::factory()->pentester()->create())->get('/admin/users')->assertForbidden();
        $this->actingAs(User::factory()->reviewer()->create())->get('/admin/users')->assertForbidden();
        $this->actingAs(User::factory()->admin()->create())->get('/admin/users')->assertOk();
    }

    public function test_menu_matches_role(): void
    {
        $this->actingAs(User::factory()->pentester()->create())->get('/dashboard')->assertDontSee('Pengguna</a>', false);
        $this->actingAs(User::factory()->admin()->create())->get('/dashboard')->assertSee('Pengguna');
    }

    public function test_security_headers_are_sent(): void
    {
        $response = $this->get('/login');
        $response->assertHeader('X-Frame-Options', 'DENY');
        $response->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertStringContainsString("frame-ancestors 'none'", $response->headers->get('Content-Security-Policy'));
        $this->assertStringNotContainsString('unsafe-eval', $response->headers->get('Content-Security-Policy'));
    }

    public function test_role_change_applies_on_next_request(): void
    {
        $user = User::factory()->pentester()->create();
        $this->actingAs($user)->get('/admin/users')->assertForbidden();
        $user->forceFill(['role' => 'admin'])->save();
        $this->actingAs($user->fresh())->get('/admin/users')->assertOk();
    }
}
