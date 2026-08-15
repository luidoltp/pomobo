@extends('layouts.install', ['step' => 5])

@section('title', __('installer.administrator.title'))

@section('content')
<section class="form-card installer-card">
    <p class="eyebrow">{{ __('installer.step_of', ['current' => 5, 'total' => 6]) }}</p>
    <h1>{{ __('installer.administrator.title') }}</h1>
    <p>{{ __('installer.administrator.text') }}</p>

    <form method="post" action="{{ route('install.install') }}">
        @csrf
        <div class="field"><label for="username">{{ __('ui.auth.username') }}</label><input id="username" name="username" type="text" maxlength="80" value="{{ old('username') }}" autocomplete="username" required></div>
        <div class="field"><label for="display_name">{{ __('ui.auth.display_name') }}</label><input id="display_name" name="display_name" type="text" maxlength="120" value="{{ old('display_name') }}" required></div>
        <div class="field"><label for="email">{{ __('ui.auth.email') }} <span class="optional">({{ __('ui.common.optional') }})</span></label><input id="email" name="email" type="email" maxlength="255" value="{{ old('email') }}"></div>
        <div class="field">
            <label for="password">{{ __('ui.auth.password') }}</label>
            <input id="password" name="password" type="password" minlength="8" autocomplete="new-password" required>
            <span class="meta">{{ __('installer.administrator.password_help') }}</span>
        </div>
        <div class="field"><label for="password_confirmation">{{ __('ui.auth.password_confirmation') }}</label><input id="password_confirmation" name="password_confirmation" type="password" minlength="8" autocomplete="new-password" required></div>
        <button class="button button-primary button-wide" type="submit">{{ __('installer.administrator.install') }}</button>
    </form>
</section>
@endsection
