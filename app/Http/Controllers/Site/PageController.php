<?php

namespace App\Http\Controllers\Site;

use App\Domain\Agreements\AgreementSnapshot;
use App\Domain\Agreements\DefaultTerms;
use App\Domain\Booking\RentalRequirements;
use App\Domain\Settings\Managed\OpeningHours;
use App\Domain\Settings\Policy;
use App\Http\Controllers\Controller;
use App\Models\AgreementTemplate;
use App\Models\BusinessHour;
use App\Models\VehicleClass;
use App\Support\SiteFaq;
use Illuminate\Contracts\View\View;

/** The content pages: About Us, FAQ and Contact in the main navigation; the policy pages in the footer. */
final class PageController extends Controller
{
    public function about(): View
    {
        return view('site.about', [
            'classes' => VehicleClass::query()->bookable()->with('showcase.photos')->get(),
        ]);
    }

    public function faq(SiteFaq $faq): View
    {
        $topics = $faq->topics();

        return view('site.faq', [
            'topics' => $topics,
            'hasPending' => SiteFaq::hasPending(array_merge(...array_column($topics, 'items'))),
        ]);
    }

    public function contact(Policy $policy): View
    {
        $hours = BusinessHour::query()->get()->keyBy('weekday');
        // Monday first, Sunday last.
        $week = collect([1, 2, 3, 4, 5, 6, 0])->map(function (int $day) use ($hours) {
            $h = $hours->get($day);

            return [
                'day' => OpeningHours::DAYS[$day],
                'today' => now()->dayOfWeek === $day,
                'text' => match (true) {
                    $h === null || (! $h->is_closed && ($h->opens_at === null || $h->closes_at === null)) => 'To be confirmed',
                    $h->is_closed => 'Closed',
                    default => self::time($h->opens_at).' – '.self::time($h->closes_at),
                },
            ];
        });

        return view('site.contact', ['week' => $week, 'hoursStatus' => $policy->ruleStatus(20)]);
    }

    /** The rental rules at a glance and the full terms of the agreement customers sign. */
    public function terms(RentalRequirements $requirements, AgreementSnapshot $snapshot): View
    {
        $template = AgreementTemplate::active();

        return view('site.legal.terms', [
            'rules' => $requirements->all(),
            'terms' => $template?->terms() ?? DefaultTerms::body()['terms'],
            'floridaNote' => $template->body['florida_note'] ?? DefaultTerms::body()['florida_note'],
            'version' => $template?->version,
            'approved' => $template?->isApproved() ?? false,
            'effective' => $template?->effective_from,
            'business' => $snapshot->business(),
        ]);
    }

    public function privacy(Policy $policy, AgreementSnapshot $snapshot): View
    {
        $days = $policy->value('drivers.license_image_retention_days');

        return view('site.legal.privacy', [
            'retentionDays' => is_numeric($days) ? (int) $days : null,
            'retentionStatus' => $policy->ruleStatus(4),
            'business' => $snapshot->business(),
        ]);
    }

    public function cancellation(Policy $policy, RentalRequirements $requirements, AgreementSnapshot $snapshot): View
    {
        $hours = $policy->value('booking.free_cancellation_hours');
        $late = $policy->value('booking.late_cancellation_refund_percent');

        return view('site.legal.cancellation', [
            'freeHours' => is_numeric($hours) ? (int) $hours : null,
            'latePercent' => is_numeric($late) ? (int) $late : null,
            'wording' => $policy->value('booking.cancellation_wording'),
            'status' => $policy->ruleStatus(23),
            'rejected' => $policy->value('drivers.rejected_driver_refund'),
            'rejectedPercent' => $policy->value('drivers.rejected_driver_refund_percent'),
            'rejectedStatus' => $policy->ruleStatus(7),
            'deposit' => $requirements->find('deposit'),
            'business' => $snapshot->business(),
        ]);
    }

    private static function time(?string $hhmm): string
    {
        return now()->setTimeFromTimeString((string) $hhmm)->format('g:i A');
    }
}
