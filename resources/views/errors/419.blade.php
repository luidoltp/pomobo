@extends('layouts.app')
@section('title', __('ui.errors.419_title'))
@section('content')
<section class="form-card"><h1>{{ __('ui.errors.419_title') }}</h1><p>{{ __('ui.errors.419_text') }}</p><a class="button button-primary" href="{{ url()->current() }}">{{ __('ui.errors.reload') }}</a></section>
@endsection
