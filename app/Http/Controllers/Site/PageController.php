<?php

namespace App\Http\Controllers\Site;

use App\Domain\Settings\Managed\OpeningHours;
use App\Domain\Settings\Policy;
use App\Http\Controllers\Controller;
use App\Models\BusinessHour;
use App\Models\VehicleClass;
use App\Support\SiteFaq;
use Illuminate\Contracts\View\View;

/** The content pages in the main navigation: About Us, FAQ and Contact. */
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

    private static function time(?string $hhmm): string
    {
        return now()->setTimeFromTimeString((string) $hhmm)->format('g:i A');
    }
}
