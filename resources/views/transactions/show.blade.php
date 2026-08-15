@extends('layouts.app')
@inject('money', 'App\Services\MoneyParser')
@inject('dates', 'App\Services\LocalizedFormatter')

@section('title', __('ui.transactions.details'))

@section('content')
<x-back-link :fallback="route('accounts.show', $account)" :native-history="true" />

<section class="page-heading">
    <div>
        <p class="eyebrow">{{ __('ui.transactions.details') }}</p>
        <h1 class="transaction-title-line">{{ $transaction->is_effectively_deleted ? __('ui.transactions.deleted_transaction') : ($transaction->effectiveNote() ?: __('ui.transactions.transaction')) }} <x-transaction-lock-indicator :locked="$transaction->isLocked()" /></h1>
    </div>
    @unless($transaction->is_effectively_deleted)
        <p class="balance {{ $transaction->type === 'deposit' ? 'amount-positive' : 'amount-negative' }}">
            {{ $money->signed($transaction->effectiveAmountMinor(), $transaction->type, $account->currency) }}
        </p>
    @endunless
</section>

<dl class="detail-grid">
    <div><dt>{{ __('ui.common.account') }}</dt><dd><a href="{{ route('accounts.show', $account) }}">{{ $account->name }}</a></dd></div>
    <div><dt>{{ __('ui.common.status') }}</dt><dd>{{ $transaction->is_effectively_deleted ? __('ui.transactions.status_deleted') : ($transaction->revision_count > 0 ? __('ui.transactions.status_corrected') : __('ui.transactions.status_active')) }}</dd></div>
    @if(auth()->user()->is_admin)
    <div><dt>{{ __('iteration.locks.status') }}</dt><dd>
        @if($transaction->isAutomaticallyLocked())
            {{ auth()->user()->is_admin ? __('iteration.locks.automatic') : __('iteration.locks.locked') }}
        @elseif($transaction->lock_state === App\Models\Transaction::LOCK_ADMIN)
            {{ auth()->user()->is_admin ? __('iteration.locks.admin') : __('iteration.locks.locked') }}
        @elseif($transaction->hasAdminUnlockOverride() && auth()->user()->is_admin)
            {{ __('iteration.locks.override') }}
        @else
            {{ __('iteration.locks.unlocked') }}
        @endif
    </dd></div>
    @endif
    <div><dt>{{ __('ui.transactions.original_time') }}</dt><dd>{{ $dates->dateTime($transaction->occurred_at) }}</dd></div>
    <div><dt>{{ __('ui.transactions.original_creator') }}</dt><dd>{{ $transaction->creatorLabel() }}</dd></div>
    <div><dt>{{ __('ui.transactions.source') }}</dt><dd>{{ $transaction->source === 'recurring' ? __('ui.transactions.source_recurring') : strtoupper($transaction->source) }}</dd></div>
    <div><dt>{{ __('ui.transactions.original_amount') }}</dt><dd>{{ $money->signed($transaction->amount_minor, $transaction->type, $account->currency) }}</dd></div>
    <div class="detail-wide"><dt>{{ __('ui.transactions.original_note') }}</dt><dd>{{ $transaction->note ?: __('ui.transactions.without_note') }}</dd></div>
</dl>

@if($transaction->revisions->isNotEmpty())
<section class="section-card" aria-labelledby="revision-history">
    <h2 id="revision-history">{{ __('ui.transactions.revision_history') }}</h2>
    <ol class="timeline">
        @foreach($transaction->revisions as $revision)
            <li>
                <strong>{{ $revision->kind === 'deletion' ? __('ui.transactions.status_deleted') : __('ui.transactions.status_corrected') }}</strong>
                <p>
                    @if($revision->kind === 'deletion')
                        {{ __('ui.transactions.effective_zero') }}
                    @else
                        {{ $money->signed($revision->old_amount_minor, $transaction->type, $account->currency) }} → {{ $money->signed($revision->new_amount_minor, $transaction->type, $account->currency) }}
                        · {{ $revision->new_note ?: __('ui.transactions.without_note') }}
                    @endif
                </p>
                <p class="meta">{{ $revision->actor_display_name }} · {{ $dates->dateTime($revision->created_at) }}</p>
                @if($revision->reason)<p class="meta">{{ __('ui.transactions.reason_label', ['reason' => $revision->reason]) }}</p>@endif
            </li>
        @endforeach
    </ol>
</section>
@endif

@can('transact', $account)
    @unless($transaction->is_effectively_deleted || $transaction->isLocked())
        <section class="form-card inline-form-card">
            <h2>{{ __('ui.transactions.correct') }}</h2>
            <p>{{ __('ui.transactions.correct_help') }}</p>
            <form action="{{ route('transactions.update', [$account, $transaction]) }}" method="post">
                @csrf @method('patch')
                <input type="hidden" name="lock_version" value="{{ $transaction->lock_version }}">
                <div class="field"><label for="correction-amount">{{ __('ui.transactions.amount_in', ['currency' => $account->currency]) }}</label><input id="correction-amount" name="amount" value="{{ $money->input($transaction->effectiveAmountMinor()) }}" required></div>
                <div class="field"><label for="correction-note">{{ __('ui.common.note') }}</label><textarea id="correction-note" name="note">{{ $transaction->effectiveNote() }}</textarea></div>
                <div class="field"><label for="correction-reason">{{ __('ui.common.reason') }} <span class="optional">({{ __('ui.common.optional') }})</span></label><input id="correction-reason" name="reason" maxlength="500"></div>
                <button class="button button-primary" type="submit">{{ __('ui.transactions.save_correction') }}</button>
            </form>
        </section>

        <section class="danger-zone">
            <h2>{{ __('ui.transactions.delete_heading') }}</h2>
            <p>{{ __('ui.transactions.delete_help') }}</p>
            <form action="{{ route('transactions.destroy', [$account, $transaction]) }}" method="post">
                @csrf @method('delete')
                <input type="hidden" name="lock_version" value="{{ $transaction->lock_version }}">
                <div class="field"><label for="deletion-reason">{{ __('ui.common.reason') }} <span class="optional">({{ __('ui.common.optional') }})</span></label><input id="deletion-reason" name="reason" maxlength="500"></div>
                <button class="button button-danger" type="submit">{{ __('ui.transactions.delete_revision') }}</button>
            </form>
        </section>
    @endunless
@endcan

@if(auth()->user()->is_admin)
<section class="expert-zone">
    <h2>{{ __('iteration.locks.lock_heading') }}</h2>
    <p>{{ $transaction->isLocked() ? __('iteration.locks.unlock_help') : __('iteration.locks.lock_help') }}</p>
    <form action="{{ $transaction->isLocked() ? route('admin.transactions.unlock', $transaction) : route('admin.transactions.lock', $transaction) }}" method="post" data-confirm="{{ $transaction->isLocked() ? __('iteration.locks.unlock_confirm') : __('iteration.locks.lock_confirm') }}">
        @csrf
        <div class="field"><label for="lock-reason">{{ __('iteration.locks.reason') }}</label><input id="lock-reason" name="reason" minlength="3" maxlength="1000" required></div>
        <button class="button {{ $transaction->isLocked() ? 'button-secondary' : 'button-danger' }}" type="submit">{{ $transaction->isLocked() ? __('iteration.locks.unlock_action') : __('iteration.locks.lock_action') }}</button>
    </form>
</section>

<section class="expert-zone">
    <h2>{{ __('ui.transactions.direct_edit') }}</h2>
    <p><strong>{{ __('ui.transactions.direct_help') }}</strong></p>
    <form action="{{ route('admin.transactions.direct-update', $transaction) }}" method="post">
        @csrf @method('patch')
        <input type="hidden" name="lock_version" value="{{ $transaction->lock_version }}">
        <div class="field"><label for="admin-amount">{{ __('ui.transactions.amount_in', ['currency' => $account->currency]) }}</label><input id="admin-amount" name="amount" value="{{ $money->input($transaction->effectiveAmountMinor()) }}" required></div>
        <div class="field"><label for="admin-note">{{ __('ui.common.note') }}</label><textarea id="admin-note" name="note">{{ $transaction->effectiveNote() }}</textarea></div>
        <div class="field"><label for="admin-reason">{{ __('ui.transactions.change_reason') }}</label><input id="admin-reason" name="reason" minlength="3" maxlength="500" required></div>
        <button class="button button-secondary" type="submit">{{ __('ui.transactions.direct_action') }}</button>
    </form>
</section>

<section class="danger-zone">
    <h2>{{ __('ui.transactions.direct_delete') }}</h2>
    <p><strong>{{ __('ui.transactions.direct_delete_help') }}</strong></p>
    <form action="{{ route('admin.transactions.destroy', $transaction) }}" method="post" data-confirm="{{ __('ui.transactions.direct_delete_confirm') }}">
        @csrf @method('delete')
        <div class="field"><label for="direct-delete-reason">{{ __('ui.transactions.direct_delete_reason') }}</label><input id="direct-delete-reason" name="reason" minlength="3" maxlength="1000" required></div>
        <button class="button button-danger" type="submit">{{ __('ui.transactions.direct_delete_action') }}</button>
    </form>
</section>
@endif
@endsection
