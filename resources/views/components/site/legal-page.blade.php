@props(['title', 'crumb', 'eyebrow', 'intro' => null, 'description' => null, 'sections', 'meta' => [], 'draft' => null])
@php $site = config('site'); @endphp
{{--
    Layout for the policy pages linked from the footer (Rental terms, Privacy policy, Cancellation policy):
    the navy page hero, a sticky contents list that follows the reader, and numbered section cards.
    $sections: list of [id, title, icon, ?number]. $draft: a note shown while the business hasn't approved the wording.
--}}
<x-site.layout :title="$title" :description="$description ?? $intro">
    <x-site.page-hero :crumb="$crumb" :eyebrow="$eyebrow" :title="$title" :intro="$intro">
        @if ($meta !== [])
            <ul class="mt-3 flex flex-wrap gap-2">
                @foreach ($meta as $item)
                    <li class="pill bg-white/10 text-white ring-1 ring-white/15">{{ $item }}</li>
                @endforeach
            </ul>
        @endif
    </x-site.page-hero>

    <section class="bg-ink-50 py-10 lg:py-[88px]">
        <div class="site-container flex flex-col gap-8 lg:flex-row lg:gap-16"
             x-data="{ active: @js($sections[0][0] ?? '') }"
             x-init="const io = new IntersectionObserver(es => es.forEach(e => { if (e.isIntersecting) active = e.target.id }), { rootMargin: '-30% 0px -60% 0px' }); $el.querySelectorAll('[data-legal-section]').forEach(s => io.observe(s))">
            <aside class="lg:sticky lg:top-28 lg:w-[300px] lg:shrink-0 lg:self-start">
                <nav aria-label="On this page" class="-mx-4 flex gap-2 overflow-x-auto px-4 pb-1 lg:mx-0 lg:flex-col lg:gap-0.5 lg:overflow-visible lg:rounded-[20px] lg:border lg:border-ink-200 lg:bg-white lg:p-3">
                    <p class="hidden px-3 pt-1 pb-2 t-eyebrow text-ink-500 lg:block">On this page</p>
                    @foreach ($sections as $section)
                        @php [$id, $label, $icon] = $section; $number = $section[3] ?? null; @endphp
                        <a href="#{{ $id }}" :aria-current="active === '{{ $id }}' ? 'true' : null"
                           :class="active === '{{ $id }}' ? 'lg:bg-aqua-100 border-teal-600' : 'border-ink-200'"
                           class="group flex shrink-0 items-center gap-3 rounded-full border bg-white px-4 py-2.5 t-label text-navy-900 transition-colors hover:border-teal-600 lg:rounded-xl lg:border-0 lg:bg-transparent lg:px-3 lg:hover:bg-aqua-100">
                            <span class="hidden size-9 place-items-center rounded-lg bg-aqua-100 text-teal-600 transition-colors group-aria-[current=true]:bg-teal-600 group-aria-[current=true]:text-white lg:grid">@if ($number !== null)<span class="t-label">{{ $number }}</span>@else<x-site.icon :name="$icon" class="size-[18px]" />@endif</span>
                            {{ $label }}
                        </a>
                    @endforeach
                </nav>
                @if ($draft)
                    <p class="mt-4 hidden rounded-xl border border-sand-400 bg-sand-100 px-3.5 py-3 t-small text-navy-900 lg:block">{{ $draft }}</p>
                @endif
            </aside>

            <div class="flex min-w-0 flex-1 flex-col gap-6">
                @if ($draft)
                    <p class="rounded-xl border border-sand-400 bg-sand-100 px-4 py-3 t-small text-navy-900 lg:hidden">{{ $draft }}</p>
                @endif
                {{ $slot }}

                <div class="flex flex-col gap-5 rounded-[24px] bg-navy-900 p-7 text-white lg:flex-row lg:items-center lg:p-10" data-reveal>
                    <span class="grid size-14 shrink-0 place-items-center rounded-2xl bg-aqua-400 text-navy-900"><x-site.icon name="chat" class="size-7" /></span>
                    <div class="flex-1">
                        <h2 class="t-h3">Questions about this page?</h2>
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
</x-site.layout>
