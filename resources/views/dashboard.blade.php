@extends('layouts.app')
@inject('money', 'App\Services\MoneyParser')

@section('title', __('ui.layout.dashboard'))

@section('content')
<p class="welcome-line">{{ __('ui.dashboard.hello') }} <strong>{{ auth()->user()->display_name }}</strong></p>
@if ($accounts->isEmpty())
    <div class="empty-state"><h2>{{ __('ui.dashboard.no_accounts') }}</h2><p>{{ __('ui.dashboard.no_accounts_text') }}</p></div>
@else
    <div class="account-grid">
        @foreach ($accounts as $account)
            <article class="account-card" data-testid="account-card">
                <a class="account-card-link" href="{{ route('accounts.show', $account) }}" aria-label="{{ __('ui.dashboard.open_account', ['account' => $account->name]) }}"></a>
                <h2>{{ $account->name }}</h2>
                <div class="account-card-balance-row">
                    <p class="balance {{ $account->balance_minor > 0 ? 'amount-positive' : 'amount-negative' }}">{{ $money->format($account->balance_minor, $account->currency) }}</p>
                    @can('transact', $account)
                        <a class="account-quick-action" data-testid="account-quick-action" href="{{ route('transactions.create', $account) }}" aria-label="{{ __('ui.dashboard.new_transaction_for', ['account' => $account->name]) }}" title="{{ __('ui.dashboard.new_transaction_for', ['account' => $account->name]) }}">
                            <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 5v14M5 12h14"/><path d="M7 4H4v3M17 20h3v-3"/></svg>
                        </a>
                    @endcan
                </div>
            </article>
        @endforeach
    </div>
@endif
@endsection
