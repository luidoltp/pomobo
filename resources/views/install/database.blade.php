@extends('layouts.install', ['step' => 4])

@section('title', __('installer.database.title'))

@section('content')
<section class="form-card installer-card">
    <p class="eyebrow">{{ __('installer.step_of', ['current' => 4, 'total' => 6]) }}</p>
    <h1>{{ __('installer.database.title') }}</h1>
    <p>{{ __('installer.database.text') }}</p>

    <form method="post" action="{{ route('install.database.store') }}">
        @csrf
        <fieldset class="installer-fieldset">
            <legend>{{ __('installer.database.type') }}</legend>
            <label class="check-row">
                <input name="driver" type="radio" value="sqlite" @checked(old('driver', 'sqlite') === 'sqlite')>
                <span><strong>{{ __('installer.database.sqlite') }}</strong><br><span class="meta">{{ $sqlitePath }}</span></span>
            </label>
            <label class="check-row">
                <input name="driver" type="radio" value="mariadb" @checked(old('driver') === 'mariadb')>
                <span><strong>MariaDB/MySQL</strong><br><span class="meta">{{ __('installer.database.mariadb_help') }}</span></span>
            </label>
        </fieldset>

        <div class="installer-database-fields">
            <h2>{{ __('installer.database.credentials') }}</h2>
            <p class="meta">{{ __('installer.database.credentials_help') }}</p>
            @foreach(['host', 'port', 'database', 'username', 'password'] as $field)
                <div class="field">
                    <label for="{{ $field }}">{{ __('installer.database.'.$field) }}</label>
                    <input id="{{ $field }}" name="{{ $field }}"
                        type="{{ $field === 'password' ? 'password' : ($field === 'port' ? 'number' : 'text') }}"
                        @if($field === 'host') maxlength="255" value="{{ old('host', '127.0.0.1') }}"
                        @elseif($field === 'port') min="1" max="65535" value="{{ old('port', '3306') }}"
                        @elseif($field === 'database') maxlength="64" value="{{ old('database') }}"
                        @elseif($field === 'username') maxlength="128" value="{{ old('username') }}"
                        @else maxlength="512" autocomplete="new-password"
                        @endif>
                </div>
            @endforeach
        </div>

        <button class="button button-primary button-wide" type="submit">{{ __('installer.database.continue') }}</button>
    </form>
</section>
@endsection
