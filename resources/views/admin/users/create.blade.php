@extends('layouts.app')
@section('title', __('ui.users.create'))
@section('content')
<a class="back-link" href="{{ route('admin.users.index') }}">← {{ __('ui.users.back') }}</a>
<section class="form-card">
    <h1>{{ __('ui.users.create') }}</h1>
    @include('admin.users.form', ['action' => route('admin.users.store'), 'method' => 'POST', 'managedUser' => null, 'submitLabel' => __('ui.users.create')])
</section>
@endsection
