@props(['dark' => false])
{{-- Approximation of the client's script logo until their vector logo arrives (Figma note). --}}
<a href="{{ route('home') }}" {{ $attributes->merge(['class' => 'inline-flex flex-col leading-none whitespace-nowrap']) }} aria-label="Coastal Ride Rentals — home">
    <span class="font-logo text-[28px] leading-[30px] font-bold italic tracking-[-0.07px] {{ $dark ? 'text-white' : 'text-navy-900' }}">Coastal Ride</span>
    <span class="text-[12px] leading-4 font-semibold tracking-[2.4px] {{ $dark ? 'text-aqua-400' : 'text-teal-600' }}">R E N T A L S</span>
</a>
