@extends('layouts.app')
@inject('money', 'App\Services\MoneyParser')
@inject('dates', 'App\Services\LocalizedFormatter')

@section('title', __('iteration.recent.title'))

@section('content')
<section class="page-heading">
    <div>
        <p class="eyebrow">{{ __('ui.common.personal') }}</p>
        <h1>{{ __('iteration.recent.title') }}</h1>
        <p>{{ __('iteration.recent.intro') }}</p>
    </div>
</section>

@if($activities->isEmpty())
    <section class="empty-state"><p>{{ __('iteration.recent.none') }}</p></section>
@else
    <div class="transaction-list" data-testid="recent-transactions">
        @foreach($activities as $activity)
            @php($eventLabel = $activity->event_type === 'created' && $activity->source === 'recurring'
                ? __('iteration.recent.automatic')
                : __('iteration.recent.'.$activity->event_type))
            <a class="transaction-row" href="{{ route('transactions.show', [$activity->account_id, $activity->transaction_id]) }}">
                <span class="transaction-main">
                    <span class="transaction-title-line"><strong>{{ $activity->event_note ?: __('ui.transactions.without_note') }}</strong><x-transaction-lock-indicator :locked="$activity->is_locked" /></span>
                    <span class="meta">{{ $eventLabel }} · {{ $activity->account_name }}</span>
                    @if($activity->actor_name)<span class="meta">{{ __('iteration.recent.actor', ['actor' => $activity->actor_name]) }}</span>@endif
                </span>
                <span class="transaction-side">
                    <strong class="{{ $activity->type === 'deposit' ? 'amount-positive' : 'amount-negative' }}">{{ $money->signed((int) $activity->event_amount_minor, $activity->type, $activity->currency) }}</strong>
                    <span class="meta">{{ $dates->dateTime(\Carbon\CarbonImmutable::parse($activity->event_at)) }}</span>
                </span>
            </a>
        @endforeach
    </div>
    {{ $activities->links() }}
@endif
@endsection
