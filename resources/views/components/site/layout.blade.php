@props([
    'title' => null,
    'description' => 'Local car rentals in Fort Walton Beach, Destin and Florida’s Emerald Coast. Reserve online in minutes.',
    'step' => null,          // checkout step 1–6: shows the checkout header and short footer
    'hero' => false,         // homepage: hero has its own nav; the sticky header slides in after it
    'canonical' => null,
    'noindex' => false,
    'appBar' => true,        // false when the page has its own sticky action bar on phones
])
@php
    $site = config('site');
    $fullTitle = $title ? "{$title} · {$site['name']}" : "{$site['name']} — Car Rentals in Fort Walton Beach & Destin, FL";
@endphp
<!DOCTYPE html>
<html lang="en" class="bg-white">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $fullTitle }}</title>
    <meta name="description" content="{{ $description }}">
    <link rel="canonical" href="{{ $canonical ?? url()->current() }}">
    @if ($noindex || $step)<meta name="robots" content="noindex, nofollow">@endif
    <meta property="og:type" content="website">
    <meta property="og:title" content="{{ $fullTitle }}">
    <meta property="og:description" content="{{ $description }}">
    <meta property="og:image" content="{{ asset('images/site/hero-beach-1280.webp') }}">
    <meta name="theme-color" content="#071c3d">
    @fonts
    {{-- Motion is on before first paint so revealed sections don't flash; if the script never runs, show everything. --}}
    <script>document.documentElement.classList.add('motion');setTimeout(function(){if(!window.__motion)document.documentElement.classList.remove('motion')},2500)</script>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @livewireStyles
    {{ $head ?? '' }}
</head>
<body class="min-h-dvh bg-white">
    <a href="#main" class="sr-only focus:not-sr-only focus:fixed focus:top-3 focus:left-3 focus:z-[100] focus:rounded-full focus:bg-navy-900 focus:px-4 focus:py-2 focus:text-white">Skip to content</a>

    @if ($step)
        <x-site.checkout-header :step="$step" />
    @else
        <x-site.header :hero="$hero" />
    @endif

    <main id="main">{{ $slot }}</main>

    @if ($step)
        <x-site.checkout-footer />
    @else
        <x-site.footer />
        @if ($appBar)<x-site.app-bar />@endif
    @endif

    @livewireScripts
</body>
</html>
