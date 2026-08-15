@props(['fallback', 'label' => __('ui.common.back'), 'nativeHistory' => false])

<a {{ $attributes->class('back-link') }} href="{{ $fallback }}" @if($nativeHistory) data-native-back @endif>← {{ $label }}</a>
