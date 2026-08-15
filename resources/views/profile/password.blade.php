@extends('layouts.app')

@section('title', __('ui.profile.change_password'))

@section('content')
<a class="back-link" href="{{ route('profile.edit') }}">← {{ __('ui.profile.title') }}</a>
<section class="form-card inline-form-card">
    <h1>{{ __('ui.profile.change_password') }}</h1>
    <p>{{ __('ui.profile.password_help') }}</p>
    <form action="{{ route('profile.password.update') }}" method="post">
        @csrf @method('PUT')
        <div class="field"><label for="current_password">{{ __('ui.auth.current_password') }}</label><input id="current_password" name="current_password" type="password" required autocomplete="current-password"></div>
        <div class="field"><label for="password">{{ __('ui.auth.new_password') }}</label><input id="password" name="password" type="password" required minlength="8" autocomplete="new-password"></div>
        <div class="field"><label for="password_confirmation">{{ __('ui.auth.new_password_confirmation') }}</label><input id="password_confirmation" name="password_confirmation" type="password" required minlength="8" autocomplete="new-password"></div>
        <button class="button button-primary" type="submit">{{ __('ui.profile.save_password') }}</button>
    </form>
</section>
@endsection
