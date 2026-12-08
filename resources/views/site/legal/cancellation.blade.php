@php
    $site = config('site');
    $sections = [
        ['summary', 'The short version', 'sparkles'],
        ['timeline', 'Refund timeline', 'clock'],
        ['how-to-cancel', 'How to cancel', 'phone'],
        ['driver-not-approved', 'If a driver isn’t approved', 'id-card'],
        ['deposit', 'Security deposit', 'card'],
        ['refunds', 'How refunds are paid', 'refresh'],
    ];
    $rejectedText = match ($rejected) {
        'full' => 'you get a full refund of what you paid.',
        'partial' => is_numeric($rejectedPercent) ? "you get {$rejectedPercent}% of what you paid back." : 'you get part of what you paid back.',
        'none' => 'the payment is not refunded.',
        default => 'the refund is set by Coastal Ride Rentals.',
    };
@endphp
<x-site.legal-page title="Cancellation Policy" crumb="Cancellation policy" eyebrow="Plans change"
    intro="How to cancel a booking and what you get back. The rules that apply are the ones shown when you booked."
    :sections="$sections"
    :draft="$status->isApproved() ? null : 'These rules are being finalised by Coastal Ride Rentals (marked “Confirm”). The rules shown when you book apply to your rental.'">

    <x-site.legal-section id="summary" title="The short version" icon="sparkles">
        <p class="flex flex-wrap items-center gap-2 t-body-lg font-semibold text-navy-900">{{ $wording ?: ($freeHours !== null ? "Free cancellation up to {$freeHours} hours before pickup." : 'Cancellation and refund rules to be provided by Coastal Ride.') }} <x-site.policy-label :status="$status" /></p>
    </x-site.legal-section>

    <x-site.legal-section id="timeline" title="Refund timeline" icon="clock">
        <ol class="relative grid gap-4 sm:grid-cols-3">
            <li class="rounded-2xl border border-success-700/20 bg-success-100 p-5" data-reveal>
                <span class="t-eyebrow text-success-700">Booked</span>
                <p class="mt-2 t-h4 text-navy-900">Full refund</p>
                <p class="mt-1 t-small">Cancel any time until {{ $freeHours !== null ? $freeHours.' hours' : 'the free-cancellation cut-off' }} before pickup.</p>
            </li>
            <li class="rounded-2xl border border-sand-400 bg-sand-100 p-5" data-reveal style="--reveal-delay: 80ms">
                <span class="t-eyebrow text-warning-700">{{ $freeHours !== null ? 'Inside '.$freeHours.' hours' : 'Late cancellation' }}</span>
                <p class="mt-2 t-h4 text-navy-900">{{ $latePercent !== null ? $latePercent.'% refund' : 'Partial refund' }}</p>
                <p class="mt-1 t-small">Cancelling close to pickup refunds {{ $latePercent !== null ? $latePercent.'%' : 'part' }} of what you paid.</p>
            </li>
            <li class="rounded-2xl border border-ink-200 bg-ink-50 p-5" data-reveal style="--reveal-delay: 160ms">
                <span class="t-eyebrow text-ink-500">Pickup time</span>
                <p class="mt-2 t-h4 text-navy-900">Your trip starts</p>
                <p class="mt-1 t-small">From pickup on, your signed rental agreement applies.</p>
            </li>
        </ol>
        <p class="mt-1"><x-site.policy-label :status="$status" /></p>
    </x-site.legal-section>

    <x-site.legal-section id="how-to-cancel" title="How to cancel" icon="phone">
        <p>Call or text us at <a href="tel:{{ $site['phone_e164'] }}" class="font-semibold text-teal-600">{{ $site['phone'] }}</a>, or find your booking under <a href="{{ route('manage') }}" class="font-semibold text-teal-600 underline-offset-4 hover:underline">Manage my booking</a>. Have your booking number ready.</p>
    </x-site.legal-section>

    <x-site.legal-section id="driver-not-approved" title="If a driver isn’t approved" icon="id-card">
        <p class="flex flex-wrap items-center gap-2"><span>If we can’t approve a driver’s license or insurance before pickup and the booking is cancelled, {{ $rejectedText }}</span><x-site.policy-label :status="$rejectedStatus" /></p>
    </x-site.legal-section>

    <x-site.legal-section id="deposit" title="Security deposit" icon="card">
        <p class="flex flex-wrap items-center gap-2"><span>{{ $deposit['text'] ?? 'Deposit rules are shown when you book.' }}</span>@if ($deposit)<x-site.policy-label :status="$deposit['status']" />@endif</p>
    </x-site.legal-section>

    <x-site.legal-section id="refunds" title="How refunds are paid" icon="refresh">
        <p>Refunds go back to the card you paid with, through Stripe. Most banks show a refund within 5–10 business days.</p>
        <p class="t-small">Full details are in our <a href="{{ route('legal.terms') }}" class="font-semibold text-teal-600 underline-offset-4 hover:underline">rental terms</a>.</p>
    </x-site.legal-section>
</x-site.legal-page>
