<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Session\TokenMismatchException;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

// PRD 19, DESIGN 11.1 dan 11.4: format error dan pesan pengguna.
class ErrorHandlingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        // Verifikasi CSRF dimatikan Laravel saat unit test, jadi kondisi ERR-14 disimulasikan.
        Route::middleware('web')->post('/_test/csrf', fn () => throw new TokenMismatchException('CSRF token mismatch.'));
        Route::middleware('web')->get('/_test/boom', fn () => throw new \RuntimeException('detail internal rahasia'));
    }

    public function test_expired_session_on_form_redirects_to_login_with_message(): void
    {
        $this->post('/_test/csrf')->assertRedirect(route('login'))
            ->assertSessionHas('status', 'Sesi Anda telah berakhir. Silakan login kembali.');
    }

    public function test_expired_session_on_json_returns_err_14(): void
    {
        $this->postJson('/_test/csrf')->assertStatus(419)
            ->assertExactJson(['data' => null, 'error' => ['code' => 'ERR-14', 'message' => 'Sesi Anda telah berakhir. Silakan login kembali.']]);
    }

    public function test_not_found_uses_indonesian_page(): void
    {
        $this->actingAs(User::factory()->pentester()->create())->get('/reports/999999')
            ->assertNotFound()->assertSee('Anda tidak memiliki akses ke halaman ini.');
    }

    public function test_forbidden_json_uses_design_format(): void
    {
        $this->actingAs(User::factory()->reviewer()->create())->getJson('/reports/create')
            ->assertForbidden()->assertJsonPath('data', null)->assertJsonPath('error.code', 'HTTP_403');
    }

    public function test_unexpected_error_hides_details(): void
    {
        config(['app.debug' => false]);
        $this->get('/_test/boom')->assertStatus(500)->assertSee('Terjadi kesalahan')->assertDontSee('detail internal rahasia');
        $this->getJson('/_test/boom')->assertStatus(500)->assertDontSee('detail internal rahasia')
            ->assertJsonPath('data', null)->assertJsonPath('error.code', 'HTTP_500')
            ->assertJsonPath('error.message', 'Terjadi kesalahan. Silakan coba beberapa saat lagi.')
            ->assertJsonStructure(['data', 'error' => ['code', 'message', 'reference']]);
    }

    public function test_json_validation_and_unauthenticated_errors_use_design_format(): void
    {
        $this->getJson('/dashboard')->assertUnauthorized()
            ->assertExactJson(['data' => null, 'error' => ['code' => 'HTTP_401', 'message' => 'Sesi Anda telah berakhir. Silakan login kembali.']]);

        $this->actingAs(User::factory()->pentester()->create())->postJson('/reports', [])
            ->assertUnprocessable()->assertJsonPath('data', null)->assertJsonPath('error.code', 'VALIDATION')
            ->assertJsonValidationErrors(['file', 'project_name'], 'error.fields');
    }
}
