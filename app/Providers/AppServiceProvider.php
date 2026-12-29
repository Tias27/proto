<?php

namespace App\Providers;

use App\Listeners\RecordAuthEvents;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        Model::shouldBeStrict(! $this->app->isProduction());

        Event::subscribe(RecordAuthEvents::class);

        Password::defaults(fn () => Password::min(10)->letters()->mixedCase()->numbers());

        // DESIGN 11.1: route unggah memakai throttle.
        RateLimiter::for('uploads', fn (Request $request) => Limit::perMinute(10)->by($request->user()?->id ?: $request->ip()));
        RateLimiter::for('polling', fn (Request $request) => Limit::perMinute(60)->by($request->user()?->id ?: $request->ip()));

        // PRD 17.2: waktu disimpan UTC, ditampilkan dalam zona waktu tampilan.
        Blade::directive('dt', fn (string $expr) => "<?php echo e(\\App\\Support\\Display::datetime($expr)); ?>");
    }
}
