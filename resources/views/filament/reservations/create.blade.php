@php
    /** @var \App\Filament\Resources\Reservations\Pages\CreateReservation $this */
    use App\Support\Money;
    $quote = $this->quote();
    $free = $this->freeCars();
@endphp
<x-filament-panels::page>
    <div class="crr-newres">
        <form wire:submit="book" class="crr-newres__form">
            {{ $this->form }}
        </form>
        <aside class="crr-newres__side">
            <section class="crr-ws-card" data-test="price">
                <header class="crr-ws-card__head">
                    <span class="crr-ws-card__icon"><x-filament::icon icon="heroicon-o-currency-dollar" /></span>
                    <h3>Price</h3>
                    @if ($free !== null)
                        <x-status-badge :tone="$free > 0 ? 'success' : 'danger'" :icon="$free > 0 ? 'heroicon-o-check-circle' : 'heroicon-o-exclamation-triangle'">{{ $free > 0 ? trans_choice(':count car free|:count cars free', $free) : 'None free' }}</x-status-badge>
                    @endif
                </header>
                @if ($quote)
                    <dl class="crr-ws-card__rows">
                        @foreach ($quote->lines as $line)
                            <div><dt>{{ $line->description }}</dt>
                                <dd>@if ($line->amountCents !== null){{ Money::format($line->amountCents) }}@else<x-policy-label :status="$line->status" />@endif</dd></div>
                        @endforeach
                        <div class="is-total"><dt>Total ({{ trans_choice(':count day|:count days', $quote->billableDays) }})</dt><dd>{{ Money::format($quote->totalCents()) }}</dd></div>
                    </dl>
                    @foreach ($quote->missing() as $m)
                        <p class="crr-newres__warn">{{ $m }}</p>
                    @endforeach
                    <p class="crr-ws-foot">The whole amount is the balance. The renter pays with the emailed link or at the counter.</p>
                @else
                    <p class="crr-ws-foot">Pick the car type and dates to see the price.</p>
                @endif
            </section>
            {{ $this->bookAction }}
        </aside>
    </div>
    <x-filament-actions::modals />
</x-filament-panels::page>
