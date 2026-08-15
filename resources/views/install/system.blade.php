@extends('layouts.install', ['step' => 2])

@section('title', __('installer.system.title'))

@section('content')
<section class="form-card installer-card">
    <p class="eyebrow">{{ __('installer.step_of', ['current' => 2, 'total' => 6]) }}</p>
    <h1>{{ __('installer.system.title') }}</h1>
    <p>{{ __('installer.system.text') }}</p>

    <ul class="requirement-list">
        @foreach ($checks as $check)
            <li class="requirement requirement-{{ $check['status'] }}">
                <strong>
                    {{ __('installer.system.'.$check['status']) }} · {{ $check['label'] }}
                </strong>
                <span>{{ $check['message'] }}</span>
            </li>
        @endforeach
    </ul>

    @if ($has_errors)
        <p class="error-summary">{{ __('installer.system.blocked') }}</p>
    @else
        <form method="post" action="{{ route('install.system.accept') }}">
            @csrf
            <button class="button button-primary button-wide" type="submit">{{ __('installer.system.continue') }}</button>
        </form>
    @endif
</section>
@endsection
