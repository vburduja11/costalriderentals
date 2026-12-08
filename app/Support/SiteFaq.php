<?php

namespace App\Support;

use App\Domain\Booking\RentalRequirements;
use App\Domain\Payments\PaymentPlans;
use App\Domain\Settings\Policy;
use App\Domain\Settings\SettingStatus;
use App\Enums\PaymentPlan;

/**
 * Questions and answers for the public FAQ. Policy answers come from Business rules, so they change
 * with the admin settings; an answer whose rule is not approved yet shows a "Confirm" label.
 *
 * @phpstan-type FaqItem array{question: string, answer: string, status: SettingStatus|null}
 */
final class SiteFaq
{
    public function __construct(
        private readonly RentalRequirements $requirements,
        private readonly Policy $policy,
        private readonly PaymentPlans $plans,
    ) {}

    /** @return array<string, array{title: string, icon: string, items: list<FaqItem>}> */
    public function topics(): array
    {
        $site = config('site');
        $address = "{$site['address_line1']}, {$site['address_city']}";

        return [
            'booking' => ['title' => 'Booking & payment', 'icon' => 'calendar', 'items' => [
                $this->plain('How do I book a car?', 'Choose your dates and vehicle type, add any extras, enter the driver details and pay securely online. It takes a few minutes, and the car is kept for you while you check out.'),
                $this->plain('Which payment methods do you accept?', 'Credit and debit cards, including Apple Pay and Google Pay where your device supports them. Payments are processed by Stripe; we never see or store your full card number.'),
                $this->paymentPlans(),
                $this->req('What is your cancellation policy?', 'cancellation'),
            ]],
            'drivers' => ['title' => 'Drivers & requirements', 'icon' => 'id-card', 'items' => [
                $this->req('What is the minimum rental age?', 'age'),
                ['question' => 'Do I need a valid driver’s license?', 'answer' => 'Yes. '.$this->text('license'), 'status' => null],
                $this->rule('Can someone else drive the car?', 'Yes. Add every driver when you book so we can check their license before pickup. Any additional driver fee is shown in your total before you pay.', 3),
                $this->req('What insurance do I need?', 'insurance'),
            ]],
            'deposit' => ['title' => 'Deposit & charges', 'icon' => 'card', 'items' => [
                $this->req('Is a security deposit required?', 'deposit'),
                $this->req('What if the car is damaged?', 'damage'),
                $this->req('What happens if I return the car late?', 'late'),
            ]],
            'trip' => ['title' => 'On the road', 'icon' => 'car', 'items' => [
                $this->req('Is there a mileage limit?', 'mileage'),
                $this->req('What is the fuel policy?', 'fuel'),
                $this->req('Is there anything I can’t do with the car?', 'prohibited'),
            ]],
            'pickup' => ['title' => 'Pickup & return', 'icon' => 'key', 'items' => [
                $this->rule('How do pickup and return work?', "Pick up and return at our office at {$address}. Bring the license of every driver and the card you paid with. We walk around the car with you and record the mileage and fuel together.", 20),
                $this->rule('What are your opening hours?', 'Pickup and return times for each day are listed on our contact page and offered when you choose your dates.', 20),
                $this->rule('Can you deliver the car to me?', 'Delivery is available in selected areas. If your address is covered, the option and its price appear when you book.', 26),
            ]],
        ];
    }

    /**
     * The short list shown on the homepage.
     *
     * @return list<FaqItem>
     */
    public function featured(): array
    {
        $t = $this->topics();

        return [$t['drivers']['items'][0], $t['drivers']['items'][1], $t['deposit']['items'][0], $t['drivers']['items'][3], $t['trip']['items'][0], $t['booking']['items'][3]];
    }

    /** @param list<FaqItem> $items */
    public static function hasPending(array $items): bool
    {
        return collect($items)->contains(fn (array $i) => $i['status'] !== null && ! $i['status']->isApproved());
    }

    /** @return FaqItem */
    private function paymentPlans(): array
    {
        $percent = $this->plans->partPercent();
        $answer = $this->plans->isOffered(PaymentPlan::Part) && $percent
            ? "Yes. You can pay in full, or pay {$percent}% now to confirm and the rest before pickup. The security deposit is separate."
            : 'You pay the rental total when you book. The security deposit is separate.';

        return ['question' => 'Can I pay part now and the rest later?', 'answer' => $answer, 'status' => $this->policy->ruleStatus(12)];
    }

    /** @return FaqItem */
    private function req(string $question, string $key): array
    {
        $item = $this->requirements->find($key);

        return ['question' => $question, 'answer' => $item['text'] ?? '', 'status' => $item['status'] ?? null];
    }

    /** @return FaqItem */
    private function rule(string $question, string $answer, int $rule): array
    {
        return ['question' => $question, 'answer' => $answer, 'status' => $this->policy->ruleStatus($rule)];
    }

    /** @return FaqItem */
    private function plain(string $question, string $answer): array
    {
        return ['question' => $question, 'answer' => $answer, 'status' => null];
    }

    private function text(string $key): string
    {
        return $this->requirements->find($key)['text'] ?? '';
    }
}
