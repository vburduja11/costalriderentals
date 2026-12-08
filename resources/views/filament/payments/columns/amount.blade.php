@php
    /** @var \App\Models\Payment $p */
    $p = $getRecord();
    $row = new \App\Domain\Payments\PaymentRow($p);
    $unapproved = $p->purpose === \App\Enums\PaymentPurpose::DepositHold && ! app(\App\Domain\Deposits\DepositRules::class)->amountsApproved();
@endphp
<span class="crr-stack">
    <span class="crr-pay-amount">{{ \App\Support\Money::format($row->amountCents()) }}</span>
    @if ($unapproved)
        <x-policy-label :status="\App\Domain\Settings\SettingStatus::NeedsClientApproval" />
    @endif
</span>
