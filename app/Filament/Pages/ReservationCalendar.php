<?php

namespace App\Filament\Pages;

use App\Domain\Operations\CalendarData;
use App\Domain\Reservations\Actions\AssignVehicle;
use App\Enums\StaffPermission;
use App\Filament\Resources\Reservations\ReservationResource;
use App\Models\Reservation;
use App\Models\User;
use App\Models\Vehicle;
use BackedEnum;
use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Enums\Size;
use Filament\Support\Icons\Heroicon;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Url;
use UnitEnum;

/**
 * Figma "Reservations — Calendar" (166:4994). Built in-house (spec I4): month grid, and day/week
 * rows per car where a booking is dragged to another car (availability re-checked).
 */
class ReservationCalendar extends Page
{
    protected string $view = 'filament.pages.reservation-calendar';

    protected static ?string $slug = 'reservations/calendar';

    protected static ?string $title = 'Reservation calendar';

    protected static ?string $navigationLabel = 'Calendar';

    protected static string|UnitEnum|null $navigationGroup = 'Operations';

    protected static ?string $navigationParentItem = 'Reservations';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCalendar;

    protected static ?int $navigationSort = 2;

    #[Url]
    public string $mode = 'month';

    #[Url]
    public string $date = '';

    public static function canAccess(): bool
    {
        return (bool) auth()->user()?->can(StaffPermission::ManageBookings->value);
    }

    public function mount(): void
    {
        $this->mode = in_array($this->mode, ['day', 'week', 'month'], true) ? $this->mode : 'month';
        $this->date = $this->day()->format('Y-m-d');
    }

    public function getSubheading(): string
    {
        return $this->mode === 'month'
            ? 'Every pickup, return and shop day for the month. Switch to Week to move a booking to another car.'
            : 'One row per car. Drag a booking onto another car of the same type to move it.';
    }

    /** @return array<string, string> */
    public function getBreadcrumbs(): array
    {
        return [ReservationResource::getUrl() => 'Reservations', '' => 'Calendar'];
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('new')->label('New reservation')->icon(Heroicon::OutlinedPlus)->size(Size::Large)
                ->extraAttributes(['class' => 'crr-btn crr-btn--primary'])->url(ReservationResource::getUrl('create')),
        ];
    }

    public function day(): CarbonImmutable
    {
        $tz = (string) config('app.timezone');
        try {
            $parsed = $this->date !== '' ? CarbonImmutable::createFromFormat('Y-m-d', $this->date, $tz) : null;

            return ($parsed ?: CarbonImmutable::now($tz))->startOfDay();
        } catch (\Throwable) {
            return CarbonImmutable::now($tz)->startOfDay();
        }
    }

    public function start(): CarbonImmutable
    {
        return match ($this->mode) {
            'week' => $this->day()->startOfWeek(CarbonImmutable::MONDAY),
            'day' => $this->day(),
            default => $this->day()->startOfMonth(),
        };
    }

    public function heading(): string
    {
        $s = $this->start();

        return match ($this->mode) {
            'week' => $s->format('M j').' – '.$s->addDays(6)->format($s->month === $s->addDays(6)->month ? 'j, Y' : 'M j, Y'),
            'day' => $s->format('l, F j'),
            default => $s->format('F Y'),
        };
    }

    public function setMode(string $mode): void
    {
        $this->mode = in_array($mode, ['day', 'week', 'month'], true) ? $mode : 'month';
    }

    public function shift(int $by): void
    {
        $d = $this->day();
        $next = match ($this->mode) {
            'week' => $d->addWeeks($by),
            'day' => $d->addDays($by),
            default => $d->startOfMonth()->addMonths($by),
        };
        $this->date = $next->format('Y-m-d');
    }

    public function today(): void
    {
        $this->date = now()->format('Y-m-d');
    }

    /** @return array<string, mixed> */
    public function data(): array
    {
        $calendar = new CalendarData;

        return $this->mode === 'month'
            ? ['weeks' => $calendar->month($this->start())]
            : ['rows' => $calendar->timeline($this->start(), $this->mode === 'day' ? 1 : 7)];
    }

    /** Drag and drop in day/week: give the booking to another car (same checks as "Assign car"). */
    public function moveTo(int $reservationId, int $vehicleId): void
    {
        $user = auth()->user();
        assert($user instanceof User);
        $reservation = Reservation::findOrFail($reservationId);
        $vehicle = Vehicle::findOrFail($vehicleId);
        if ($reservation->vehicle_id === $vehicle->id) {
            return;
        }
        try {
            app(AssignVehicle::class)->run($reservation, $vehicle, $user);
            Notification::make()->success()->title("#{$reservation->number} moved to {$vehicle->title()} · {$vehicle->unit_number}")->send();
        } catch (ValidationException $e) {
            Notification::make()->danger()->title((string) collect($e->errors())->flatten()->first())->send();
        } catch (AuthorizationException $e) {
            Notification::make()->danger()->title($e->getMessage())->send();
        }
    }
}
