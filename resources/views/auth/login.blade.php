@extends('layouts.app')

@section('title', __('ui.auth.login'))

@section('content')
<section class="auth-card" aria-labelledby="login-heading">
    <img class="login-logo" src="{{ asset('images/pomobo-logo.png') }}" alt="Pomobo">
    <p class="eyebrow">{{ config('pomobo.application_name') }}</p>
    <h1 id="login-heading">{{ __('ui.auth.login') }}</h1>
    <p>{{ __('ui.auth.intro', ['name' => config('pomobo.application_name')]) }}</p>
    <form action="{{ route('login.store') }}" method="post">
        @csrf
        <div class="field"><label for="username">{{ __('ui.auth.username') }}</label><input id="username" name="username" type="text" value="{{ old('username') }}" required autofocus autocomplete="username"></div>
        <div class="field"><label for="password">{{ __('ui.auth.password') }}</label><input id="password" name="password" type="password" required autocomplete="current-password"></div>
        <label class="check-row"><input name="remember" type="checkbox" value="1" @checked(old('remember'))><span>{{ __('ui.auth.remember') }}</span></label>
        <button class="button button-primary button-wide" type="submit">{{ __('ui.auth.login') }}</button>
    </form>
</section>
@endsection
