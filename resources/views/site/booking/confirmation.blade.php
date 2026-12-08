@php
    use App\Support\Money;
    /** @var \App\Models\Reservation $reservation */
    /** @var \App\Models\Payment|null $payment */
    $class = $reservation->vehicleClass;
    $photo = $class->photoUrl();
    $first = $reservation->customer?->first_name ?: 'there';
    $email = $reservation->customer?->email;
    $address = "{$site['address_line1']}, {$site['address_city']}, {$site['address_region']} {$site['address_zip']}";
    $place = $reservation->pickupPlace?->name ?? 'Our office';
    $drivers = 1 + count(array_filter((array) ($details['drivers'] ?? []), 'is_array'));
    $partPaid = $reservation->balance_cents > 0;
    $holdWhen = match ($depositTiming) { 'at_booking' => 'Hold when booked', 'at_pickup' => 'Hold at pickup', default => 'To be confirmed' };
    $ics = implode("\r\n", [
        'BEGIN:VCALENDAR', 'VERSION:2.0', 'PRODID:-//Coastal Ride Rentals//Booking//EN', 'BEGIN:VEVENT',
        'UID:'.$reservation->public_id.'@coastalride', 'DTSTAMP:'.now()->utc()->format('Ymd\THis\Z'),
        'DTSTART:'.$reservation->pickup_at->clone()->utc()->format('Ymd\THis\Z'), 'DTEND:'.$reservation->return_at->clone()->utc()->format('Ymd\THis\Z'),
        'SUMMARY:Coastal Ride rental '.$reservation->number.' ('.$class->name.')',
        'LOCATION:'.str_replace(',', '\,', $address), 'END:VEVENT', 'END:VCALENDAR',
    ]);
@endphp
<x-site.layout title="You’re booked" noindex>
    @if ($processing)
        <section class="bg-navy-900 py-16 text-center text-white" x-data x-init="setTimeout(() => window.location.reload(), 4000)" role="status">
            <div class="site-container flex flex-col items-center gap-4">
                <span class="grid size-16 place-items-center rounded-full bg-aqua-400/20 text-aqua-400"><x-site.icon name="clock" class="size-8" /></span>
                <p class="t-eyebrow text-aqua-400">Payment pending</p>
                <h1 class="t-display text-white">Processing your payment</h1>
                <p class="t-body-lg text-ink-300">Don’t close this page. We’ll show your confirmation as soon as your bank approves it.</p>
            </div>
        </section>
    @else
    {{-- Figma 90:3875 "07 · Booking Confirmation" --}}
    <section class="bg-navy-900 py-12 text-center text-white lg:py-16" aria-labelledby="booked-title">
        <div class="site-container flex flex-col items-center gap-4">
            <span class="grid size-16 place-items-center rounded-full bg-teal-600"><x-site.icon name="check" class="size-8" /></span>
            <p class="t-eyebrow text-aqua-400">You’re booked</p>
            <h1 id="booked-title" class="t-display text-white" data-test="booked">See you on the coast, {{ $first }}!</h1>
            <p class="flex items-center gap-2 rounded-full bg-navy-800 px-4 py-1.5 t-caption text-ink-300">Reservation <span class="font-display text-[15px] font-extrabold tracking-wide text-white" data-test="reservation-number">{{ $reservation->number }}</span></p>
            @if ($email)<p class="t-small text-ink-300">Confirmation sent to {{ $email }}</p>@endif
            <div class="mt-2 flex flex-wrap justify-center gap-3">
                <a href="data:text/calendar;charset=utf-8,{{ rawurlencode($ics) }}" download="coastal-ride-{{ $reservation->number }}.ics" class="btn-ghost-light"><x-site.icon name="calendar-plus" />Add to calendar</a>
                <a href="{{ app(\App\Domain\Manage\BookingAccess::class)->link($reservation) }}" class="btn-ghost-light" data-test="manage-link"><x-site.icon name="calendar" />Manage booking</a>
                <a href="tel:{{ $site['phone_e164'] }}" class="btn-ghost-light"><x-site.icon name="chat" />Contact support</a>
            </div>
        </div>
    </section>
    @endif

    <div class="bg-ink-50">
        <div class="site-container grid gap-6 py-8 lg:grid-cols-[1fr_400px] lg:py-10">
            <div class="space-y-6">
                <section class="rounded-[20px] border border-ink-200 bg-white p-5 shadow-card sm:p-6" aria-labelledby="trip-title">
                    <h2 id="trip-title" class="t-h3">Your trip</h2>
                    <div class="mt-4 flex flex-col gap-4 sm:flex-row">
                        <div class="h-[132px] w-full shrink-0 overflow-hidden rounded-2xl bg-aqua-100 sm:w-[200px]">
                            @if ($photo)<img src="{{ $photo }}" alt="" class="size-full object-cover">@endif
                        </div>
                        <div class="flex-1">
                            <p class="t-h4">{{ $class->displayTitle() }}</p>
                            <p class="t-small text-ink-500">{{ $class->name }} · {{ $class->displaySubtitle() }} · {{ $class->seats }} seats</p>
                            <dl class="mt-3 grid grid-cols-2 gap-2">
                                <div class="rounded-xl bg-ink-50 p-3"><dt class="t-caption tracking-[1px] text-ink-500 uppercase">Pickup</dt><dd class="t-label">{{ $reservation->pickup_at->format('D, M j · g:i A') }}</dd></div>
                                <div class="rounded-xl bg-ink-50 p-3"><dt class="t-caption tracking-[1px] text-ink-500 uppercase">Return</dt><dd class="t-label">{{ $reservation->return_at->format('D, M j · g:i A') }}</dd></div>
                            </dl>
                        </div>
                    </div>
                    <ul class="mt-4 flex flex-wrap gap-2">
                        @foreach ($reservation->addons as $a)<li class="pill bg-aqua-100 text-teal-700"><x-site.icon name="sparkles" class="size-3" />{{ $a->addon->name }} × {{ $a->quantity }}</li>@endforeach
                        <li class="pill bg-aqua-100 text-teal-700"><x-site.icon name="user" class="size-3" />{{ $drivers }} {{ $drivers === 1 ? 'driver' : 'drivers' }}</li>
                    </ul>
                </section>

                <section class="rounded-[20px] border border-ink-200 bg-white p-5 shadow-card sm:p-6" aria-labelledby="status-title">
                    <h2 id="status-title" class="t-h3">Booking status</h2>
                    @php
                        $rows = [
                            ['card', 'Payment', $payment
                                ? ($partPaid ? 'Paid '.Money::format($reservation->paid_cents).' of '.Money::format($reservation->total_cents) : 'Paid in full · '.Money::format($reservation->paid_cents)).($payment->cardLabel() ? ' · '.$payment->cardLabel() : '')
                                : 'Not paid', $partPaid ? ['Balance due', 'warning'] : ['Paid', 'success']],
                            ['shield', 'Security deposit', $reservation->deposit_cents > 0 ? Money::format($reservation->deposit_cents).' refundable deposit, released after return per policy' : 'Amount to be confirmed by Coastal Ride', [$holdWhen, 'info']],
                            ['id-card', 'License verification', 'Our staff check every driver’s license by hand before pickup', ['Pending', 'warning']],
                            ['file', 'Rental agreement', 'Signed before pickup, finalized with mileage and fuel at the counter', ['To sign', 'warning']],
                        ];
                    @endphp
                    <ul class="mt-3 divide-y divide-ink-200 border-t border-ink-200">
                        @foreach ($rows as [$icon, $title, $text, [$pill, $tone]])
                            <li class="flex items-center gap-4 py-4">
                                <span class="grid size-10 shrink-0 place-items-center rounded-xl bg-aqua-100 text-teal-600"><x-site.icon :name="$icon" class="size-5" /></span>
                                <div class="flex-1"><p class="t-label">{{ $title }}</p><p class="t-caption text-ink-500">{{ $text }}</p></div>
                                <span @class(['pill shrink-0', 'bg-success-100 text-success-700' => $tone === 'success', 'bg-sand-100 text-warning-700' => $tone === 'warning', 'bg-aqua-100 text-teal-700' => $tone === 'info'])><span class="size-1.5 rounded-full bg-current"></span>{{ $pill }}</span>
                            </li>
                        @endforeach
                    </ul>
                    @if ($payment?->receipt_number)
                        <p class="mt-2 t-caption text-ink-500">Receipt {{ $payment->receipt_number }} · emailed to you</p>
                    @endif
                </section>
            </div>

            <div class="space-y-6">
                <section class="rounded-[20px] border border-ink-200 bg-white p-5 shadow-card" aria-labelledby="pickup-title">
                    <h2 id="pickup-title" class="t-h3">Pickup instructions</h2>
                    <a href="https://www.google.com/maps/search/?api=1&query={{ rawurlencode($address) }}" target="_blank" rel="noopener" class="mt-4 grid h-40 place-items-center rounded-2xl bg-aqua-100 text-center t-caption text-teal-700">
                        <span class="flex flex-col items-center gap-2"><span class="grid size-10 place-items-center rounded-full bg-teal-600 text-white"><x-site.icon name="pin" class="size-5" /></span>Open in Maps</span>
                    </a>
                    <p class="mt-4 t-label">{{ $place === 'Our office' || str_starts_with($place, 'Our office') ? $address : $place }}</p>
                    <ol class="mt-3 space-y-3 t-small text-navy-900">
                        @foreach (['Bring the driver’s license for every driver and the card you paid with.', 'Arrive at '.$reservation->pickup_at->format('g:i A').' on '.$reservation->pickup_at->format('D, M j').'. We do a walk-around inspection with you.', 'We record mileage and fuel together, then you confirm the final agreement.'] as $i => $step)
                            <li class="flex gap-3"><span class="grid size-6 shrink-0 place-items-center rounded-full bg-navy-900 t-caption text-white">{{ $i + 1 }}</span>{{ $step }}</li>
                        @endforeach
                    </ol>
                    <p class="mt-4 rounded-xl bg-ink-50 p-3 t-caption text-ink-500">Pickup hours, after-hours return and delivery instructions: to be confirmed by Coastal Ride.</p>
                </section>

                <section class="rounded-[20px] border border-ink-200 bg-white p-5 shadow-card" aria-labelledby="questions-title">
                    <h2 id="questions-title" class="t-h3">Questions?</h2>
                    <a href="tel:{{ $site['phone_e164'] }}" class="mt-4 flex items-start gap-3"><x-site.icon name="phone" class="mt-0.5 size-5 text-teal-600" /><span><span class="block t-caption text-ink-500">Call or text</span><span class="t-label">{{ $site['phone'] }}</span></span></a>
                </section>
            </div>
        </div>
    </div>
</x-site.layout>
