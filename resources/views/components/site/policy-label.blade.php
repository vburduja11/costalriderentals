@props(['status', 'label' => 'Confirm'])
{{-- Customer-site version of the policy label: marks a rule the business has not approved yet. --}}
@unless ($status->isApproved())
    <span {{ $attributes->merge(['class' => 'pill bg-sand-100 text-warning-700']) }} title="{{ $status->label() }}">
        <span class="size-1.5 rounded-full bg-warning-700" aria-hidden="true"></span>{{ $label }}<span class="sr-only"> — {{ $status->label() }}</span>
    </span>
@endunless
