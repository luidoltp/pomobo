@extends('layouts.app')

@section('title', __('ui.profile.title'))

@section('content')
<a class="back-link" href="{{ route('dashboard') }}">← {{ __('ui.common.back_dashboard') }}</a>
<section class="page-heading"><div><p class="eyebrow">{{ __('ui.common.personal') }}</p><h1>{{ __('ui.profile.title') }}</h1></div></section>
<section class="form-card inline-form-card">
    <h2>{{ __('ui.profile.language_heading') }}</h2>
    <p>{{ __('ui.profile.language_help') }}</p>
    <form action="{{ route('profile.locale.update') }}" method="post">
        @csrf @method('put')
        <div class="field">
            <label for="locale">{{ __('ui.common.language') }}</label>
            <select id="locale" name="locale">
                @foreach($locales as $code => $label)<option value="{{ $code }}" @selected(old('locale', auth()->user()->locale ?? config('pomobo.language')) === $code)>{{ $label }}</option>@endforeach
            </select>
        </div>
        <button class="button button-primary" type="submit">{{ __('ui.profile.save_language') }}</button>
    </form>
</section>
<section class="form-card inline-form-card">
    <h2>{{ __('ui.profile.design') }}</h2>
    <p>{{ __('ui.profile.design_help') }}</p>
    <form action="{{ route('profile.theme.update') }}" method="post">
        @csrf @method('put')
        <fieldset class="theme-picker">
            <legend>{{ __('ui.profile.choose_profile') }}</legend>
            @foreach($themes as $profile)
                <label class="theme-option">
                    <input type="radio" name="color_profile_id" value="{{ $profile->id }}" @checked(auth()->user()->color_profile_id === $profile->id)>
                    <span class="theme-swatches" aria-hidden="true"><i style="background: {{ $profile->primary_color }}"></i><i style="background: {{ $profile->background_color }}"></i><i style="background: {{ $profile->accent_color }}"></i></span>
                    <strong>{{ $profile->name }}</strong>
                </label>
            @endforeach
        </fieldset>
        <button class="button button-primary" type="submit">{{ __('ui.profile.save_design') }}</button>
    </form>
</section>
<section class="section-card">
    <h2>{{ __('ui.profile.account_order') }}</h2>
    <p>{{ __('ui.profile.account_order_help') }}</p>
    @if($orderedAccounts->isEmpty())
        <p class="meta">{{ __('ui.profile.no_accounts') }}</p>
    @else
        <form action="{{ route('profile.account-order.update') }}" method="post" data-account-order-form>
            @csrf @method('put')
            <ol class="account-order-list" data-account-order-list>
                @foreach($orderedAccounts as $account)
                    <li draggable="true" data-order-item><span class="drag-handle" aria-hidden="true">⠿</span><strong>{{ $account->name }}</strong><input type="hidden" name="account_ids[]" value="{{ $account->id }}"><span class="order-actions"><button type="button" aria-label="{{ __('ui.profile.move_up', ['account' => $account->name]) }}" data-move-up>↑</button><button type="button" aria-label="{{ __('ui.profile.move_down', ['account' => $account->name]) }}" data-move-down>↓</button></span></li>
                @endforeach
            </ol>
            <button class="button button-primary" type="submit">{{ __('ui.profile.save_order') }}</button>
        </form>
    @endif
</section>
<section class="section-card">
    <h2>{{ __('ui.profile.security') }}</h2>
    <p>{{ __('ui.profile.security_help') }}</p>
    <a class="button button-secondary" href="{{ route('profile.password.edit') }}">{{ __('ui.profile.change_password') }}</a>
</section>
@endsection
