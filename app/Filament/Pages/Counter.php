<?php

namespace App\Filament\Pages;

use App\Domain\Inspections\Actions\ScheduleInspection;
use App\Domain\Operations\TodayBoard;
use App\Enums\AgreementStatus;
use App\Enums\DepositStatus;
use App\Enums\InspectionType;
use App\Enums\ReservationStatus;
use App\Enums\StaffPermission;
use App\Filament\Resources\Inspections\InspectionResource;
use App\Filament\Resources\Reservations\ReservationResource;
use App\Models\Deposit;
use App\Models\Reservation;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Enums\Size;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/**
 * Figma "iPad — Today at the counter" (154:3712): big rows for today's renters, one tap to start
 * the check-out or check-in inspection (spec I4 Counter page).
 */
class Counter extends Page
{
    protected string $view = 'filament.pages.counter';

    protected static ?string $slug = 'counter';

    protected static ?string $title = 'Today at the counter';

    protected static ?string $navigationLabel = 'Counter';

    protected static string|UnitEnum|null $navigationGroup = 'Operations';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedDeviceTablet;

    protected static ?int $navigationSort = 1;

    public string $show = 'all';

    public static function canAccess(): bool
    {
        return (bool) auth()->user()?->can(StaffPermission::ManageBookings->value);
    }

    public function getSubheading(): string
    {
        return now()->format('D, M j, Y').' · '.config('site.address_city', 'Fort Walton Beach');
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('lock')->label('Lock')->icon(Heroicon::OutlinedLockClosed)->size(Size::Large)->color('gray')
                ->extraAttributes(['data-test' => 'lock'])
                ->action(fn () => $this->lock()),
            Action::make('new')->label('New booking')->icon(Heroicon::OutlinedPlus)->size(Size::Large)
                ->extraAttributes(['class' => 'crr-btn crr-btn--primary'])->url(ReservationResource::getUrl('create')),
        ];
    }

    /**
     * Spec I8: the shared counter iPad has a "lock" button (and locks itself after LOCK_AFTER_MINUTES
     * without a touch) that signs the staff member out and returns to the login screen.
     */
    public const LOCK_AFTER_MINUTES = 10;

    public function lock(): void
    {
        Filament::auth()->logout();
        session()->invalidate();
        session()->regenerateToken();
        $this->redirect(Filament::getLoginUrl() ?? '/admin/login');
    }

    public function board(): TodayBoard
    {
        return new TodayBoard;
    }

    public function unsigned(): int
    {
        return Reservation::where('status', ReservationStatus::Confirmed)->whereBetween('pickup_at', [now()->startOfDay(), now()->addHours(48)])
            ->whereDoesntHave('agreements', fn (Builder $q) => $q->where('status', AgreementStatus::Signed))->count();
    }

    public function depositsHeld(): int
    {
        return Deposit::whereIn('status', [DepositStatus::Held, DepositStatus::Renewing])->count();
    }

    public function startAction(): Action
    {
        return Action::make('start')
            ->label(fn (array $arguments) => ($arguments['kind'] ?? 'pickup') === 'return' ? 'Check in' : 'Check out')
            ->icon(fn (array $arguments) => ($arguments['kind'] ?? 'pickup') === 'return' ? Heroicon::OutlinedArrowRightStartOnRectangle : Heroicon::OutlinedArrowRightEndOnRectangle)
            ->size(Size::Large)
            ->extraAttributes(fn (array $arguments) => ['class' => 'crr-btn '.(($arguments['kind'] ?? 'pickup') === 'return' ? 'crr-btn--accent' : 'crr-btn--primary').' crr-counter__go'])
            ->action(function (array $arguments, Action $action) {
                $r = Reservation::findOrFail((int) $arguments['reservation']);
                if (! in_array($r->status, [ReservationStatus::Confirmed, ReservationStatus::CheckedOut], true)) {
                    Notification::make()->danger()->title('This booking can not be checked out or in.')->send();
                    $action->halt();
                }
                if ($r->vehicle_id === null) {
                    Notification::make()->warning()->title('Assign a car first')->body('Pick the car on the booking, then start the check-out.')->send();

                    return redirect(ReservationResource::getUrl('view', ['record' => $r]));
                }
                $type = $r->status === ReservationStatus::CheckedOut ? InspectionType::Return : InspectionType::Pickup;

                return redirect(InspectionResource::getUrl('run', ['record' => app(ScheduleInspection::class)->run($r, $type)]));
            });
    }
}
