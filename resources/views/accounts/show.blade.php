@extends('layouts.app')
@inject('money', 'App\Services\MoneyParser')
@inject('dates', 'App\Services\LocalizedFormatter')

@section('title', $account->name)

@section('content')
<div class="account-page">
<a class="back-link" href="{{ route('dashboard') }}">← {{ __('ui.common.back_dashboard') }}</a>
<section class="account-summary" data-testid="account-summary">
    @if($account->is_archived)<p class="eyebrow">{{ __('ui.common.archived') }}</p>@endif
    <h1>{{ $account->name }}</h1>
    <p class="balance {{ $balanceMinor > 0 ? 'amount-positive' : 'amount-negative' }}" data-testid="account-balance">{{ $money->format($balanceMinor, $account->currency) }}</p>
</section>

<section class="journal-heading">
    <h2>{{ __('ui.transactions.title') }}</h2>
    <button class="filter-toggle {{ request()->hasAny(['from', 'to', 'type', 'note']) ? 'has-active-filter' : '' }}" type="button"
        aria-label="{{ __('ui.transactions.filter_show') }}" aria-expanded="false" aria-controls="journal-filters"
        data-filter-toggle data-show-label="{{ __('ui.transactions.filter_show') }}" data-hide-label="{{ __('ui.transactions.filter_hide') }}">
        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 5h16l-6 7v5l-4 2v-7z"/></svg>
        @if(request()->hasAny(['from', 'to', 'type', 'note']))<span class="active-filter-dot" aria-label="{{ __('ui.transactions.filter_active') }}"></span>@endif
    </button>
</section>
<div class="filter-disclosure" data-filter-disclosure>
    <form id="journal-filters" class="filter-grid" method="get" data-filter-panel hidden>
        <div class="field"><label for="from">{{ __('ui.transactions.from') }}</label><input id="from" name="from" type="date" value="{{ request('from') }}"></div>
        <div class="field"><label for="to">{{ __('ui.transactions.to') }}</label><input id="to" name="to" type="date" value="{{ request('to') }}"></div>
        <div class="field"><label for="filter-type">{{ __('ui.common.type') }}</label><select id="filter-type" name="type"><option value="">{{ __('ui.transactions.all') }}</option><option value="deposit" @selected(request('type') === 'deposit')>{{ __('ui.common.deposit') }}</option><option value="withdrawal" @selected(request('type') === 'withdrawal')>{{ __('ui.common.withdrawal') }}</option></select></div>
        <div class="field"><label for="filter-note">{{ __('ui.common.note') }}</label><input id="filter-note" name="note" type="text" value="{{ request('note') }}"></div>
        <div class="filter-actions"><button class="button button-primary" type="submit">{{ __('ui.transactions.filter') }}</button><a class="button button-secondary" href="{{ route('accounts.show', $account) }}">{{ __('ui.transactions.filter_reset') }}</a></div>
    </form>
</div>

<div class="transaction-list">
@forelse ($transactions as $transaction)
    <a class="transaction-row" data-testid="transaction-row" href="{{ route('transactions.show', [$account, $transaction]) }}">
        @if($transaction->is_effectively_deleted)
            <div><span class="transaction-title-line"><strong>{{ __('ui.transactions.deleted_badge') }}</strong><x-transaction-lock-indicator :locked="$transaction->is_effectively_locked" /></span><p class="meta">{{ $dates->date($transaction->occurred_at) }} · {{ $transaction->creatorLabel() }}</p></div>
        @else
            <div>
                <p class="transaction-title-line"><span>{{ $transaction->effectiveNote() ?: __('ui.transactions.without_note') }}</span> @if($transaction->revision_count > 0)<span class="badge">{{ __('ui.transactions.corrected_badge') }}</span>@endif <x-transaction-lock-indicator :locked="$transaction->is_effectively_locked" /></p>
                <p class="meta">{{ $dates->date($transaction->occurred_at) }} · {{ $transaction->creatorLabel() }}</p>
            </div>
            <strong class="amount {{ $transaction->type === 'deposit' ? 'amount-positive' : 'amount-negative' }}">{{ $money->signed($transaction->effectiveAmountMinor(), $transaction->type, $account->currency) }}</strong>
        @endif
    </a>
@empty
    <div class="empty-state">{{ __('ui.transactions.none') }}</div>
@endforelse
</div>
{{ $transactions->links() }}
</div>
@can('transact', $account)
<div class="account-bottom-action" data-testid="account-bottom-action">
    <a class="button button-primary" href="{{ route('transactions.create', $account) }}">{{ __('ui.transactions.new') }}</a>
</div>
@endcan
@endsection
