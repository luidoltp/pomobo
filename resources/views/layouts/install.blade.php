@php($assetVersion = rawurlencode((string) config('pomobo.version', 'development')))
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="color-scheme" content="light">
    <meta name="theme-color" content="#176b43">
    <title>@yield('title') · {{ __('installer.title') }}</title>
    <link rel="stylesheet" href="{{ asset('css/pomobo.css') }}">
    <link rel="manifest" href="{{ route('manifest') }}?v={{ $assetVersion }}">
    <link rel="icon" href="{{ asset('favicon.ico') }}?v={{ $assetVersion }}" type="image/x-icon" sizes="48x48">
    <link rel="shortcut icon" href="{{ asset('favicon.ico') }}?v={{ $assetVersion }}" type="image/x-icon">
    <link rel="icon" href="{{ asset('pomobo-assets/icons/favicon-48.png') }}?v={{ $assetVersion }}" type="image/png" sizes="48x48">
    <link rel="apple-touch-icon" href="{{ asset('apple-touch-icon.png') }}?v={{ $assetVersion }}" sizes="180x180">
</head>
<body data-theme="pomobo-turquoise">
    <a class="skip-link" href="#main">{{ __('ui.layout.skip') }}</a>
    <header class="site-header">
        <span class="brand"><img src="{{ asset('images/pomobo-logo.png') }}" alt="Pomobo"><span class="sr-only">Pomobo</span></span>
        <span class="meta">{{ __('installer.secure_installation') }}</span>
    </header>

    <main id="main" class="container installer-container">
        <ol class="installer-steps" aria-label="{{ __('installer.progress') }}">
            @foreach (['language', 'system', 'configuration', 'database', 'administrator', 'complete'] as $number => $key)
                <li @class(['is-current' => ($step ?? 1) === $number + 1])>
                    <span>{{ $number + 1 }}</span> {{ __('installer.steps.'.$key) }}
                </li>
            @endforeach
        </ol>

        @if ($errors->any())
            <div class="error-summary" role="alert" tabindex="-1">
                <strong>{{ __('installer.errors_heading') }}</strong>
                <ul>
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        @yield('content')
    </main>
</body>
</html>
