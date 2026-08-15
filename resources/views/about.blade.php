@extends('layouts.app')

@section('title', __('ui.about.title'))

@section('content')
<a class="back-link" href="{{ auth()->check() ? route('dashboard') : route('login') }}">← {{ __('ui.common.back') }}</a>
<section class="about-card">
    <img class="about-logo" src="{{ asset('images/pomobo-logo.png') }}" alt="Pomobo">
    <p class="eyebrow">{{ config('pomobo.application_name') }}</p>
    <h1>{{ __('ui.about.title') }}</h1>
    <p>{{ __('ui.about.description') }}</p>
    <dl class="detail-grid">
        <div><dt>{{ __('ui.about.version') }}</dt><dd data-testid="pomobo-version">{{ $version }}</dd></div>
        <div><dt>{{ __('ui.about.license') }}</dt><dd>MIT License</dd></div>
        <div class="detail-wide"><dt>{{ __('ui.about.project') }}</dt><dd><a href="{{ $repository }}" rel="external noreferrer">{{ __('ui.about.repository') }}</a></dd></div>
    </dl>
    <h2>{{ __('ui.about.transparency') }}</h2>
    <p>{{ __('ui.about.ai') }}</p>
    <p class="meta">{{ __('ui.about.review') }}</p>
</section>
@endsection
