<?php

namespace App\Http\Middleware;

use App\Services\SharedHostingUpdateService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class BlockDuringUpdate
{
    public function __construct(private readonly SharedHostingUpdateService $updates) {}

    /** @param Closure(Request): Response $next */
    public function handle(Request $request, Closure $next): Response
    {
        if ($this->updates->blocksApplication() && ! $request->is('admin/update*')) {
            return response()->view('errors.update-maintenance', [], 503)
                ->header('Retry-After', '60')
                ->header('Cache-Control', 'no-store');
        }

        return $next($request);
    }
}
