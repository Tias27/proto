<?php

namespace App\Http\Middleware;

use App\Services\Workflow\ReportWorkflow;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

// Halaman reviewer tidak tersedia (404) bila tahap reviewer dimatikan (config workflow.review_enabled).
class EnsureReviewEnabled
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless(ReportWorkflow::reviewEnabled(), 404);

        return $next($request);
    }
}
