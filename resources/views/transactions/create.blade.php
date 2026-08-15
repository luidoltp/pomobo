@extends('layouts.app')
@inject('money', 'App\Services\MoneyParser')

@section('title', __('ui.transactions.new'))

@section('content')
<a class="back-link" href="{{ route('accounts.show', $account) }}">← {{ __('ui.accounts.back_to_account', ['account' => $account->name]) }}</a>

<section class="new-booking-heading">
    <p class="eyebrow">{{ __('ui.transactions.account_eyebrow', ['account' => $account->name]) }}</p>
    <h1>{{ __('ui.transactions.new') }}</h1>
</section>

<form class="form-card compact-booking-form new-booking-form" data-testid="transaction-form" data-current-balance="{{ $balanceMinor }}" data-currency="{{ $account->currency }}" action="{{ route('transactions.store', $account) }}" method="post" novalidate>
    @csrf
    <fieldset class="transaction-type-picker">
        <legend>{{ __('ui.common.type') }}</legend>
        <label><input type="radio" name="type" value="withdrawal" @checked(old('type', 'withdrawal') === 'withdrawal')><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 3v13m0 0 5-5m-5 5-5-5M5 21h14"/></svg><span>{{ __('ui.common.withdrawal') }}</span></label>
        <label><input type="radio" name="type" value="deposit" @checked(old('type') === 'deposit')><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 21V8m0 0 5 5m-5-5-5 5M5 3h14"/></svg><span>{{ __('ui.common.deposit') }}</span></label>
    </fieldset>
    <div class="field">
        <label for="amount">{{ __('ui.transactions.amount_in', ['currency' => $account->currency]) }}</label>
        <input id="amount" name="amount" type="text" inputmode="decimal" placeholder="{{ app()->getLocale() === 'en' ? '0.00' : '0,00' }}" value="{{ old('amount') }}" required autofocus>
        <p class="balance-preview" data-balance-preview aria-live="polite"><span>{{ __('ui.transactions.new_balance') }}</span> <strong data-balance-preview-value>—</strong></p>
    </div>
    <div class="field">
        <label for="note">{{ __('ui.common.note') }} <span class="optional">({{ __('ui.common.optional') }})</span></label>
        <input id="note" name="note" type="text" maxlength="2000" value="{{ old('note') }}">
    </div>
    <button class="button button-primary button-wide" type="submit">{{ __('ui.transactions.book') }}</button>
</form>
@endsection
