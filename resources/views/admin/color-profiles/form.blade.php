@extends('layouts.app')
@inject('money', 'App\Services\MoneyParser')
@section('title', $title)
@section('content')
<a class="back-link" href="{{ route('admin.settings.edit') }}">← {{ __('ui.themes.back') }}</a>
<section class="page-heading"><div><p class="eyebrow">{{ __('ui.themes.title') }}</p><h1>{{ $title }}</h1></div></section>
<form class="form-card inline-form-card" action="{{ $profile->exists ? route('admin.color-profiles.update', $profile) : route('admin.color-profiles.store') }}" method="post" data-color-profile-form>
    @csrf
    @if($profile->exists) @method('put') @endif
    <div class="field"><label for="name">{{ __('ui.common.name') }}</label><input id="name" name="name" value="{{ old('name', $profile->name) }}" required maxlength="80"></div>
    @php($fields = [
        'primary_color' => __('ui.themes.primary'), 'primary_hover_color' => __('ui.themes.primary_hover'),
        'accent_color' => __('ui.themes.accent'), 'background_color' => __('ui.themes.background'),
        'surface_color' => __('ui.themes.surface'), 'text_color' => __('ui.themes.text'),
        'border_color' => __('ui.themes.border'), 'positive_color' => __('ui.themes.positive'),
        'focus_color' => __('ui.themes.focus'),
    ])
    <div class="color-field-grid">
    @foreach($fields as $field => $label)
        <div class="field color-field"><label for="{{ $field }}">{{ $label }}</label><span><input type="color" value="{{ old($field, $profile->{$field}) }}" tabindex="-1" aria-hidden="true" data-color-picker="{{ $field }}"><input id="{{ $field }}" name="{{ $field }}" value="{{ old($field, $profile->{$field}) }}" pattern="#[0-9A-Fa-f]{6}" required data-color-hex></span></div>
    @endforeach
    </div>
    <div class="color-preview" data-color-preview><div class="preview-card"><strong>{{ __('ui.themes.sample_card') }}</strong><p>{{ __('ui.themes.sample_text') }}</p><p class="preview-positive">{{ $money->format(5000) }}</p><button type="button">{{ __('ui.themes.sample_button') }}</button></div></div>
    <p class="meta">{{ __('ui.themes.contrast_help') }}</p>
    <button class="button button-primary button-wide">{{ $profile->exists ? __('ui.themes.save') : __('ui.themes.create') }}</button>
</form>
@endsection
