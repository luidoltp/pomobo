@extends('layouts.app')
@section('title', __('ui.users.title'))
@section('content')
<a class="back-link" href="{{ route('dashboard') }}">← {{ __('ui.common.back_dashboard') }}</a>
<section class="page-heading">
    <div><p class="eyebrow">{{ __('ui.common.administration') }}</p><h1>{{ __('ui.users.title') }}</h1></div>
    <a class="button button-primary" href="{{ route('admin.users.create') }}">{{ __('ui.users.create') }}</a>
</section>
<div class="card-list">
    @foreach ($users as $user)
        <article class="card">
            <div><h2>{{ $user->display_name }}</h2><p><strong>{{ '@'.$user->username }}</strong></p>
                <p class="meta">{{ __('ui.common.'.($user->is_admin ? 'administrator' : 'user')) }} · {{ __('ui.common.'.($user->is_active ? 'active' : 'deactivated')) }}</p>
            </div>
            <a class="button button-secondary" href="{{ route('admin.users.edit', $user) }}">{{ __('ui.common.edit') }}</a>
        </article>
    @endforeach
</div>
{{ $users->links() }}
@endsection
