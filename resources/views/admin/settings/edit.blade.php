@extends('layouts.app')
@section('title', __('ui.settings.title'))
@section('content')
<a class="back-link" href="{{ route('dashboard') }}">← {{ __('ui.common.back_dashboard') }}</a>
<section class="page-heading"><div><p class="eyebrow">{{ __('ui.common.administration') }}</p><h1>{{ __('ui.settings.title') }}</h1></div></section>

<form class="form-card" action="{{ route('admin.settings.update') }}" method="post">
    @csrf @method('put')
    <h2>{{ __('ui.settings.general') }}</h2>
    @foreach(['application_name','timezone','persistent_login_days','transactions_per_page'] as $key)
        <div class="field"><label for="{{ $key }}">{{ __('ui.settings.'.$key) }}</label><input id="{{ $key }}" name="{{ $key }}" value="{{ old($key, $settings[$key] ?? '') }}" required></div>
    @endforeach
    <div class="field"><label for="default_currency">{{ __('ui.settings.default_currency') }}</label><select id="default_currency" name="default_currency"><option value="EUR" @selected(old('default_currency', $settings['default_currency'] ?? 'EUR') === 'EUR')>EUR</option></select></div>
    <div class="field"><label for="language">{{ __('ui.common.language') }}</label><select id="language" name="language">@foreach($locales as $code => $label)<option value="{{ $code }}" @selected(old('language', $settings['language'] ?? 'en') === $code)>{{ $label }}</option>@endforeach</select></div>
    <button class="button button-primary button-wide">{{ __('ui.common.save') }}</button>
</form>

<section class="form-card inline-form-card" aria-labelledby="color-profiles-heading">
    <div class="section-heading"><div><h2 id="color-profiles-heading">{{ __('ui.themes.title') }}</h2><p>{{ __('ui.themes.help') }}</p></div><a class="button button-primary" href="{{ route('admin.color-profiles.create') }}">{{ __('ui.themes.new') }}</a></div>
    <div class="profile-admin-list">
        @foreach($colorProfiles as $profile)
            <article class="profile-admin-row" data-testid="color-profile">
                <span class="theme-swatches" aria-hidden="true"><i style="background: {{ $profile->primary_color }}"></i><i style="background: {{ $profile->background_color }}"></i><i style="background: {{ $profile->accent_color }}"></i></span>
                <div><h3>{{ $profile->name }}</h3><p class="meta">{{ trans_choice('ui.themes.user_count', $profile->users_count, ['count' => $profile->users_count]) }} @if($profile->is_system) · {{ __('ui.themes.protected') }} @endif</p></div>
                <div class="profile-actions">
                    @if(!$profile->is_system)<a class="button button-secondary" href="{{ route('admin.color-profiles.edit', $profile) }}">{{ __('ui.common.edit') }}</a>@endif
                    <form action="{{ route('admin.color-profiles.duplicate', $profile) }}" method="post">@csrf<button class="button button-secondary">{{ __('ui.common.duplicate') }}</button></form>
                    @if(!$profile->is_system)<form action="{{ route('admin.color-profiles.destroy', $profile) }}" method="post">@csrf @method('delete')<button class="button button-danger" aria-label="{{ __('ui.themes.delete_named', ['name' => $profile->name]) }}">{{ __('ui.common.delete') }}</button></form>@endif
                </div>
            </article>
        @endforeach
    </div>
</section>

<section class="form-card" aria-labelledby="cron-heading">
    <h2 id="cron-heading">{{ __('ui.settings.cron_heading') }}</h2><p>{{ __('ui.settings.cron_help') }}</p>
    <div class="field"><label for="web-cron-url">{{ __('ui.settings.cron_url') }}</label><input id="web-cron-url" value="{{ $webCronUrl }}" readonly></div>
    <button class="button" type="button" data-copy-target="web-cron-url">{{ __('ui.settings.copy_url') }}</button>
    <p class="meta">{{ __('ui.settings.cron_secret_help') }}</p>
    <form action="{{ route('admin.settings.web-cron-key') }}" method="post">@csrf<button class="button" type="submit">{{ __('ui.settings.regenerate_secret') }}</button></form>
    <details><summary>{{ __('ui.settings.server_alternative') }}</summary><p><code>* * * * * cd /path/to/pomobo &amp;&amp; php artisan schedule:run &gt;&gt; /dev/null 2&gt;&amp;1</code></p></details>
</section>

<section class="form-card" aria-labelledby="update-heading">
    <h2 id="update-heading">{{ __('ui.update.title') }}</h2><p>{{ __('ui.update.settings_help') }}</p>
    <a class="button button-primary" href="{{ route('admin.update.show') }}">{{ __('ui.update.open') }}</a>
</section>

<section class="form-card" aria-labelledby="backup-heading">
    <h2 id="backup-heading">{{ __('ui.settings.backup_heading') }}</h2><p>{{ __('ui.settings.backup_help') }}</p>
    <form action="{{ route('admin.backup') }}" method="post">@csrf<button class="button button-primary" type="submit">{{ __('ui.settings.backup_download') }}</button></form>
</section>

<section class="form-card danger-zone" aria-labelledby="transactions-reset-heading">
    <h2 id="transactions-reset-heading">{{ __('ui.settings.reset_transactions') }}</h2><p>{{ __('ui.settings.reset_transactions_help') }}</p>
    <form action="{{ route('admin.reset.transactions') }}" method="post">@csrf
        <div class="field"><label for="transactions-current-password">{{ __('ui.auth.current_password') }}</label><input id="transactions-current-password" name="current_password" type="password" autocomplete="current-password" required></div>
        <div class="field"><label for="transactions-confirmation">{{ __('ui.settings.reset_transactions_confirm') }}</label><input id="transactions-confirmation" name="confirmation" required></div>
        <button class="button button-danger" type="submit">{{ __('ui.settings.reset_transactions_action') }}</button>
    </form>
</section>

<section class="form-card danger-zone" aria-labelledby="factory-reset-heading">
    <h2 id="factory-reset-heading">{{ __('ui.settings.factory_reset') }}</h2>
    @if($factoryResetAvailable)
        <p>{{ __('ui.settings.factory_help') }}</p>
        <form action="{{ route('admin.reset.factory') }}" method="post">@csrf
            <div class="field"><label for="factory-current-password">{{ __('ui.auth.current_password') }}</label><input id="factory-current-password" name="current_password" type="password" autocomplete="current-password" required></div>
            <div class="field"><label for="factory-confirmation">{{ __('ui.settings.factory_confirm') }}</label><input id="factory-confirmation" name="confirmation" required></div>
            <button class="button button-danger" type="submit">{{ __('ui.settings.factory_action') }}</button>
        </form>
    @else
        <p>{{ __('ui.settings.factory_unavailable') }}</p>
    @endif
</section>
@endsection
