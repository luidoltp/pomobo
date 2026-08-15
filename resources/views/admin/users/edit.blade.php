@extends('layouts.app')
@section('title', __('ui.users.edit'))
@section('content')
<a class="back-link" href="{{ route('admin.users.index') }}">← {{ __('ui.users.back') }}</a>
<section class="form-card">
    <h1>{{ __('ui.users.edit') }}</h1>
    @include('admin.users.form', ['action' => route('admin.users.update', $managedUser), 'method' => 'PUT', 'managedUser' => $managedUser, 'submitLabel' => __('ui.users.save')])
    <hr>
    <h2>{{ __('ui.users.devices') }}</h2>
    <p>{{ __('ui.users.devices_help') }}</p>
    <form action="{{ route('admin.users.revoke-devices', $managedUser) }}" method="post">
        @csrf
        <button class="button button-danger" type="submit">{{ __('ui.users.revoke_devices') }}</button>
    </form>
</section>
@endsection
