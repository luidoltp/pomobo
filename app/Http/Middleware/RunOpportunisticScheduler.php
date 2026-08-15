<?php

namespace App\Http\Middleware;

use App\Services\OpportunisticScheduler;
use App\Support\E2eTestClock;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RunOpportunisticScheduler
{
    public function __construct(private readonly OpportunisticScheduler $scheduler) {}

    /** @param Closure(Request): Response $next */
    public function handle(Request $request, Closure $next): Response
    {
        return $next($request);
    }

    public function terminate(Request $request, Response $response): void
    {
        if (
            config('installation.installed', false)
            && ! E2eTestClock::isConfigured()
            && ! $request->is('install/*')
            && ! $request->is('internal/web-cron')
        ) {
            $this->scheduler->runIfDue();
        }
    }
}
