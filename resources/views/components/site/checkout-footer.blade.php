@php $site = config('site'); @endphp
<footer id="contact" class="border-t border-ink-200 bg-white py-6">
    <div class="site-container flex flex-col gap-3 t-caption text-ink-500 sm:flex-row sm:items-center sm:justify-between">
        <p>© {{ now()->year }} {{ $site['name'] }} · {{ $site['address_line1'] }}, {{ $site['address_city'] }}, {{ $site['address_region'] }}</p>
        <p class="flex gap-6">
            {{-- New tab, so the booking in progress stays open. --}}
            <a href="{{ route('legal.terms') }}" target="_blank" rel="noopener" class="text-teal-700 hover:underline">Rental terms</a>
            <a href="{{ route('legal.privacy') }}" target="_blank" rel="noopener" class="text-teal-700 hover:underline">Privacy policy</a>
            <a href="tel:{{ $site['phone_e164'] }}" class="text-teal-700 hover:underline">Need help? {{ $site['phone'] }}</a>
        </p>
    </div>
</footer>
