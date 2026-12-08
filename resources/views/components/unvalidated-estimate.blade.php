@props(['compact' => false])

<span class="badge text-bg-warning" data-ml-status="unvalidated-estimate">{{ app()->getLocale() === 'fil' ? 'Paunang tantiya (hindi pa pinal)' : 'Early estimate (not final)' }}</span>
@unless ($compact)
    <span class="small text-muted" data-ml-status-note>{{ __('Accuracy not verified; this is not a scientifically validated prediction.') }}</span>
@endunless
