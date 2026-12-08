<x-site.layout title="Our fleet" description="Sedans, SUVs, minivans, Jeeps and convertibles for rent in Fort Walton Beach and Destin, Florida.">
    <section class="bg-navy-900 py-7 text-white lg:py-16">
        <div class="site-container flex flex-col gap-3 lg:gap-4">
            <p class="t-eyebrow text-aqua-400">Explore our fleet</p>
            <h1 class="t-display">Find Your Perfect Coastal Ride</h1>
            <p class="max-w-[640px] t-body lg:t-body-lg text-ink-300">Pick a vehicle type, then choose your dates to see live availability and your total.</p>
        </div>
    </section>
    <section class="bg-ink-50 py-6 lg:py-20">
        <div class="site-container grid gap-x-6 gap-y-4 sm:gap-y-8 sm:grid-cols-2 lg:grid-cols-3">
            @forelse ($classes as $i => $c)
                <x-site.vehicle-card :vehicle="$c" :eager="$i < 3" />
            @empty
                <p class="t-body text-ink-500">Our fleet is being updated. Call or text {{ config('site.phone') }} to reserve.</p>
            @endforelse
        </div>
    </section>
    <x-site.cta-banner />
</x-site.layout>
