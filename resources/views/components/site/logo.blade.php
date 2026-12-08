@props(['dark' => false, 'size' => 'h-12 lg:h-14'])
{{-- The client's logo (resources/images/site/logo.png → WebP). The light version is for dark backgrounds. --}}
@php $file = $dark ? 'logo-light' : 'logo'; @endphp
<a href="{{ route('home') }}" {{ $attributes->merge(['class' => 'inline-flex shrink-0']) }} aria-label="Coastal Ride Rentals — home">
    <img src="{{ asset("images/site/{$file}-360.webp") }}"
         srcset="{{ asset("images/site/{$file}-180.webp") }} 180w, {{ asset("images/site/{$file}-360.webp") }} 360w, {{ asset("images/site/{$file}-720.webp") }} 720w"
         sizes="(min-width: 1024px) 160px, 120px"
         alt="Coastal Ride Rentals" width="1774" height="887" class="{{ $size }} w-auto">
</a>
