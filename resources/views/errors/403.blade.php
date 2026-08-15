@extends('layouts.app')
@section('title', __('ui.errors.403_title'))
@section('content')
@php($detail = ($exception?->getMessage() ?? '') === __('errors.transaction_locked')
    ? __('errors.transaction_locked')
    : __('ui.errors.403_text'))
<section class="form-card"><h1>{{ __('ui.errors.403_title') }}</h1><p>{{ $detail }}</p><a class="button button-primary" href="{{ url('/') }}">{{ __('ui.errors.back') }}</a></section>
@endsection
