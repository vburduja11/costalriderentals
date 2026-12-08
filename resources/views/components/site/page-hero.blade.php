@props(['eyebrow', 'title', 'intro' => null, 'crumb'])
{{-- Header band for the content pages (About, FAQ, Contact): navy with the brand's swoosh and waves. --}}
<section {{ $attributes->merge(['class' => 'relative isolate overflow-hidden bg-[linear-gradient(163deg,#0e2a52_14%,#071c3d_86%)] text-white']) }}>
    <img src="{{ asset('images/site/cta-glow-1.svg') }}" alt="" aria-hidden="true" class="absolute top-[-320px] left-[-220px] -z-10 size-[720px] max-w-none opacity-80">
    <img src="{{ asset('images/site/cta-waves.svg') }}" alt="" aria-hidden="true" class="absolute -top-10 right-0 -z-10 hidden size-[340px] opacity-70 lg:block">
    <div class="site-container flex flex-col gap-3 pt-5 pb-9 lg:gap-4 lg:pt-12 lg:pb-24">
        <nav aria-label="Breadcrumb" class="t-small text-ink-300">
            <ol class="flex items-center gap-1.5">
                <li><a href="{{ route('home') }}" class="hover:text-white">Home</a></li>
                <li aria-hidden="true"><x-site.icon name="chevron-right" class="size-4" /></li>
                <li aria-current="page" class="text-white">{{ $crumb }}</li>
            </ol>
        </nav>
        <p class="mt-2 flex items-center gap-2 t-eyebrow text-aqua-400 lg:mt-8"><x-site.icon name="waves" class="size-[18px]" />{{ $eyebrow }}</p>
        <h1 class="max-w-[820px] t-display">{{ $title }}</h1>
        <img src="{{ asset('images/site/slogan-underline.svg') }}" alt="" aria-hidden="true" class="-mt-1 h-3 w-48">
        @if ($intro)<p class="max-w-[640px] t-body lg:t-body-lg text-ink-300">{{ $intro }}</p>@endif
        {{ $slot }}
    </div>
</section>
