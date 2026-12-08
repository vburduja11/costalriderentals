<?php

namespace App\Filament\Pages;

use App\Domain\Inspections\Actions\ScheduleInspection;
use App\Domain\Operations\TodayBoard;
use App\Enums\InspectionType;
use App\Enums\ReservationStatus;
use App\Enums\StaffPermission;
use App\Filament\Resources\Inspections\InspectionResource;
use App\Filament\Resources\Reservations\ReservationResource;
use App\Models\Reservation;
use App\Models\User;
use App\Support\Money;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Pages\Dashboard as BaseDashboard;
use Filament\Support\Enums\Size;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\View\View;

/**
 * Figma "Operations Dashboard" (175:9332): greeting, Next up, today's counts, Today's schedule
 * and "Needs you". Everything comes from TodayBoard so the Counter shows the same day.
 */
class Dashboard extends BaseDashboard
{
    // Figma "Icon/grid"
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedSquares2x2;

    protected string $view = 'filament.pages.dashboard';

    public function board(): TodayBoard
    {
        return new TodayBoard;
    }

    public function getHeader(): ?View
    {
        /** @var User $user */
        $user = auth()->user();
        $now = now();
        $stats = $this->board()->stats();
        $jobs = array_filter([
            $stats['deliveries'] ? trans_choice(':count delivery|:count deliveries', $stats['deliveries']) : null,
            $stats['collections'] ? trans_choice(':count collection|:count collections', $stats['collections']) : null,
        ]);

        return view('filament.pages.dashboard-header', [
            'date' => $now->format('l, F j'),
            'greeting' => match (true) {
                $now->hour < 12 => 'Good morning',
                $now->hour < 17 => 'Good afternoon',
                default => 'Good evening',
            },
            'firstName' => strtok($user->name, ' ') ?: $user->name,
            'summary' => trans_choice('{0} No pickups|{1} 1 pickup|[2,*] :count pickups', $stats['pickups'])
                .' and '.trans_choice('{0}no returns|{1}1 return|[2,*]:count returns', $stats['returns']).' today'
                .($jobs ? ', including '.implode(' and ', $jobs) : '').'. Here is what to do next.',
            'canBook' => $user->can(StaffPermission::ManageBookings->value),
        ]);
    }

    public function getTitle(): string
    {
        return 'Dashboard';
    }

    /** "Start check-out" / "Start check-in" on the Next up card and schedule rows. */
    public function startAction(): Action
    {
        return Action::make('start')
            ->label(fn (array $arguments) => ($arguments['kind'] ?? 'pickup') === 'return' ? 'Start check-in' : 'Start check-out')
            ->icon(Heroicon::OutlinedKey)->size(Size::Large)
            ->extraAttributes(['class' => 'crr-btn crr-btn--accent'])
            ->action(function (array $arguments, Action $action) {
                $r = Reservation::findOrFail((int) $arguments['reservation']);
                $type = $r->status === ReservationStatus::CheckedOut ? InspectionType::Return : InspectionType::Pickup;
                if ($r->vehicle_id === null) {
                    Notification::make()->warning()->title('Assign a car first')->body('Open the booking and pick the car.')->send();

                    return redirect(ReservationResource::getUrl('view', ['record' => $r]));
                }
                if ($type === InspectionType::Pickup && $r->pickupBalanceBlock() !== null) {
                    Notification::make()->warning()->title('Balance '.Money::format($r->balance_cents).' due')
                        ->body('Take the payment on the booking before the car goes out.')->send();

                    return redirect(ReservationResource::getUrl('view', ['record' => $r]));
                }
                if ($type === InspectionType::Return && ! $r->inspection(InspectionType::Pickup)?->isCompleted()) {
                    Notification::make()->warning()->title('Add the pickup mileage and fuel first')->body('This car went out without a pickup inspection. Enter them on the booking, then check it in.')->send();

                    return redirect(ReservationResource::getUrl('view', ['record' => $r]));
                }
                if ($type === InspectionType::Pickup && $r->cardNamesToCheck()) {
                    Notification::make()->warning()->title('Check the cards first')->body('More than one card paid. Open the booking and tick that every card is in the renter’s or a listed driver’s name.')->send();

                    return redirect(ReservationResource::getUrl('view', ['record' => $r]));
                }
                if (! in_array($r->status, [ReservationStatus::Confirmed, ReservationStatus::CheckedOut], true)) {
                    Notification::make()->danger()->title('This booking can not be checked out or in.')->send();
                    $action->halt();
                }

                return redirect(InspectionResource::getUrl('run', ['record' => app(ScheduleInspection::class)->run($r, $type)]));
            });
    }
}
