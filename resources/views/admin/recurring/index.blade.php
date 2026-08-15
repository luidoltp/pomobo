@extends('layouts.app')
@inject('money', 'App\Services\MoneyParser')
@inject('dates', 'App\Services\LocalizedFormatter')
@section('title', __('ui.recurring.title'))
@section('content')
<a class="back-link" href="{{ route('dashboard') }}">← {{ __('ui.common.back_dashboard') }}</a>
<section class="page-heading"><div><p class="eyebrow">{{ __('ui.common.administration') }}</p><h1>{{ __('ui.recurring.title') }}</h1></div></section>
<div class="recurring-list" data-testid="recurring-list">
@forelse($rules as $rule)
    <a class="recurring-card" data-testid="recurring-card" href="{{ route('admin.recurring.edit', $rule) }}">
        <span class="recurring-name"><strong>{{ $rule->note ?: __('ui.recurring.default_name') }}</strong><span class="meta">{{ $rule->account->name }}</span></span>
        <strong class="amount {{ $rule->type === 'deposit' ? 'amount-positive' : 'amount-negative' }}">{{ $money->signed($rule->amount_minor, $rule->type, $rule->account->currency) }}</strong>
        <span class="recurring-schedule">
            {{ __('ui.common.'.$rule->type) }} ·
            @if($rule->interval === 1)
                {{ __('ui.recurring.'.$rule->frequency) }}
            @else
                {{ __('ui.recurring.every', ['interval' => $rule->interval, 'unit' => __('ui.recurring.'.['daily' => 'days', 'weekly' => 'weeks', 'monthly' => 'months'][$rule->frequency])]) }}
            @endif
            · {{ __('ui.recurring.next') }}:
            {{ ($nextOccurrences[$rule->id] ?? null) ? $dates->date($nextOccurrences[$rule->id]) : '—' }}
        </span>
        <span class="status-pill {{ $rule->is_active ? 'is-active' : '' }}">{{ __('ui.common.'.($rule->is_active ? 'active' : 'inactive')) }}</span>
    </a>
@empty
    <div class="empty-state"><h2>{{ __('ui.recurring.none') }}</h2><p>{{ __('ui.recurring.none_text') }}</p></div>
@endforelse
</div>
<div class="list-footer"><a class="button button-primary" href="{{ route('admin.recurring.create') }}">{{ __('ui.recurring.new') }}</a></div>
@endsection
