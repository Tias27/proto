<?php

use App\Http\Middleware\AssignRequestId;
use App\Http\Middleware\EnsureActiveUser;
use App\Http\Middleware\EnsureReviewEnabled;
use App\Http\Middleware\EnsureRole;
use App\Http\Middleware\RequireFreshPassword;
use App\Http\Middleware\SecurityHeaders;
use App\Services\Workflow\InvalidTransition;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Exceptions\PostTooLargeException;
use Illuminate\Http\Request;
use Illuminate\Session\TokenMismatchException;
use Illuminate\Support\Facades\Context;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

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
            'review.enabled' => EnsureReviewEnabled::class,
        ]);
        $middleware->redirectGuestsTo(fn () => route('login'));
        $middleware->redirectUsersTo(fn () => route('dashboard'));
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Data laporan tidak boleh tercetak di log (PRD 17.2).
        $exceptions->dontFlash(['current_password', 'password', 'password_confirmation']);

        // ERR-14: sesi berakhir saat mengirim form.
        // Laravel mengubah TokenMismatchException menjadi HttpException(419) sebelum callback render dijalankan,
        // sehingga yang ditangkap adalah HttpException dengan exception asal TokenMismatchException.
        $exceptions->render(function (HttpExceptionInterface $e, Request $request) {
            if (! $e->getPrevious() instanceof TokenMismatchException) {
                return null;
            }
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

        // DESIGN 11.4: konflik status menghasilkan 409.
        $exceptions->render(function (InvalidTransition $e, Request $request) {
            if ($request->expectsJson()) {
                return response()->json(['data' => null, 'error' => ['code' => 'CONFLICT', 'message' => $e->getMessage()]], 409);
            }

            return back()->with('error', $e->getMessage());
        });

        // DESIGN 11.1: format JSON error seragam. Pesan 5xx tidak pernah membawa detail teknis (ERR-13).
        $exceptions->render(function (HttpExceptionInterface $e, Request $request) {
            if (! $request->expectsJson()) {
                return null;
            }
            $status = $e->getStatusCode();
            $message = match (true) {
                $status === 404, $status === 403 && in_array($e->getMessage(), ['', 'This action is unauthorized.'], true) => 'Anda tidak memiliki akses ke halaman ini.',
                $status === 429 => 'Terlalu banyak permintaan. Coba lagi beberapa saat lagi.',
                $status >= 500 => 'Terjadi kesalahan. Silakan coba beberapa saat lagi.',
                default => $e->getMessage() ?: 'Permintaan tidak dapat diproses.',
            };

            $error = ['code' => 'HTTP_'.$status, 'message' => $message] + ($status >= 500 ? ['reference' => Context::get('request_id')] : []);

            return response()->json(['data' => null, 'error' => $error], $status, $e->getHeaders());
        });

        // DESIGN 11.1: validasi gagal pada permintaan JSON. Pesan per field di error.fields.
        $exceptions->render(function (ValidationException $e, Request $request) {
            if (! $request->expectsJson()) {
                return null;
            }

            return response()->json(['data' => null, 'error' => [
                'code' => 'VALIDATION', 'message' => 'Periksa kembali isian Anda.', 'fields' => $e->errors(),
            ]], $e->status);
        });

        // DESIGN 11.1: belum login atau sesi berakhir pada permintaan JSON.
        $exceptions->render(function (AuthenticationException $e, Request $request) {
            if (! $request->expectsJson()) {
                return null;
            }

            return response()->json(['data' => null, 'error' => [
                'code' => 'HTTP_401', 'message' => 'Sesi Anda telah berakhir. Silakan login kembali.',
            ]], 401);
        });

        // ERR-13, DESIGN 11.1: error tak terduga pada permintaan JSON memakai format seragam dengan kode referensi, tanpa
        // detail teknis. Exception tetap dilaporkan ke log. Saat APP_DEBUG=true detail bawaan Laravel dipakai untuk pengembang.
        $exceptions->render(function (Throwable $e, Request $request) {
            if (! $request->expectsJson() || config('app.debug') || $e instanceof HttpExceptionInterface
                || $e instanceof ValidationException || $e instanceof AuthenticationException || $e instanceof HttpResponseException) {
                return null;
            }

            return response()->json(['data' => null, 'error' => [
                'code' => 'HTTP_500', 'message' => 'Terjadi kesalahan. Silakan coba beberapa saat lagi.', 'reference' => Context::get('request_id'),
            ]], 500);
        });
    })->create();
