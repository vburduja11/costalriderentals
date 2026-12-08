@php $site = config('site'); @endphp
<x-site.layout title="Frequently asked questions" description="Answers about booking, driver requirements, deposits, pickup and return at Coastal Ride Rentals in Fort Walton Beach.">
    <x-slot:head>
        <script type="application/ld+json">{!! json_encode([
            '@context' => 'https://schema.org', '@type' => 'FAQPage',
            'mainEntity' => collect($topics)->flatMap(fn ($t) => $t['items'])->filter(fn ($i) => $i['answer'] !== '')->map(fn ($i) => ['@type' => 'Question', 'name' => $i['question'], 'acceptedAnswer' => ['@type' => 'Answer', 'text' => $i['answer']]])->values(),
        ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) !!}</script>
    </x-slot:head>

    <div x-data="{ q: '', has(el) { const t = this.q.trim().toLowerCase(); return !t || [...el.querySelectorAll('[data-search]')].some(e => e.dataset.search.includes(t)) } }">
        <x-site.page-hero crumb="FAQ" eyebrow="Good to know" title="Frequently Asked Questions"
            intro="Everything about booking, drivers, deposits and pickup. Can’t find your answer? Our local team is a call or text away.">
            <label class="relative mt-4 block max-w-[560px]">
                <span class="sr-only">Search the questions</span>
                <x-site.icon name="search" class="pointer-events-none absolute top-1/2 left-5 -translate-y-1/2 text-ink-500" />
                <input type="search" x-model.debounce.150ms="q" placeholder="Search, e.g. deposit, age, fuel" dusk="faq-search"
                       class="h-14 w-full rounded-full border-0 bg-white pr-5 pl-13 t-body text-navy-900 shadow-card-hover placeholder:text-ink-500 focus:ring-4 focus:ring-aqua-400/50">
            </label>
        </x-site.page-hero>

        <section class="bg-ink-50 py-10 lg:py-[96px]">
            <div class="site-container flex flex-col gap-8 lg:flex-row lg:gap-16">
                {{-- Topics --}}
                <aside class="lg:sticky lg:top-28 lg:w-[300px] lg:shrink-0 lg:self-start">
                    <nav aria-label="FAQ topics" class="-mx-4 flex gap-2 overflow-x-auto px-4 pb-1 lg:mx-0 lg:flex-col lg:overflow-visible lg:rounded-[20px] lg:border lg:border-ink-200 lg:bg-white lg:p-3">
                        @foreach ($topics as $key => $topic)
                            <a href="#{{ $key }}" class="flex shrink-0 items-center gap-3 rounded-full border border-ink-200 bg-white px-4 py-2.5 t-label text-navy-900 hover:border-teal-600 lg:rounded-xl lg:border-0 lg:px-3 lg:hover:bg-aqua-100">
                                <span class="hidden size-9 place-items-center rounded-lg bg-aqua-100 text-teal-600 lg:grid"><x-site.icon :name="$topic['icon']" class="size-[18px]" /></span>
                                {{ $topic['title'] }}
                                <span class="ml-auto hidden t-caption text-ink-500 lg:inline">{{ count($topic['items']) }}</span>
                            </a>
                        @endforeach
                    </nav>
                    @if ($hasPending)
                        <p class="mt-4 hidden rounded-xl border border-sand-400 bg-sand-100 px-3.5 py-3 t-small text-navy-900 lg:block">Answers marked “Confirm” are still being finalised by Coastal Ride Rentals. The signed rental agreement is the binding document.</p>
                    @endif
                </aside>

                {{-- Questions --}}
                <div class="flex min-w-0 flex-1 flex-col gap-12">
                    @foreach ($topics as $key => $topic)
                        <section id="{{ $key }}" class="scroll-mt-28" aria-labelledby="{{ $key }}-title" x-show="has($el)">
                            <h2 id="{{ $key }}-title" class="mb-4 flex items-center gap-3 t-h3 lg:mb-5">
                                <span class="grid size-10 place-items-center rounded-xl bg-navy-900 text-aqua-400"><x-site.icon :name="$topic['icon']" /></span>{{ $topic['title'] }}
                            </h2>
                            <x-site.faq-list :items="$topic['items']" :prefix="$key" :open="$loop->first ? 0 : null" searchable />
                        </section>
                    @endforeach
                    <div x-show="!has($root)" x-cloak class="rounded-[20px] border border-dashed border-ink-300 bg-white p-8 text-center">
                        <p class="t-h4">No questions match “<span x-text="q"></span>”</p>
                        <p class="mt-1 t-small text-ink-500">Try another word, or ask us directly.</p>
                    </div>

                    {{-- Still have questions --}}
                    <div class="flex flex-col gap-5 rounded-[24px] bg-navy-900 p-7 text-white lg:flex-row lg:items-center lg:p-10">
                        <span class="grid size-14 shrink-0 place-items-center rounded-2xl bg-aqua-400 text-navy-900"><x-site.icon name="chat" class="size-7" /></span>
                        <div class="flex-1">
                            <h2 class="t-h3">Still have a question?</h2>
                            <p class="mt-1 t-small text-ink-300">Our local team answers calls and texts, or send us a message.</p>
                        </div>
                        <div class="flex flex-col gap-3 sm:flex-row">
                            <a href="tel:{{ $site['phone_e164'] }}" class="btn-aqua"><x-site.icon name="phone" />{{ $site['phone'] }}</a>
                            <a href="{{ route('contact') }}" class="btn-ghost-light">Send a message</a>
                        </div>
                    </div>
                </div>
            </div>
        </section>
    </div>
</x-site.layout>
