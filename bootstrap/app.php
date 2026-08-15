<?php

use App\Http\Middleware\AddSecurityHeaders;
use App\Http\Middleware\ApplyLocale;
use App\Http\Middleware\ApplySettings;
use App\Http\Middleware\AuthenticateApiToken;
use App\Http\Middleware\AuthenticateFromDeviceToken;
use App\Http\Middleware\BlockDuringUpdate;
use App\Http\Middleware\EnsureInstallationState;
use App\Http\Middleware\EnsureUserIsAdministrator;
use App\Http\Middleware\RunOpportunisticScheduler;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Env;

$loadInstallerConfiguration = require __DIR__.'/installer.php';
$loadInstallerConfiguration(dirname(__DIR__));

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $trustedProxies = Env::get('TRUSTED_PROXIES');
        if (is_string($trustedProxies) && trim($trustedProxies) !== '') {
            $middleware->trustProxies(
                at: array_map('trim', explode(',', $trustedProxies)),
                headers: Request::HEADER_X_FORWARDED_FOR
                    | Request::HEADER_X_FORWARDED_HOST
                    | Request::HEADER_X_FORWARDED_PORT
                    | Request::HEADER_X_FORWARDED_PROTO
                    | Request::HEADER_X_FORWARDED_PREFIX,
            );
        }

        $middleware->prepend(EnsureInstallationState::class);
        $middleware->prepend(BlockDuringUpdate::class);
        $middleware->append(AddSecurityHeaders::class);
        $middleware->appendToGroup('web', AuthenticateFromDeviceToken::class);
        $middleware->appendToGroup('web', ApplyLocale::class);
        $middleware->append(ApplySettings::class);
        $middleware->append(RunOpportunisticScheduler::class);
        $middleware->appendToPriorityList(StartSession::class, AuthenticateFromDeviceToken::class);
        $middleware->appendToPriorityList(AuthenticateFromDeviceToken::class, ApplyLocale::class);
        $middleware->alias([
            'admin' => EnsureUserIsAdministrator::class,
            'api.token' => AuthenticateApiToken::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*'),
        );
    })->create();
