<?php

use App\Http\Middleware\AssignRequestId;
use App\Http\Middleware\EnsureActiveUser;
use App\Http\Middleware\EnsureRole;
use App\Http\Middleware\RequireFreshPassword;
use App\Http\Middleware\SecurityHeaders;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Exceptions\PostTooLargeException;
use Illuminate\Http\Request;
use Illuminate\Session\TokenMismatchException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->prepend(AssignRequestId::class);
        $middleware->web(append: [SecurityHeaders::class]);
        $middleware->alias([
            'role' => EnsureRole::class,
            'active' => EnsureActiveUser::class,
            'password.fresh' => RequireFreshPassword::class,
        ]);
        $middleware->redirectGuestsTo(fn () => route('login'));
        $middleware->redirectUsersTo(fn () => route('dashboard'));
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Data laporan tidak boleh tercetak di log (PRD 17.2).
        $exceptions->dontFlash(['current_password', 'password', 'password_confirmation']);

        // ERR-14: sesi berakhir saat mengirim form.
        $exceptions->render(function (TokenMismatchException $e, Request $request) {
            if ($request->expectsJson()) {
                return response()->json(['data' => null, 'error' => [
                    'code' => 'ERR-14', 'message' => 'Sesi Anda telah berakhir. Silakan login kembali.',
                ]], 419);
            }

            return redirect()->guest(route('login'))
                ->with('status', 'Sesi Anda telah berakhir. Silakan login kembali.');
        });

        // SEC-04: ukuran body melebihi batas server.
        $exceptions->render(function (PostTooLargeException $e, Request $request) {
            $message = 'Ukuran file melebihi batas yang diizinkan.';
            if ($request->expectsJson()) {
                return response()->json(['data' => null, 'error' => ['code' => 'SEC-04', 'message' => $message]], 413);
            }

            return back()->withErrors(['file' => $message]);
        });
    })->create();
