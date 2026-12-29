<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

// DESIGN 15.2: ID korelasi untuk log internal, ditampilkan ke pengguna sebagai kode referensi.
class AssignRequestId
{
    public function handle(Request $request, Closure $next): Response
    {
        $id = strtoupper(Str::random(10));
        Context::add('request_id', $id);

        $response = $next($request);
        $response->headers->set('X-Request-Id', $id);

        return $response;
    }
}
