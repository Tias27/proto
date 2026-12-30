<?php

namespace Tests\Feature\Security;

use App\Enums\ReportStatus;
use App\Models\FindingImage;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Route as Router;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\Support\BuildsReports;
use Tests\TestCase;

/**
 * SEC-13, ERR-10: pengujian akses lintas pengguna. Setiap route yang menerima ID laporan, revisi, atau gambar ditelusuri
 * otomatis dari daftar route, sehingga route baru ikut teruji. Pentester lain harus mendapat 404 tanpa isi laporan.
 */
class CrossUserAccessTest extends TestCase
{
    use BuildsReports, RefreshDatabase;

    /** @return list<Route> */
    private function routes(callable $filter): array
    {
        return array_values(array_filter(Router::getRoutes()->getRoutes(), $filter));
    }

    private function hit(User $user, Route $route, array $params): TestResponse
    {
        $method = collect($route->methods())->first(fn ($m) => $m !== 'HEAD');
        $uri = '/'.preg_replace_callback('/\{(\w+)\??\}/', fn ($m) => $params[$m[1]] ?? 1, $route->uri());

        return $this->actingAs($user)->call($method, $uri);
    }

    public function test_other_pentester_gets_404_on_every_report_route(): void
    {
        Storage::fake('local');
        $owner = User::factory()->pentester()->create();
        $attacker = User::factory()->pentester()->create();
        $report = $this->makeReport($owner, ReportStatus::Returned, ['status_source' => 'ai', 'project_name' => 'Proyek Rahasia Pemilik']);
        $image = FindingImage::create(['revision_id' => $report->current_revision_id, 'image_ref' => 'img1', 'storage_key' => 'images/x.png', 'mime' => 'image/png']);
        Storage::disk('local')->put('images/x.png', 'png');
        $params = ['report' => $report->id, 'revision' => $report->current_revision_id, 'image' => $image->id, 'variant' => 'original'];

        $routes = $this->routes(fn (Route $r) => ! str_starts_with($r->uri(), 'admin/') && preg_match('/\{(report|revision|image)\}/', $r->uri()));
        $this->assertGreaterThanOrEqual(7, count($routes), 'daftar route laporan tidak terbaca');

        foreach ($routes as $route) {
            $res = $this->hit($attacker, $route, $params);
            $this->assertSame(404, $res->getStatusCode(), $route->uri().' harus 404 untuk pentester lain');
            $this->assertStringNotContainsString('Proyek Rahasia Pemilik', (string) $res->getContent(), $route->uri());

            // Pemilik tetap bisa membuka route GET yang sama (memastikan 404 di atas bukan karena URL salah).
            if (in_array('GET', $route->methods(), true)) {
                $this->assertContains($this->hit($owner, $route, $params)->getStatusCode(), [200, 302], $route->uri().' untuk pemilik');
            }
        }
    }

    public function test_ids_from_another_report_cannot_be_mixed_in(): void
    {
        Storage::fake('local');
        $owner = User::factory()->pentester()->create();
        $mine = $this->makeReport($owner, ReportStatus::Approved, ['status_source' => 'ai']);
        $theirs = $this->makeReport(User::factory()->pentester()->create(), ReportStatus::Approved, ['status_source' => 'ai']);
        $image = FindingImage::create(['revision_id' => $theirs->current_revision_id, 'image_ref' => 'img1', 'storage_key' => 'images/y.png', 'mime' => 'image/png']);

        $this->actingAs($owner)->get("/reports/{$mine->id}/revisions/{$theirs->current_revision_id}")->assertNotFound();
        $this->actingAs($owner)->get("/revisions/{$mine->current_revision_id}/images/{$image->id}/original")->assertNotFound();
        $this->actingAs($owner)->get("/reports/{$mine->id}/compare?from={$theirs->current_revision_id}")->assertNotFound();
    }

    public function test_pentester_is_refused_on_every_admin_route(): void
    {
        $pentester = User::factory()->pentester()->create();
        $routes = $this->routes(fn (Route $r) => str_starts_with($r->uri(), 'admin/') || $r->uri() === 'admin');
        $this->assertGreaterThanOrEqual(20, count($routes), 'daftar route admin tidak terbaca');

        // ID 1 belum tentu ada: binding route berjalan sebelum middleware role, jadi 404 juga penolakan yang sah.
        foreach ($routes as $route) {
            $this->assertContains($this->hit($pentester, $route, [])->getStatusCode(), [403, 404], $route->uri().' harus ditolak untuk pentester');
        }
    }
}
