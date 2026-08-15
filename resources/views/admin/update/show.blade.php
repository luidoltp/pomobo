@extends('layouts.app')
@section('title', __('ui.update.title'))
@section('content')
<a class="back-link" href="{{ route('admin.settings.edit') }}">← {{ __('ui.themes.back') }}</a>
<section class="page-heading"><div><p class="eyebrow">{{ __('ui.common.administration') }}</p><h1>{{ __('ui.update.title') }}</h1></div></section>
@if(session('update_backup'))<div class="status-message">{{ session('update_backup') }}</div>@endif

<section class="form-card">
    <dl class="detail-list">
        <div><dt>{{ __('ui.update.installed') }}</dt><dd data-testid="installed-version">{{ config('pomobo.version') }}</dd></div>
        @if($pending)<div><dt>{{ __('ui.update.package') }}</dt><dd data-testid="package-version">{{ $pending['version'] }}</dd></div>@endif
        <div><dt>{{ __('ui.update.availability') }}</dt><dd>{{ $available ? __('ui.update.available') : __('ui.update.unavailable') }}</dd></div>
    </dl>

    @if($pending || session('pomobo.update_backup'))
        <p><a class="button button-secondary" href="{{ route('admin.update.backup') }}">{{ __('ui.update.download_backup') }}</a></p>
    @endif

    @if($pending)
        @if($pending['phase'] === 'staged')
            <p>{{ __('ui.update.deploy_warning') }}</p>
            <form action="{{ route('admin.update.deploy') }}" method="post">@csrf<button class="button button-danger" type="submit">{{ __('ui.update.deploy') }}</button></form>
        @elseif($pending['phase'] === 'deployed')
            <form action="{{ route('admin.update.finalize') }}" method="post">@csrf<button class="button button-primary" type="submit">{{ __('ui.update.finalize') }}</button></form>
        @else
            <p class="error-message">{{ __('ui.update.failed') }}</p>
        @endif
    @else
        <p>{{ __('ui.update.limits', ['upload' => $uploadLimit, 'post' => $postLimit]) }}</p>
        <p class="meta">{{ __('ui.update.trust_warning') }}</p>
        @if($available)
            <form action="{{ route('admin.update.store') }}" method="post" enctype="multipart/form-data">
                @csrf
                <div class="field"><label for="package">{{ __('ui.update.upload') }}</label><input id="package" name="package" type="file" accept=".zip,application/zip" required></div>
                <button class="button button-primary" type="submit">{{ __('ui.update.action') }}</button>
            </form>
            <details>
                <summary>{{ __('ui.update.manual_finalize_heading') }}</summary>
                <p>{{ __('ui.update.manual_finalize_help') }}</p>
                <form action="{{ route('admin.update.manual-finalize') }}" method="post">@csrf<button class="button button-secondary" type="submit">{{ __('ui.update.manual_finalize') }}</button></form>
            </details>
        @endif
    @endif
    <p>{{ __('ui.update.manual_docs') }}</p>
    <p class="meta">{{ __('ui.update.fallback') }}</p>
</section>
@endsection
