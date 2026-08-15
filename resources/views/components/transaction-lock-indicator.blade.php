@props(['locked' => false])

@if($locked)
    <span {{ $attributes->class('transaction-lock-indicator') }} role="img" aria-label="{{ __('iteration.locks.locked') }}" data-testid="transaction-lock">
        <svg viewBox="0 0 24 24" aria-hidden="true"><rect x="5" y="10" width="14" height="10" rx="2"/><path d="M8 10V7a4 4 0 0 1 8 0v3"/></svg>
    </span>
@endif
