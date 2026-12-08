@php $w = (new \App\Domain\Payments\PaymentRow($getRecord()))->what(); @endphp
<div class="crr-pay-what">
    <span class="crr-icon-tile crr-tone--{{ $w['tone'] }}"><x-filament::icon :icon="$w['icon']" /></span>
    <span class="crr-stack">
        <span class="crr-person__name">{{ $w['title'] }}</span>
        <span class="crr-person__sub">{{ $w['sub'] }}</span>
    </span>
</div>
