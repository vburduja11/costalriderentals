<?php

namespace App\Http\Controllers\Site;

use App\Http\Controllers\Controller;
use App\Models\VehicleClass;
use App\Support\SiteFaq;
use Illuminate\Contracts\View\View;

final class HomeController extends Controller
{
    public function __invoke(SiteFaq $siteFaq): View
    {
        $classes = VehicleClass::query()->bookable()->with('showcase.photos')->get();
        $faq = $siteFaq->featured();

        return view('site.home', [
            'classes' => $classes,
            'defaults' => [
                'pickup' => now()->addDays(7)->toDateString(),
                'return' => now()->addDays(10)->toDateString(),
            ],
            'faq' => $faq,
            'faqHasPending' => SiteFaq::hasPending($faq),
            // Placeholder reviews from the design. Replace only with verified, attributable feedback.
            'testimonials' => [
                ['AB', 'Visiting Destin · Month Year', 'Placeholder review. Replace with a verified quote about the rental experience, shared with the customer’s permission.'],
                ['CD', 'Fort Walton Beach local · Month Year', 'Placeholder review. A short story about picking up the car and exploring the Emerald Coast will go here once verified.'],
                ['EF', 'Family trip · Month Year', 'Placeholder review. Use real, attributable feedback only — no invented names, ratings or quotes.'],
            ],
            'structuredData' => $this->structuredData(),
        ]);
    }

    /** @return array<string, mixed> */
    private function structuredData(): array
    {
        $site = config('site');

        return [
            '@context' => 'https://schema.org',
            '@type' => 'AutoRental',
            'name' => $site['name'],
            'url' => url('/'),
            'telephone' => $site['phone_e164'],
            'image' => asset('images/site/hero-beach-1280.webp'),
            'address' => [
                '@type' => 'PostalAddress',
                'streetAddress' => $site['address_line1'],
                'addressLocality' => $site['address_city'],
                'addressRegion' => $site['address_region'],
                'postalCode' => $site['address_zip'],
                'addressCountry' => 'US',
            ],
            'areaServed' => $site['service_area'],
        ];
    }
}
