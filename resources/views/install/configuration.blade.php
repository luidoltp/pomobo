@extends('layouts.install', ['step' => 3])

@section('title', __('installer.configuration.title'))

@section('content')
<section class="form-card installer-card">
    <p class="eyebrow">{{ __('installer.step_of', ['current' => 3, 'total' => 6]) }}</p>
    <h1>{{ __('installer.configuration.title') }}</h1>
    <p>{{ __('installer.configuration.text') }}</p>

    <form method="post" action="{{ route('install.configuration.store') }}">
        @csrf
        <div class="field">
            <label for="app_name">{{ __('installer.configuration.app_name') }}</label>
            <input id="app_name" name="app_name" type="text" maxlength="80"
                value="{{ old('app_name', $configuration['app_name']) }}" required>
        </div>
        <div class="field">
            <label for="timezone">{{ __('installer.configuration.timezone') }}</label>
            <select id="timezone" name="timezone" required>
                @foreach ($timezones as $timezone)
                    <option value="{{ $timezone }}" @selected(old('timezone', $configuration['timezone']) === $timezone)>
                        {{ $timezone }}
                    </option>
                @endforeach
            </select>
        </div>
        <div class="field">
            <label for="currency">{{ __('installer.configuration.currency') }}</label>
            <select id="currency" name="currency" required>
                <option value="EUR" selected>EUR</option>
            </select>
        </div>
        <button class="button button-primary button-wide" type="submit">{{ __('installer.configuration.continue') }}</button>
    </form>
</section>
@endsection
