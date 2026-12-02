<?php

namespace App\Http\Middleware;

use App\Models\Job;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

class CountJobPageOpen
{
    public function handle(Request $request, Closure $next): Response
    {
        // Keep this outer middleware around any future Laravel route response cache.
        $response = $next($request);
        if (! $request->isMethod('GET') || ! $request->routeIs('jobs.show') || $response->getStatusCode() !== 200 || $request->user() !== null) {
            return $response;
        }
        $agent = strtolower(trim((string) $request->userAgent()));
        foreach (config('statistics.excluded_exact_user_agents', []) as $excluded) {
            if (is_string($excluded) && $agent === strtolower($excluded)) {
                return $response;
            }
        }
        foreach (config('statistics.excluded_user_agent_prefixes', []) as $excluded) {
            if (is_string($excluded) && $excluded !== '' && str_starts_with($agent, strtolower($excluded))) {
                return $response;
            }
        }
        foreach (config('statistics.excluded_user_agents', []) as $excluded) {
            if (is_string($excluded) && $excluded !== '' && str_contains($agent, strtolower($excluded))) {
                return $response;
            }
        }
        $id = $request->route('id');
        if (! is_string($id) || filter_var($id, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) === false) {
            return $response;
        }
        try {
            $eligible = Job::publiclyVisible()->whereKey($id)->select('jobs.id')
                ->selectRaw('?::date, 1', [CarbonImmutable::now('Asia/Ho_Chi_Minh')->toDateString()]);
            DB::statement('INSERT INTO job_page_opens (job_id, viewed_on, total) '.$eligible->toSql()
                .' ON CONFLICT (job_id, viewed_on) DO UPDATE SET total = job_page_opens.total + 1', $eligible->getBindings());
        } catch (Throwable) {
            // Analytics must not take down applications; no IP/UA/URL/exception body in logs.
            Log::warning('job_page_open_failed', ['code' => 'counter_unavailable']);
        }

        return $response;
    }
}
