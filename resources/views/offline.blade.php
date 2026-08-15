@extends('layouts.app')

@section('title', __('ui.offline.title'))

@section('content')
<section class="empty-state">
    <h1>{{ __('ui.offline.title') }}</h1>
    <p>{{ __('ui.offline.text') }}</p>
</section>
@endsection
