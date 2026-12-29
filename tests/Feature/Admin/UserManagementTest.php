<?php

namespace Tests\Feature\Admin;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class UserManagementTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->admin()->create();
    }

    public function test_admin_creates_user_and_temporary_password_is_shown_once_and_not_logged(): void
    {
        $response = $this->actingAs($this->admin)->post('/admin/users', [
            'name' => 'Pentester Baru', 'email' => 'Baru@Example.test', 'role' => 'pentester',
        ]);
        $response->assertRedirect(route('admin.users.index'));
        $temp = session('temp_password')['password'];

        $user = User::where('email', 'baru@example.test')->firstOrFail();
        $this->assertTrue($user->must_change_password);
        $this->assertNotSame($temp, $user->password);

        $log = AuditLog::where('action', 'user.created')->firstOrFail();
        $this->assertStringNotContainsString($temp, json_encode($log->toArray()));

        $this->actingAs($this->admin)->get('/admin/users')->assertSee($temp);
        $this->actingAs($this->admin)->get('/admin/users')->assertDontSee($temp);

        auth()->logout();
        $this->post('/login', ['email' => 'baru@example.test', 'password' => $temp])->assertRedirect();
        $this->assertAuthenticatedAs($user);
    }

    public function test_email_must_be_unique(): void
    {
        User::factory()->create(['email' => 'ada@example.test']);
        $this->actingAs($this->admin)->post('/admin/users', ['name' => 'X', 'email' => 'ada@example.test', 'role' => 'reviewer'])
            ->assertSessionHasErrorsIn('createUser', 'email');
    }

    public function test_role_change_is_audited_with_before_and_after(): void
    {
        $user = User::factory()->pentester()->create();
        $this->actingAs($this->admin)->patch("/admin/users/{$user->id}", [
            'name' => $user->name, 'email' => $user->email, 'role' => 'reviewer', 'is_active' => 1,
        ])->assertRedirect();

        $this->assertSame('reviewer', $user->fresh()->role->value);
        $log = AuditLog::where('action', 'user.role_changed')->firstOrFail();
        $this->assertSame('pentester', $log->before['role']);
        $this->assertSame('reviewer', $log->after['role']);
    }

    public function test_last_active_admin_cannot_demote_or_deactivate_self(): void
    {
        $this->actingAs($this->admin)->patch("/admin/users/{$this->admin->id}", [
            'name' => 'A', 'email' => $this->admin->email, 'role' => 'reviewer', 'is_active' => 1,
        ])->assertSessionHasErrorsIn('editUser', 'role');
        $this->assertTrue($this->admin->fresh()->isAdmin());

        $this->actingAs($this->admin)->post("/admin/users/{$this->admin->id}/deactivate")->assertSessionHas('error');
        $this->assertTrue($this->admin->fresh()->is_active);
    }

    public function test_admin_can_demote_another_admin_when_one_remains(): void
    {
        $other = User::factory()->admin()->create();
        $this->actingAs($this->admin)->patch("/admin/users/{$other->id}", [
            'name' => $other->name, 'email' => $other->email, 'role' => 'reviewer', 'is_active' => 1,
        ])->assertSessionHasNoErrors();
        $this->assertTrue($other->fresh()->isReviewer());
    }

    public function test_deactivated_user_cannot_login_but_keeps_data(): void
    {
        $user = User::factory()->create();
        $this->actingAs($this->admin)->post("/admin/users/{$user->id}/deactivate")->assertSessionHas('success');
        $this->assertDatabaseHas('users', ['id' => $user->id, 'is_active' => false]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'user.deactivated', 'subject_id' => $user->id]);

        auth()->logout();
        $this->post('/login', ['email' => $user->email, 'password' => 'password']);
        $this->assertGuest();
    }

    public function test_password_reset_forces_change_and_is_audited(): void
    {
        $user = User::factory()->create();
        $this->actingAs($this->admin)->post("/admin/users/{$user->id}/reset-password")->assertSessionHas('temp_password');
        $this->assertTrue($user->fresh()->must_change_password);
        $this->assertDatabaseHas('audit_logs', ['action' => 'user.password_reset', 'subject_id' => $user->id, 'after' => null]);
    }
}
