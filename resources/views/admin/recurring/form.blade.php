@extends('layouts.app')
@inject('money', 'App\Services\MoneyParser')
@section('title', $rule->exists ? __('ui.recurring.edit') : __('ui.recurring.new'))
@section('content')
<a class="back-link" href="{{ route('admin.recurring.index') }}">← {{ __('ui.recurring.back') }}</a>
<section class="page-heading"><div><p class="eyebrow">{{ __('ui.common.administration') }}</p><h1>{{ $rule->exists ? __('ui.recurring.edit') : __('ui.recurring.new') }}</h1></div></section>
<form class="form-card inline-form-card" action="{{ $rule->exists ? route('admin.recurring.update', $rule) : route('admin.recurring.store') }}" method="post">
    @csrf
    @if($rule->exists) @method('put') @endif
    <div class="field"><label for="account_id">{{ __('ui.common.account') }}</label><select id="account_id" name="account_id">@foreach($accounts as $account)<option value="{{ $account->id }}" @selected(old('account_id', $rule->account_id) == $account->id)>{{ $account->name }}</option>@endforeach</select></div>
    <div class="field"><label for="type">{{ __('ui.common.type') }}</label><select id="type" name="type"><option value="withdrawal" @selected(old('type', $rule->type) === 'withdrawal')>{{ __('ui.common.withdrawal') }}</option><option value="deposit" @selected(old('type', $rule->type) === 'deposit')>{{ __('ui.common.deposit') }}</option></select></div>
    <div class="field"><label for="amount">{{ __('ui.common.amount') }}</label><input id="amount" name="amount" required inputmode="decimal" value="{{ old('amount', $rule->exists ? $money->input($rule->amount_minor) : '') }}"></div>
    <div class="field"><label for="note">{{ __('ui.common.note') }}</label><input id="note" name="note" value="{{ old('note', $rule->note) }}"></div>
    <div class="field"><label for="frequency">{{ __('ui.recurring.frequency') }}</label><select id="frequency" name="frequency"><option value="daily" @selected(old('frequency', $rule->frequency) === 'daily')>{{ __('ui.recurring.daily') }}</option><option value="weekly" @selected(old('frequency', $rule->frequency) === 'weekly')>{{ __('ui.recurring.weekly') }}</option><option value="monthly" @selected(old('frequency', $rule->frequency) === 'monthly')>{{ __('ui.recurring.monthly') }}</option></select></div>
    <div class="field"><label for="interval">{{ __('ui.recurring.interval') }}</label><input id="interval" name="interval" type="number" min="1" value="{{ old('interval', $rule->interval ?: 1) }}" required></div>
    <div class="field"><label for="weekday">{{ __('ui.recurring.weekday') }}</label><select id="weekday" name="weekday"><option value=""></option>@foreach(__('ui.recurring.weekday_names') as $number => $name)<option value="{{ $number }}" @selected((string) old('weekday', $rule->weekday) === (string) $number)>{{ $name }}</option>@endforeach</select></div>
    <div class="field"><label for="month_day">{{ __('ui.recurring.month_day') }}</label><input id="month_day" name="month_day" type="number" min="1" max="31" value="{{ old('month_day', $rule->month_day) }}"></div>
    <div class="field"><label for="starts_on">{{ __('ui.recurring.start') }}</label><input id="starts_on" name="starts_on" type="date" required value="{{ old('starts_on', $rule->starts_on?->format('Y-m-d')) }}"></div>
    <div class="field"><label for="ends_on">{{ __('ui.recurring.end') }}</label><input id="ends_on" name="ends_on" type="date" value="{{ old('ends_on', $rule->ends_on?->format('Y-m-d')) }}"></div>
    <button class="button button-primary button-wide">{{ $rule->exists ? __('ui.recurring.save') : __('ui.recurring.create') }}</button>
</form>
@if($rule->exists)
<section class="section-card">
    <h2>{{ __('ui.common.status') }}</h2>
    <p>{{ __('ui.recurring.current_status', ['status' => __('ui.common.'.($rule->is_active ? 'active' : 'inactive'))]) }}</p>
    <form action="{{ route('admin.recurring.toggle', $rule) }}" method="post">@csrf
        <button class="button button-secondary">{{ $rule->is_active ? __('ui.recurring.deactivate') : __('ui.recurring.activate') }}</button>
    </form>
</section>
<section class="danger-zone">
    <h2>{{ __('ui.recurring.delete_heading') }}</h2>
    <p>{{ __('ui.recurring.delete_help') }}</p>
    <form action="{{ route('admin.recurring.destroy', $rule) }}" method="post" data-confirm="{{ __('ui.recurring.delete_confirm') }}">
        @csrf @method('delete')
        <button class="button button-danger" type="submit">{{ __('ui.common.delete_final') }}</button>
    </form>
</section>
@endif
@endsection
