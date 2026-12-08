@props(['step' => 1])
@php
    $site = config('site');
    $steps = ['Vehicle', 'Extras', 'Drivers', 'Review', 'Payment', 'Agreement'];
@endphp
{{-- Figma "Step Indicator" in the checkout header. --}}
<header class="sticky top-0 z-40 border-b border-ink-200 bg-white">
    <div class="site-container flex h-16 items-center justify-between gap-6 lg:h-[76px]">
        <x-site.logo />
        <nav aria-label="Booking steps" class="hidden md:block">
            <ol class="flex items-center gap-2">
                @foreach ($steps as $i => $label)
                    @php $n = $i + 1; $state = $n < $step ? 'done' : ($n === $step ? 'current' : 'todo'); @endphp
                    <li class="flex items-center gap-2" @if($state === 'current') aria-current="step" @endif>
                        <span @class([
                            'grid size-6 place-items-center rounded-full text-[11px] font-semibold',
                            'bg-teal-600 text-white' => $state === 'done',
                            'bg-navy-900 text-white' => $state === 'current',
                            'border border-ink-300 text-ink-500' => $state === 'todo',
                        ])>
                            @if ($state === 'done')<x-site.icon name="check" class="size-3.5" stroke="2.5" />@else{{ $n }}@endif
                        </span>
                        <span @class(['text-[13px] leading-4', 'font-semibold text-navy-900' => $state !== 'todo', 'text-ink-500' => $state === 'todo'])>{{ $label }}<span class="sr-only">{{ $state === 'done' ? ' (done)' : '' }}</span></span>
                        @if (! $loop->last)<span class="h-px w-5 bg-ink-300" aria-hidden="true"></span>@endif
                    </li>
                @endforeach
            </ol>
        </nav>
        <p class="t-caption text-ink-500 md:hidden">Step {{ $step }} of 6 · {{ $steps[$step - 1] }}</p>
        <div class="hidden items-center gap-5 lg:flex">
            <span class="flex items-center gap-1.5 t-caption text-success-700"><x-site.icon name="lock" class="size-4" />Secure checkout</span>
            <a href="tel:{{ $site['phone_e164'] }}" class="flex items-center gap-1.5 t-label"><x-site.icon name="phone" class="size-4" />{{ $site['phone'] }}</a>
        </div>
    </div>
</header>
