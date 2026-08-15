@extends('layouts.app')
@section('title', __('ui.accounts.create'))
@section('content')
<a class="back-link" href="{{ route('admin.accounts.index') }}">← {{ __('ui.accounts.back_management') }}</a>
<section class="page-heading"><div><p class="eyebrow">{{ __('ui.common.administration') }}</p><h1>{{ __('ui.accounts.create') }}</h1></div></section>
<form class="form-card" action="{{ route('admin.accounts.store') }}" method="post">
    @csrf
    @include('admin.accounts.form')
    <button class="button button-primary button-wide" type="submit">{{ __('ui.accounts.create') }}</button>
</form>
@endsection
