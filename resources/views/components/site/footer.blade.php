@php $site = config('site'); @endphp
<footer id="contact" class="border-t border-navy-700 bg-navy-900 pt-8 pb-[calc(116px+env(safe-area-inset-bottom))] text-white lg:pt-20 lg:pb-8">
    {{-- Figma 45:2130 "Footer (compact)" on phones --}}
    <div class="flex flex-col gap-4 px-6 lg:hidden">
        <x-site.logo dark size="h-20" />
        <p class="flex gap-2 t-small"><x-site.icon name="pin" class="mt-0.5 size-4 text-aqua-400" />{{ $site['address_line1'] }}, {{ $site['address_city'] }}, {{ $site['address_region'] }} {{ $site['address_zip'] }}</p>
        <a href="tel:{{ $site['phone_e164'] }}" class="flex gap-2 t-small"><x-site.icon name="phone" class="mt-0.5 size-4 text-aqua-400" />{{ $site['phone'] }} · Call or Text</a>
        <nav aria-label="Footer" class="flex flex-wrap gap-x-4 gap-y-2 t-label">
            <a href="{{ route('home') }}">Home</a><a href="{{ route('cars.index') }}">Rent a Car</a><a href="{{ route('about') }}">About Us</a><a href="{{ route('faq') }}">FAQ</a><a href="{{ route('contact') }}">Contact</a>
        </nav>
        <nav aria-label="Policies" class="flex flex-wrap gap-x-3.5 gap-y-1 t-caption text-ink-300"><a href="{{ route('legal.terms') }}" class="hover:text-white">Rental Terms</a><a href="{{ route('legal.privacy') }}" class="hover:text-white">Privacy Policy</a><a href="{{ route('legal.cancellation') }}" class="hover:text-white">Cancellation Policy</a></nav>
        <div class="flex items-center gap-2">
            @forelse ($site['social'] as $network => $url)
                <a href="{{ $url }}" rel="me noopener" target="_blank" class="grid size-[34px] place-items-center rounded-full border border-ink-300" aria-label="{{ ucfirst($network) }}"><x-site.icon name="link" class="size-4" /></a>
            @empty
                @foreach (range(1, 3) as $i)<span class="grid size-[34px] place-items-center rounded-full border border-dashed border-ink-300 text-ink-300" aria-hidden="true"><x-site.icon name="link" class="size-4" /></span>@endforeach
                <span class="t-caption text-ink-300">Add verified accounts</span>
            @endforelse
        </div>
        <p class="t-caption text-ink-300">© {{ now()->year }} {{ $site['name'] }}</p>
    </div>
    <div class="site-container hidden lg:block">
        <div class="flex flex-col gap-12 lg:flex-row lg:gap-16">
            <div class="flex flex-col gap-5 lg:w-[360px] lg:shrink-0">
                <x-site.logo dark size="h-20" />
                <p class="t-small text-ink-300">Coastal Ride Rentals — local car rentals for Fort Walton Beach, Destin and Florida’s Emerald Coast.</p>
                <div class="flex items-center gap-2.5">
                    @forelse ($site['social'] as $network => $url)
                        <a href="{{ $url }}" rel="me noopener" target="_blank" class="grid size-10 place-items-center rounded-full border border-ink-300 hover:border-white" aria-label="{{ ucfirst($network) }}"><x-site.icon name="link" class="size-[18px]" /></a>
                    @empty
                        @foreach (range(1, 3) as $i)
                            <span class="grid size-10 place-items-center rounded-full border border-dashed border-ink-300 text-ink-300" aria-hidden="true"><x-site.icon name="link" class="size-[18px]" /></span>
                        @endforeach
                        <span class="t-caption text-ink-300">Social links — add verified accounts</span>
                    @endforelse
                </div>
            </div>
            <div class="grid flex-1 grid-cols-2 gap-10 sm:grid-cols-[auto_auto_1fr] sm:gap-16">
                <div class="flex flex-col gap-3.5">
                    <p class="t-eyebrow text-aqua-400">Navigate</p>
                    <a class="t-small hover:text-aqua-400" href="{{ route('home') }}">Home</a>
                    <a class="t-small hover:text-aqua-400" href="{{ route('cars.index') }}">Rent a Car</a>
                    <a class="t-small hover:text-aqua-400" href="{{ route('about') }}">About Us</a>
                    <a class="t-small hover:text-aqua-400" href="{{ route('faq') }}">FAQ</a>
                    <a class="t-small hover:text-aqua-400" href="{{ route('contact') }}">Contact</a>
                </div>
                <div class="flex flex-col gap-3.5">
                    <p class="t-eyebrow text-aqua-400">Policies</p>
                    <a class="t-small hover:text-aqua-400" href="{{ route('legal.terms') }}">Rental Terms</a>
                    <a class="t-small hover:text-aqua-400" href="{{ route('legal.privacy') }}">Privacy Policy</a>
                    <a class="t-small hover:text-aqua-400" href="{{ route('legal.cancellation') }}">Cancellation Policy</a>
                </div>
                <address class="col-span-2 flex flex-col gap-4 not-italic sm:col-span-1">
                    <p class="t-eyebrow text-aqua-400">Visit or Contact</p>
                    <p class="flex gap-3 t-small"><x-site.icon name="pin" class="mt-0.5 text-aqua-400" /><span>{{ $site['address_line1'] }}<br>{{ $site['address_city'] }}, {{ $site['address_region'] }} {{ $site['address_zip'] }}</span></p>
                    <a href="tel:{{ $site['phone_e164'] }}" class="flex gap-3 t-small hover:text-aqua-400"><x-site.icon name="phone" class="mt-0.5 text-aqua-400" /><span>{{ $site['phone'] }}<br>Call or Text</span></a>
                </address>
            </div>
        </div>
        <div class="mt-14 h-px bg-navy-700"></div>
        <div class="mt-8 flex flex-col gap-2 t-caption text-ink-300 sm:flex-row sm:justify-between">
            <p>© {{ now()->year }} {{ $site['name'] }}. All rights reserved.</p>
            <p>{{ $site['address_line1'] }}, {{ $site['address_city'] }}, {{ $site['address_region'] }} {{ $site['address_zip'] }}</p>
        </div>
    </div>
</footer>
