@php($applicationName = (string) config('pomobo.application_name', 'Pomobo'))
@php($themeService = app(App\Services\ThemeService::class))
@php($activeTheme = $themeService->forUser(auth()->user()))
@php($assetVersion = rawurlencode((string) config('pomobo.version', 'development')))
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" data-locale="{{ app()->getLocale() }}" data-service-worker-url="{{ asset('service-worker.js') }}" data-theme="{{ $activeTheme['slug'] }}" style="{{ $themeService->inlineStyle($activeTheme['tokens']) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="color-scheme" content="light">
    <meta name="theme-color" content="{{ $activeTheme['tokens']['--color-primary'] }}">
    <meta name="application-name" content="{{ $applicationName }}">
    <meta name="apple-mobile-web-app-title" content="{{ $applicationName }}">
    <title>@yield('title', $applicationName) · {{ $applicationName }}</title>
    <link rel="stylesheet" href="{{ asset('css/pomobo.css') }}">
    <link rel="manifest" href="{{ route('manifest') }}?v={{ $assetVersion }}">
    <link rel="icon" href="{{ asset('favicon.ico') }}?v={{ $assetVersion }}" type="image/x-icon" sizes="48x48">
    <link rel="shortcut icon" href="{{ asset('favicon.ico') }}?v={{ $assetVersion }}" type="image/x-icon">
    <link rel="icon" href="{{ asset('pomobo-assets/icons/favicon-48.png') }}?v={{ $assetVersion }}" type="image/png" sizes="48x48">
    <link rel="apple-touch-icon" href="{{ asset('apple-touch-icon.png') }}?v={{ $assetVersion }}" sizes="180x180">
    <script src="{{ asset('js/pomobo.js') }}" defer></script>
</head>
<body>
    <a class="skip-link" href="#main">{{ __('ui.layout.skip') }}</a>
    <header class="site-header">
        <a class="brand" href="{{ auth()->check() ? route('dashboard') : route('login') }}" aria-label="{{ __('ui.layout.home', ['name' => $applicationName]) }}">
            <img src="{{ asset('images/pomobo-logo.png') }}" alt="Pomobo">
            <span class="sr-only">{{ $applicationName }}</span>
        </a>
        @auth
            <button class="menu-button" type="button" aria-label="{{ __('ui.layout.open_navigation') }}" aria-expanded="false" aria-controls="navigation-drawer" data-menu-button>
                <span aria-hidden="true"></span><span aria-hidden="true"></span><span aria-hidden="true"></span>
            </button>
        @else
            <a class="header-about-link" href="{{ route('about') }}">{{ __('ui.layout.about') }}</a>
        @endauth
    </header>

    @auth
        <div class="menu-overlay" data-menu-overlay hidden></div>
        <aside id="navigation-drawer" class="navigation-drawer" aria-label="{{ __('ui.layout.main_navigation') }}" data-menu-panel hidden>
            <div class="drawer-heading">
                <div><span class="eyebrow">{{ __('ui.layout.signed_in_as') }}</span><strong>{{ auth()->user()->display_name }}</strong></div>
                <button class="drawer-close" type="button" aria-label="{{ __('ui.layout.close_navigation') }}" data-menu-close>×</button>
            </div>
            <nav class="drawer-nav">
                <a href="{{ route('dashboard') }}">{{ __('ui.layout.dashboard') }}</a>
                <a href="{{ route('transactions.recent') }}">{{ __('iteration.recent.title') }}</a>
                @if (auth()->user()->is_admin)
                    <a href="{{ route('admin.accounts.index') }}">{{ __('ui.common.accounts') }}</a>
                    <a href="{{ route('admin.recurring.index') }}">{{ __('ui.layout.recurring') }}</a>
                    <a href="{{ route('admin.users.index') }}">{{ __('ui.common.users') }}</a>
                    <a href="{{ route('admin.api-tokens.index') }}">{{ __('ui.layout.api_tokens') }}</a>
                    <a href="{{ route('admin.settings.edit') }}">{{ __('ui.layout.settings') }}</a>
                    <a href="{{ route('admin.audit.index') }}">{{ __('ui.layout.audit') }}</a>
                @endif
                <a href="{{ route('profile.edit') }}">{{ __('ui.layout.profile') }}</a>
                <a href="{{ route('about') }}">{{ __('ui.layout.about') }}</a>
            </nav>
            <form class="drawer-logout" action="{{ route('logout') }}" method="post">
                @csrf
                <button class="button button-secondary button-wide" type="submit">{{ __('ui.auth.logout') }}</button>
            </form>
        </aside>
    @endauth

    <main id="main" class="container">
        @if (session('status'))
            <div class="notice" role="status">{{ session('status') }}</div>
        @endif
        @if ($errors->any())
            <div class="error-summary" role="alert" tabindex="-1">
                <strong>{{ __('ui.common.validation_heading') }}</strong>
                <ul>@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
            </div>
        @endif
        @yield('content')
    </main>
</body>
</html>
