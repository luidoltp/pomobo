@extends('layouts.app')
@section('title', __('ui.accounts.title'))
@section('content')
<a class="back-link" href="{{ route('dashboard') }}">← {{ __('ui.common.back_dashboard') }}</a>
<section class="page-heading">
    <div><p class="eyebrow">{{ __('ui.common.administration') }}</p><h1>{{ __('ui.accounts.title') }}</h1></div>
    <a class="button button-primary" href="{{ route('admin.accounts.create') }}">{{ __('ui.accounts.create') }}</a>
</section>
<div class="card-list">
@forelse ($accounts as $account)
    <article class="card">
        <div><h2>{{ $account->name }}</h2><p>{{ $account->currency }}{{ $account->is_archived ? ' · '.__('ui.common.archived') : '' }}</p></div>
        <a class="button button-secondary" href="{{ route('admin.accounts.edit', $account) }}">{{ __('ui.common.edit') }}</a>
    </article>
@empty
    <div class="empty-state">{{ __('ui.accounts.none') }}</div>
@endforelse
</div>
@endsection
