{{-- Figma "Choices": big cards; the picked one turns violet. Optional "Other" lets staff type a number. --}}
@php
    $statePath = $getStatePath();
    $small = $small ?? false;
    $values = collect($cards)->map(fn ($c) => (string) json_encode($c['value']))->all();
@endphp
<x-dynamic-component :component="$getFieldWrapperView()" :field="$field">
    <div
        x-data="{
            state: $wire.$entangle(@js($statePath)),
            other: false,
            known: @js($values),
            init() {
                this.other = @js($other) && this.state !== null && this.state !== '' && ! this.known.includes(JSON.stringify(this.state))
            },
            is(value) { return ! this.other && JSON.stringify(this.state) === JSON.stringify(value) },
        }"
        class="crr-choices"
    >
        <div @class(['crr-choices__row', 'crr-choices__row--small' => $small])>
            @foreach ($cards as $card)
                <button
                    type="button"
                    class="crr-choice"
                    x-on:click="state = @js($card['value']); other = false"
                    x-bind:class="{ 'is-selected': is(@js($card['value'])) }"
                    x-bind:aria-pressed="is(@js($card['value']))"
                >
                    <span class="crr-choice__value">{{ $card['label'] }}</span>
                    @if ($card['caption'])
                        <span class="crr-choice__caption">{{ $card['caption'] }}</span>
                    @endif
                </button>
            @endforeach

            @if ($other)
                <button
                    type="button"
                    class="crr-choice"
                    x-on:click="other = true; state = null; $nextTick(() => $refs.otherInput.focus())"
                    x-bind:class="{ 'is-selected': other }"
                    x-bind:aria-pressed="other"
                >
                    <span class="crr-choice__value">Other</span>
                    <span class="crr-choice__caption">Type a number</span>
                </button>
            @endif
        </div>

        @if ($other)
            <div class="crr-choices__other" x-show="other" x-cloak>
                <input
                    x-ref="otherInput"
                    type="number"
                    min="0"
                    inputmode="numeric"
                    class="crr-choices__other-input"
                    x-model.number="state"
                    aria-label="{{ $getLabel() }}"
                >
                @if ($unit)
                    <span class="crr-choices__unit">{{ $unit }}</span>
                @endif
            </div>
        @endif
    </div>
</x-dynamic-component>
