<?php

namespace Tests\Support;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class CachedStatisticsJobPage
{
    public function handle(Request $request, Closure $next): Response
    {
        return response('CACHED_JOB', 200);
    }
}
