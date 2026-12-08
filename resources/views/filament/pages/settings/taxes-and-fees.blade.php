@php use App\Domain\Settings\SettingStatus; @endphp
<x-filament-panels::page>
    @if ($paper)
        <div class="crr-violet-note">
            <x-filament::icon icon="heroicon-o-document-text" class="crr-violet-note__icon" />
            <p>{{ $paper }}</p>
            <x-policy-label :status="$status" />
        </div>
    @endif

    <div class="crr-two-col">
        <section class="crr-card">
            <header class="crr-card__head crr-card__head--split">
                <h2 class="crr-card__title">Taxes</h2>
                {{ $this->createTaxAction }}
            </header>
            <table class="crr-table">
                <thead><tr><th>Tax</th><th>Rate</th><th>Charged on</th><th class="sr-only">Edit</th></tr></thead>
                <tbody>
                    @forelse ($taxes as $t)
                        <tr @class(['is-inactive' => ! $t->is_active])>
                            <th scope="row">{{ $t->name }}</th>
                            <td>{{ $t->percentLabel() }}@unless ($approved)<br><x-policy-label :status="SettingStatus::NeedsClientApproval" />@endunless</td>
                            <td>{{ $t->applies_to ? collect($t->applies_to)->map(fn ($k) => $kinds[$k] ?? $k)->implode(', ') : 'Everything taxable' }}</td>
                            <td class="crr-table__action">{{ ($this->editTaxAction)(['tax' => $t->id]) }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="4" class="crr-empty">No taxes yet. Quotes show “Taxes to be confirmed” until one is added.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </section>

        <section class="crr-card">
            <header class="crr-card__head crr-card__head--split">
                <h2 class="crr-card__title">Fees on every rental</h2>
                {{ $this->createFeeAction }}
            </header>
            <table class="crr-table">
                <thead><tr><th>Fee</th><th>Amount</th><th>Taxed</th><th class="sr-only">Edit</th></tr></thead>
                <tbody>
                    @forelse ($fees as $f)
                        <tr @class(['is-inactive' => ! $f->is_active])>
                            <th scope="row">{{ $f->label }}</th>
                            <td>{{ $money($f->amount_cents) }} {{ mb_strtolower($f->per->label()) }}@unless ($approved)<br><x-policy-label :status="SettingStatus::PriceToBeConfirmed" />@endunless</td>
                            <td><span @class(['crr-pill', 'crr-pill--on' => $f->taxable])>{{ $f->taxable ? 'Yes' : 'No' }}</span></td>
                            <td class="crr-table__action">{{ ($this->editFeeAction)(['fee' => $f->id]) }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="4" class="crr-empty">No fees yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </section>
    </div>

    <x-filament-actions::modals />
</x-filament-panels::page>
