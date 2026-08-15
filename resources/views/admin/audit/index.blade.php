@extends('layouts.app')
@inject('dates', 'App\Services\LocalizedFormatter')
@section('title', __('ui.audit.title'))
@section('content')
<a class="back-link" href="{{ route('dashboard') }}">← {{ __('ui.common.back_dashboard') }}</a>
<section class="page-heading"><div><p class="eyebrow">{{ __('ui.common.administration') }}</p><h1>{{ __('ui.audit.title') }}</h1></div></section>
<div class="transaction-list">@foreach($logs as $log)<article class="transaction-row"><div><p class="transaction-type">{{ Lang::has('ui.audit.events.'.$log->event) ? __('ui.audit.events.'.$log->event) : $log->event }}</p><p class="meta">{{ $dates->dateTime($log->created_at) }} · {{ $log->actor?->display_name ?? __('ui.common.system') }}</p><code>{{ json_encode($log->metadata, JSON_UNESCAPED_UNICODE) }}</code></div></article>@endforeach</div>
{{ $logs->links() }}
@endsection
