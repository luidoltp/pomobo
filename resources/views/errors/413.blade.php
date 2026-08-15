@extends('layouts.app')
@section('title', __('ui.errors.413_title'))
@section('content')
<section class="form-card"><h1>{{ __('ui.errors.413_title') }}</h1><p>{{ __('ui.errors.413_text') }}</p><p>{{ __('ui.update.fallback') }}</p><a class="button button-primary" href="{{ route('admin.update.show') }}">{{ __('ui.errors.back') }}</a></section>
@endsection
