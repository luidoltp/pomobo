<?php

namespace App\Http\Middleware;

use App\Support\InstallationManager;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureInstallationState
{
    public function __construct(private readonly InstallationManager $installation) {}

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $installerRequest = $request->is('install') || $request->is('install/*');
        $publicPwaRequest = $request->is('manifest.webmanifest') || $request->is('offline');

        if ($this->installation->isInstalled()) {
            if ($installerRequest && ! $request->is('install/complete')) {
                abort(404);
            }

            return $next($request);
        }

        if ($installerRequest || $publicPwaRequest) {
            return $next($request);
        }

        if ($request->is('api/*') || $request->expectsJson()) {
            return new JsonResponse([
                'error' => [
                    'code' => 'installation_required',
                    'message' => 'Pomobo must be installed first.',
                ],
            ], 503);
        }

        /** @var RedirectResponse */
        return redirect()->route('install.language');
    }
}
