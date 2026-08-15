@extends('layouts.app')
@section('title', __('ui.errors.500_title'))
@section('content')
<section class="form-card"><h1>{{ __('ui.errors.500_title') }}</h1><p>{{ __('ui.errors.500_text') }}</p><a class="button button-primary" href="{{ url('/') }}">{{ __('ui.errors.back') }}</a></section>
@endsection
