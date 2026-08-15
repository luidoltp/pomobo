@extends('layouts.install', ['step' => 1])

@section('title', __('installer.language.title'))

@section('content')
<section class="form-card installer-card">
    <p class="eyebrow">{{ __('installer.step_of', ['current' => 1, 'total' => 6]) }}</p>
    <h1>{{ __('installer.language.title') }}</h1>
    <p>{{ __('installer.language.text') }}</p>

    <form method="post" action="{{ route('install.language.store') }}">
        @csrf
        <div class="field">
            <label for="locale">{{ __('installer.language.label') }}</label>
            <select id="locale" name="locale" required autofocus>
                @foreach($locales as $code => $label)
                    <option value="{{ $code }}" @selected(old('locale', $selectedLocale) === $code)>{{ $label }}</option>
                @endforeach
            </select>
        </div>
        <button class="button button-primary button-wide" type="submit">{{ __('installer.language.continue') }}</button>
    </form>
</section>
@endsection
