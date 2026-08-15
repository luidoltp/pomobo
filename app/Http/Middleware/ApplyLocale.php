<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Services\LocaleRegistry;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class ApplyLocale
{
    public function __construct(private readonly LocaleRegistry $locales) {}

    /** @param Closure(Request): Response $next */
    public function handle(Request $request, Closure $next): Response
    {
        $systemLocale = $this->locales->resolve((string) config('pomobo.language', 'en'));
        $locale = $systemLocale;

        if (! config('installation.installed', false)) {
            $installerLocale = $request->session()->get('installer.locale');
            $locale = $this->locales->resolve(is_string($installerLocale) ? $installerLocale : null, $systemLocale);
        } else {
            $user = $request->user();
            if ($user instanceof User && $this->locales->supports($user->locale)) {
                $locale = (string) $user->locale;
            }
        }

        app()->setLocale($locale);

        return $next($request);
    }
}
