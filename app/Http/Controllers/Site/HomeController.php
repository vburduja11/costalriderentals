<?php

namespace App\Http\Controllers\Site;

use App\Domain\Booking\RentalRequirements;
use App\Domain\Settings\Policy;
use App\Domain\Settings\SettingStatus;
use App\Http\Controllers\Controller;
use App\Models\VehicleClass;
use Illuminate\Contracts\View\View;

final class HomeController extends Controller
{
    public function __invoke(RentalRequirements $requirements, Policy $policy): View
    {
        $classes = VehicleClass::query()->bookable()->with('showcase.photos')->get();
        $faq = $this->faq($requirements, $policy);

        return view('site.home', [
            'classes' => $classes,
            'defaults' => [
                'pickup' => now()->addDays(7)->toDateString(),
                'return' => now()->addDays(10)->toDateString(),
            ],
            'faq' => $faq,
            'faqHasPending' => collect($faq)->contains(fn (array $i) => $i['status'] !== null && ! $i['status']->isApproved()),
            // Placeholder reviews from the design. Replace only with verified, attributable feedback.
            'testimonials' => [
                ['AB', 'Visiting Destin · Month Year', 'Placeholder review. Replace with a verified quote about the rental experience, shared with the customer’s permission.'],
                ['CD', 'Fort Walton Beach local · Month Year', 'Placeholder review. A short story about picking up the car and exploring the Emerald Coast will go here once verified.'],
                ['EF', 'Family trip · Month Year', 'Placeholder review. Use real, attributable feedback only — no invented names, ratings or quotes.'],
            ],
            'structuredData' => $this->structuredData(),
        ]);
    }

    /**
     * Answers come from Business rules; unapproved ones carry a "Confirm" label.
     *
     * @return list<array{question: string, answer: string, status: SettingStatus|null}>
     */
    private function faq(RentalRequirements $requirements, Policy $policy): array
    {
        $site = config('site');
        $req = fn (string $key) => $requirements->find($key) ?? ['text' => '', 'status' => null];
        $item = fn (string $question, array $r) => ['question' => $question, 'answer' => $r['text'], 'status' => $r['status']];

        return [
            $item('What is the minimum rental age?', $req('age')),
            ['question' => 'Do I need a valid driver’s license?', 'answer' => 'Yes. '.$req('license')['text'], 'status' => null],
            $item('Is a security deposit required?', $req('deposit')),
            $item('What insurance do I need?', $req('insurance')),
            $item('Is there a mileage limit?', $req('mileage')),
            $item('What is the fuel policy?', $req('fuel')),
            [
                'question' => 'How do pickup and return work?',
                'answer' => "Pick up and return at our office at {$site['address_line1']}, {$site['address_city']}. Opening hours and any delivery options for your dates are shown when you book.",
                'status' => $policy->ruleStatus(20),
            ],
            $item('What is your cancellation policy?', $req('cancellation')),
        ];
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
