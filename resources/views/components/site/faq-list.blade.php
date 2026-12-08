@props(['items', 'prefix' => 'faq', 'open' => 0, 'searchable' => false])
{{-- Accordion of FAQ items: [question, answer, status]. One open at a time. --}}
<div {{ $attributes->merge(['class' => 'flex flex-col gap-2 lg:gap-3']) }} x-data="{ open: {{ $open === null ? 'null' : (int) $open }} }">
    @foreach ($items as $i => $item)
        <div class="rounded-xl border bg-white transition lg:rounded-2xl" @if($searchable) data-search="{{ mb_strtolower($item['question'].' '.$item['answer']) }}" x-show="!q || $el.dataset.search.includes(q.trim().toLowerCase())" @endif :class="open === {{ $i }} ? 'border-[1.5px] border-teal-600 shadow-[0_12px_16px_rgba(7,28,61,0.07),0_2px_3px_rgba(7,28,61,0.06)]' : 'border-ink-200'">
            <h3>
                <button type="button" id="{{ $prefix }}-q-{{ $i }}" aria-controls="{{ $prefix }}-a-{{ $i }}" :aria-expanded="(open === {{ $i }}).toString()" @click="open = open === {{ $i }} ? null : {{ $i }}"
                        class="flex w-full items-center gap-4 rounded-xl py-2.5 pr-2.5 pl-4 text-left lg:rounded-2xl lg:py-[22px] lg:pr-6 lg:pl-7">
                    <span class="flex-1 text-[15px] leading-[22px] font-bold font-display lg:t-h4">{{ $item['question'] }}</span>
                    <span class="grid size-10 shrink-0 place-items-center rounded-full transition" :class="open === {{ $i }} ? 'bg-teal-600 text-white' : 'bg-aqua-100 text-teal-600'">
                        <x-site.icon name="plus" x-show="open !== {{ $i }}" /><x-site.icon name="minus" x-show="open === {{ $i }}" x-cloak />
                    </span>
                </button>
            </h3>
            <div id="{{ $prefix }}-a-{{ $i }}" role="region" aria-labelledby="{{ $prefix }}-q-{{ $i }}" x-show="open === {{ $i }}" x-collapse @if($open !== $i) x-cloak @endif class="-mt-1 pr-4 pb-3 pl-4 lg:-mt-2 lg:pr-6 lg:pb-[22px] lg:pl-7">
                <p class="max-w-[680px] t-small text-ink-500 lg:t-body">{{ $item['answer'] }}</p>
                @if ($item['status'])<x-site.policy-label :status="$item['status']" class="mt-3" />@endif
            </div>
        </div>
    @endforeach
</div>
