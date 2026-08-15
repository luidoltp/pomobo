<div class="field">
    <label for="name">{{ __('ui.common.name') }}</label>
    <input id="name" name="name" type="text" value="{{ old('name', $account->name ?? '') }}" required maxlength="120">
</div>
<div class="field">
    <label for="description">{{ __('ui.common.description') }} <span class="optional">({{ __('ui.common.optional') }})</span></label>
    <textarea id="description" name="description" maxlength="2000">{{ old('description', $account->description ?? '') }}</textarea>
</div>
<div class="field">
    <label for="currency">{{ __('ui.common.currency') }}</label>
    <select id="currency" name="currency"><option value="EUR">EUR</option></select>
</div>

<div class="field">
    <label for="transaction_lock_after_days">{{ __('iteration.accounts.lock_after_days') }} <span class="optional">({{ __('ui.common.optional') }})</span></label>
    <input id="transaction_lock_after_days" name="transaction_lock_after_days" type="number" min="1" max="36500" inputmode="numeric" value="{{ old('transaction_lock_after_days', $account->transaction_lock_after_days ?? '') }}">
    <p class="field-help">{{ __('iteration.accounts.lock_after_days_help') }}</p>
</div>
