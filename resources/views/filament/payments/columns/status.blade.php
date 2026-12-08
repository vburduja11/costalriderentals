@php $s = (new \App\Domain\Payments\PaymentRow($getRecord()))->status(); @endphp
<x-status-badge :tone="$s['tone']" :icon="$s['icon']">{{ $s['label'] }}</x-status-badge>
