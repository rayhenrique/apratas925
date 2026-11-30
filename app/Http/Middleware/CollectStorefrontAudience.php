<?php

namespace App\Http\Middleware;

use App\Services\StorefrontAudience;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class CollectStorefrontAudience
{
    public function handle(Request $request, Closure $next): Response
    {
        return $next($request);
    }

    public function terminate(Request $request, Response $response): void
    {
        app(StorefrontAudience::class)->pageView($request, $response);
    }
}
