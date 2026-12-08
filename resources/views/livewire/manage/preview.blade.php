@php use App\Support\Money; $priced = $preview && ($preview->ok() || $preview->problems === ['Add the driver’s details first.']); @endphp
@if ($preview)
    <div class="mt-5 space-y-3" data-test="preview">
        @if ($preview->ok() && in_array($panel, ['dates', 'extend'], true))
            <p class="flex items-center gap-2 rounded-xl bg-success-100 px-4 py-3 t-label text-success-700"><x-site.icon name="check" class="size-5" />{{ $r->vehicleClass->displayTitle() }} is available for the new dates.</p>
        @endif
        @foreach ($preview->problems as $problem)
            @continue($problem === 'Add the driver’s details first.')
            <p class="flex items-start gap-2 rounded-xl bg-danger-100 px-4 py-3 t-small text-danger-700" role="alert"><x-site.icon name="alert" class="mt-px size-5 shrink-0" />{{ $problem }}</p>
        @endforeach
        @foreach ($preview->warnings as $warning)
            <p class="flex items-start gap-2 rounded-xl bg-warning-100 px-4 py-3 t-small text-navy-900"><x-site.icon name="alert" class="mt-px size-5 shrink-0 text-warning-700" />{{ $warning }}</p>
        @endforeach
        @if ($priced)
            <dl class="rounded-2xl border border-ink-200 p-4 t-body">
                <div class="flex justify-between"><dt class="text-ink-500">Current total</dt><dd>{{ Money::format($preview->oldTotalCents) }}</dd></div>
                @if (true)
                    <div class="mt-2 flex justify-between"><dt class="text-ink-500">New total{{ $preview->quote ? ' ('.trans_choice(':count day|:count days', $preview->quote->billableDays).', recalculated)' : '' }}</dt><dd>{{ Money::format($preview->newTotalCents) }}</dd></div>
                    <div class="mt-3 flex justify-between border-t border-ink-200 pt-3 t-h4"><dt>{{ $diff >= 0 ? 'Difference due' : 'Back to your card' }}</dt><dd data-test="difference">{{ Money::format(abs($diff)) }}</dd></div>
                @endif
            </dl>
            <p class="t-caption text-ink-500">Prices are recalculated with today’s rates and rules, taxes included.</p>
        @endif
    </div>
@endif
@error('change')<p class="mt-3 field-error" role="alert" data-test="change-error">{{ $message }}</p>@enderror
<div class="mt-5 grid gap-3 sm:grid-cols-2">
    <button type="button" wire:click="confirmChange" class="btn-primary" data-test="confirm-change" @disabled($panel !== 'driver' && ! $preview?->ok())>
        {{ $panel === 'driver' ? 'Continue' : (($diff ?? 0) > 0 ? 'Pay '.Money::format($diff).' & confirm' : 'Confirm change') }}
    </button>
    <button type="button" wire:click="close" class="btn-outline">{{ in_array($panel, ['dates', 'extend'], true) ? 'Keep current dates' : 'Never mind' }}</button>
</div>
