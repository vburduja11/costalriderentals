@php use App\Enums\LocationFeeType; use App\Domain\Settings\SettingStatus; @endphp
{{-- Figma "Delivery & collection" (237:9449) --}}
<x-filament-panels::page>
    <div class="crr-delivery-top">
        <section class="crr-card">
            <header class="crr-card__head crr-card__head--split">
                <h2 class="crr-card__title">Pickup &amp; return places customers can choose</h2>
                {{ $this->createLocationAction }}
            </header>
            <table class="crr-table">
                <thead><tr><th>Place</th><th>How the fee works</th><th>Delivery fee</th><th>Collection fee</th><th>Shown online</th><th class="sr-only">Edit</th></tr></thead>
                <tbody>
                    @forelse ($places as $p)
                        <tr @class(['is-inactive' => ! $p->is_active])>
                            <th scope="row">{{ $p->name }}</th>
                            <td>{{ $p->fee_type->label() }}</td>
                            @foreach (['delivery_fee_cents', 'collection_fee_cents'] as $col)
                                <td>
                                    @switch($p->fee_type)
                                        @case(LocationFeeType::Free) $0.00 @break
                                        @case(LocationFeeType::Zone) By zone @break
                                        @case(LocationFeeType::Quote) Quote @break
                                        @default
                                            @if ($p->{$col} !== null){{ $fee($p->{$col}) }}@endif
                                            @if ($p->{$col} === null || ! $approved)<x-policy-label :status="SettingStatus::PriceToBeConfirmed" />@endif
                                    @endswitch
                                </td>
                            @endforeach
                            <td><span @class(['crr-pill', 'crr-pill--on' => $p->shown_online && $p->is_active])>{{ $p->shown_online && $p->is_active ? 'On' : 'Off' }}</span></td>
                            <td class="crr-table__action">{{ ($this->editLocationAction)(['location' => $p->id]) }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="crr-empty">No places yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </section>

        <section class="crr-card crr-zone-map">
            <h2 class="crr-card__title">Zone map</h2>
            <div class="crr-zone-map__canvas">
                <svg viewBox="0 0 320 220" role="img" aria-label="Delivery zones as rings around the office">
                    @foreach ($ring as $i => $z)
                        <circle cx="160" cy="125" r="{{ $z['r'] }}" class="crr-zone-map__ring crr-zone-map__ring--{{ $loop->remaining }}" />
                        <text x="{{ 160 }}" y="{{ 125 - $z['r'] + 16 }}" text-anchor="middle" class="crr-zone-map__label">{{ $z['name'] }}</text>
                    @endforeach
                    <circle cx="160" cy="125" r="5" class="crr-zone-map__office" />
                    <text x="168" y="141" class="crr-zone-map__label">Office</text>
                </svg>
            </div>
            <p class="crr-zone-map__note">Zones are drawn as distance rings from the office. Staff can also add ZIP codes to a zone.</p>
        </section>
    </div>

    <section class="crr-card">
        <header class="crr-card__head crr-card__head--split">
            <h2 class="crr-card__title">Delivery zones (hotels and addresses)</h2>
            {{ $this->createZoneAction }}
        </header>
        <table class="crr-table">
            <thead><tr><th>Zone</th><th>Areas (examples)</th><th>Distance from office</th><th>Fee each way</th><th>Status</th><th class="sr-only">Edit</th></tr></thead>
            <tbody>
                @forelse ($zones as $z)
                    <tr @class(['is-inactive' => ! $z->is_active])>
                        <th scope="row">{{ $z->name }}</th>
                        <td>{{ $z->areas }}@if ($z->zips->isNotEmpty())<span class="crr-table__sub">ZIPs: {{ $z->zips->pluck('zip')->implode(', ') }}</span>@endif</td>
                        <td>{{ $z->distanceLabel() }}</td>
                        <td>
                            @if ($z->quote_only) Quote by phone
                            @elseif ($z->delivery_fee_cents !== null)
                                {{ $fee($z->delivery_fee_cents) }}@if ($z->collection_fee_cents !== null && $z->collection_fee_cents !== $z->delivery_fee_cents) / {{ $fee($z->collection_fee_cents) }}@endif
                            @else
                                —
                            @endif
                        </td>
                        <td>
                            @if ($approved)<x-status-badge tone="success" icon="heroicon-o-check-circle">Approved</x-status-badge>
                            @else<x-policy-label :status="SettingStatus::PriceToBeConfirmed" />@endif
                        </td>
                        <td class="crr-table__action">{{ ($this->editZoneAction)(['zone' => $z->id]) }}</td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="crr-empty">No delivery zones yet.</td></tr>
                @endforelse
            </tbody>
        </table>
    </section>

    <section class="crr-card">
        <header class="crr-card__head crr-card__head--split">
            <h2 class="crr-card__title">Delivery rules</h2>
            <x-policy-label :status="$status" />
        </header>
        <form wire:submit="save">{{ $this->form }}</form>
        <p class="crr-card__note">Fees show as separate lines in the booking summary, agreement, invoice and confirmation email. Florida only.</p>
    </section>

    <x-filament-actions::modals />
</x-filament-panels::page>
