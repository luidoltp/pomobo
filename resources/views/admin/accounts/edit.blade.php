@extends('layouts.app')
@section('title', __('ui.accounts.edit'))
@section('content')
<x-back-link :fallback="route('admin.accounts.index')" :label="__('ui.accounts.back_management')" />
<p><a class="button button-secondary" href="{{ route('admin.accounts.csv', $account) }}">{{ __('ui.accounts.csv') }}</a></p>
<section class="page-heading"><div><p class="eyebrow">{{ __('ui.common.administration') }}</p><h1>{{ $account->name }}</h1></div></section>

<form class="form-card" action="{{ route('admin.accounts.update', $account) }}" method="post">
    @csrf @method('put')
    @include('admin.accounts.form')
    <button class="button button-primary button-wide" type="submit">{{ __('ui.accounts.save') }}</button>
</form>

<form class="form-card" action="{{ route('admin.accounts.permissions.update', $account) }}" method="post">
    @csrf @method('put')
    <h2>{{ __('ui.accounts.permissions') }}</h2>
    @foreach ($users as $user)
        @php($current = $account->permissions->firstWhere('user_id', $user->id)?->access ?? 'none')
        <div class="field">
            <label for="permission-{{ $user->id }}">{{ $user->display_name }}</label>
            <select id="permission-{{ $user->id }}" name="permissions[{{ $user->id }}]">
                <option value="none" @selected($current === 'none')>{{ __('ui.common.no_access') }}</option>
                <option value="read" @selected($current === 'read')>{{ __('ui.common.read') }}</option>
                <option value="write" @selected($current === 'write')>{{ __('ui.common.write') }}</option>
            </select>
        </div>
    @endforeach
    <button class="button button-primary button-wide" type="submit">{{ __('ui.accounts.save_permissions') }}</button>
</form>

@if (! $account->is_archived)
<form class="form-card" action="{{ route('admin.accounts.archive', $account) }}" method="post">
    @csrf
    <h2>{{ __('ui.accounts.archive') }}</h2>
    <p>{{ __('ui.accounts.archive_help') }}</p>
    <button class="button button-danger" type="submit">{{ __('ui.accounts.archive_action') }}</button>
</form>
@endif
@endsection
