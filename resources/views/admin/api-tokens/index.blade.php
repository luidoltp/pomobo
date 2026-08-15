@extends('layouts.app')
@section('title', __('ui.tokens.title'))
@section('content')
<a class="back-link" href="{{ route('dashboard') }}">← {{ __('ui.common.back_dashboard') }}</a>
<section class="page-heading"><div><p class="eyebrow">{{ __('ui.common.administration') }}</p><h1>{{ __('ui.tokens.title') }}</h1></div></section>
@if(session('plain_api_token'))<div class="notice"><strong>{{ __('ui.tokens.copy_now') }}</strong><code data-testid="plain-api-token">{{ session('plain_api_token') }}</code></div>@endif
<form class="form-card" action="{{ route('admin.api-tokens.store') }}" method="post">@csrf
<div class="field"><label for="name">{{ __('ui.common.name') }}</label><input id="name" name="name" required></div>
<h2>{{ __('ui.tokens.permissions') }}</h2>
@foreach($accounts as $account)<div class="field"><label for="api-permission-{{ $account->id }}">{{ $account->name }}</label><select id="api-permission-{{ $account->id }}" name="permissions[{{ $account->id }}]"><option value="none">{{ __('ui.common.no_access') }}</option><option value="read">{{ __('ui.common.read') }}</option><option value="write">{{ __('ui.common.write') }}</option></select></div>@endforeach
<button class="button button-primary button-wide">{{ __('ui.tokens.create') }}</button></form>
<div class="card-list">@foreach($tokens as $token)<article class="card"><div><h2>{{ $token->name }}</h2><p><code>{{ $token->prefix }}...</code> {{ $token->revoked_at ? __('ui.tokens.revoked') : __('ui.tokens.active') }}</p></div>@if(!$token->revoked_at)<form action="{{ route('admin.api-tokens.revoke', $token) }}" method="post">@csrf<button class="button button-danger">{{ __('ui.tokens.revoke') }}</button></form>@endif</article>@endforeach</div>
@endsection
