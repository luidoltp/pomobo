@extends('layouts.install', ['step' => 6])

@section('title', __('installer.complete.title'))

@section('content')
<section class="form-card installer-card">
    <p class="eyebrow">{{ __('installer.step_of', ['current' => 6, 'total' => 6]) }}</p>
    <h1>{{ __('installer.complete.heading') }}</h1>
    <p class="notice">{{ __('installer.complete.notice') }}</p>

    <h2>{{ __('installer.complete.cron_heading') }}</h2>
    <p>{{ __('installer.complete.cron_text') }}</p>
    <pre class="cron-command"><code>{{ $cron }}</code></pre>
    <p class="meta">{{ __('installer.complete.cron_help') }}</p>

    <a class="button button-primary button-wide" href="{{ route('dashboard') }}">{{ __('installer.complete.use') }}</a>
</section>
@endsection
