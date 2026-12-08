<?php

namespace App\Filament\Resources\Customers\Pages;

use App\Domain\Customers\Actions\CustomerDataRequest;
use App\Domain\Drivers\Actions\ReviewDriver;
use App\Domain\Drivers\DriverQueue;
use App\Domain\Settings\Policy;
use App\Domain\Settings\SettingStatus;
use App\Enums\StaffPermission;
use App\Enums\StaffRole;
use App\Filament\Resources\Customers\CustomerResource;
use App\Http\Controllers\Admin\LicenseImageController;
use App\Models\Customer;
use App\Models\Driver;
use App\Models\LicenseImage;
use App\Models\Reservation;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Filament\Support\Enums\Size;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

/**
 * Figma "Customers — Driver approval" (172:8064). License photos stay hidden until a
 * staff member asks to see one for 30 seconds; every view is logged.
 *
 * @property Customer $record
 */
class ViewCustomer extends ViewRecord
{
    protected static string $resource = CustomerResource::class;

    protected string $view = 'filament.customers.view-customer';

    /**
     * Staff ticks per driver: [driverId][check key] => bool.
     *
     * @var array<int, array<string, bool>>
     */
    public array $checks = [];

    public function mount(int|string $record): void
    {
        parent::mount($record);
        foreach ($this->drivers() as $driver) {
            $this->checks[$driver->id] = array_merge(array_fill_keys(array_keys(Driver::CHECKS), false), $driver->checklist ?? []);
        }
    }

    public function getTitle(): string
    {
        return $this->record->fullName();
    }

    public function getSubheading(): ?string
    {
        $next = $this->upcoming()->first();
        if ($next === null) {
            return 'No upcoming trips.';
        }
        $when = $next->pickup_at->isToday() ? 'today' : $next->pickup_at->format('D, M j');
        $waiting = $next->drivers->contains(fn (Driver $d) => in_array($d->approval_status, DriverQueue::OPEN, true));

        return "Picks up a {$next->vehicleClass->displayTitle()} {$when} at {$next->pickup_at->format('g:i A')}.".($waiting ? ' Check the driver, then approve.' : '');
    }

    /** @return array<string, string> */
    public function getBreadcrumbs(): array
    {
        return [CustomerResource::getUrl() => 'Customers', '' => $this->record->fullName()];
    }

    protected function getHeaderActions(): array
    {
        $pending = $this->drivers()->filter(fn (Driver $d) => in_array($d->approval_status, DriverQueue::OPEN, true));

        return [
            Action::make('message')->label('Message')->icon(Heroicon::OutlinedPaperAirplane)->size(Size::Large)
                ->extraAttributes(['class' => 'crr-btn crr-btn--secondary'])
                ->url('mailto:'.$this->record->email),
            Action::make('approveHeader')->label('Approve driver')->icon(Heroicon::OutlinedUserPlus)->size(Size::Large)
                ->extraAttributes(['class' => 'crr-btn crr-btn--primary'])
                ->visible($pending->count() === 1 && $this->canReview())
                ->action(fn () => $this->approve((int) $pending->first()?->id)),
            ActionGroup::make([
                Action::make('exportData')->label('Export their data')->icon(Heroicon::OutlinedArrowDownTray)
                    ->action(function () {
                        /** @var User $owner */
                        $owner = auth()->user();
                        $json = (string) json_encode(app(CustomerDataRequest::class)->export($this->record, $owner), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

                        return response()->streamDownload(fn () => print ($json), 'customer-'.$this->record->id.'-data.json', ['Content-Type' => 'application/json']);
                    }),
                Action::make('anonymise')->label('Remove their personal data')->icon(Heroicon::OutlinedUserMinus)->color('danger')
                    ->requiresConfirmation()
                    ->modalHeading('Remove this customer\'s personal data?')
                    ->modalDescription('Name, contact details, address, insurance, license numbers and license photos are removed for good. Bookings, payments, invoices and signed agreements are kept for your tax and legal records. This cannot be undone.')
                    ->modalSubmitActionLabel('Remove personal data')
                    ->action(function (Action $action) {
                        /** @var User $owner */
                        $owner = auth()->user();
                        try {
                            app(CustomerDataRequest::class)->anonymise($this->record, $owner);
                        } catch (ValidationException $e) {
                            Notification::make()->title(collect($e->errors())->flatten()->first())->danger()->send();
                            $action->halt();

                            return;
                        }
                        Notification::make()->title('Personal data removed. Financial records kept.')->success()->send();
                        $this->redirect(CustomerResource::getUrl('view', ['record' => $this->record]));
                    }),
            ])->label('Data request')->icon(Heroicon::OutlinedShieldCheck)->button()->color('gray')
                ->visible(fn () => (bool) auth()->user()?->hasRole(StaffRole::Owner->value)),
        ];
    }

    /**
     * Drivers on this customer's bookings (the renter and anyone they added), newest booking first.
     *
     * @return Collection<int, Driver>
     */
    public function drivers(): Collection
    {
        return Driver::query()
            ->whereHas('reservations', fn ($q) => $q->where('customer_id', $this->record->id)->whereNotIn('status', ['cancelled', 'pending_payment']))
            ->with(['licenseImages', 'reviewer', 'reservations' => fn ($q) => $q->where('customer_id', $this->record->id)->with('vehicleClass')])
            ->orderByRaw("FIELD(approval_status, 'pending', 'needs_new_photo', 'rejected', 'approved')")
            ->latest('id')
            ->get();
    }

    /** @return Collection<int, Reservation> */
    public function upcoming(): Collection
    {
        return $this->record->reservations()->whereIn('status', DriverQueue::ACTIVE)
            ->with(['vehicleClass.showcase', 'drivers'])->orderBy('pickup_at')->get();
    }

    /** @return Collection<int, Reservation> */
    public function trips(): Collection
    {
        return $this->record->reservations()->whereNotIn('status', ['pending_payment'])
            ->with('vehicleClass.showcase')->latest('pickup_at')->limit(10)->get();
    }

    public function canReview(): bool
    {
        return (bool) auth()->user()?->can(StaffPermission::ApproveDrivers->value);
    }

    /** A fresh 30-second link to one license photo. Opening it is what gets logged. */
    public function reveal(int $imageId): ?string
    {
        abort_unless($this->canReview(), 403);
        $image = LicenseImage::whereKey($imageId)->whereNull('purged_at')
            ->whereIn('driver_id', $this->drivers()->pluck('id'))->first();

        return $image ? LicenseImageController::url($image) : null;
    }

    /** Staff read the number off the license photo or the card. */
    public function saveLicenseNumber(int $driverId, string $number): void
    {
        abort_unless($this->canReview(), 403);
        $driver = $this->drivers()->firstWhere('id', $driverId);
        abort_if($driver === null, 404);
        $number = trim($number);
        if ($number !== '' && ! preg_match('/^[A-Za-z0-9 \-]{4,25}$/', $number)) {
            Notification::make()->title('Use letters, numbers, spaces or dashes (4–25 characters).')->warning()->send();

            return;
        }
        $driver->setLicenseNumber($number);
        activity()->performedOn($driver)->causedBy(auth()->user())->log('License number saved');
        Notification::make()->title('License number saved')->success()->send();
    }

    /**
     * The full date of birth and license number, for staff who review drivers. Each look is logged.
     *
     * @return array{dob: ?string, license: ?string}
     */
    public function revealDetails(int $driverId): array
    {
        abort_unless($this->canReview(), 403);
        $driver = $this->drivers()->firstWhere('id', $driverId);
        abort_if($driver === null, 404);
        activity()->performedOn($driver)->causedBy(auth()->user())->log('Viewed date of birth and license number');

        return ['dob' => $driver->birthDate()?->format('M j, Y'), 'license' => $driver->license_number];
    }

    public function approve(int $driverId): void
    {
        $this->decide($driverId, fn (ReviewDriver $r, Driver $d, User $u) => $r->approve($d, $u, $this->checks[$driverId] ?? []), 'Driver approved');
    }

    public function askForNewPhotoAction(): Action
    {
        return $this->reasonAction('askForNewPhoto', 'Ask for a new photo', 'What should the customer fix?', 'The photo is blurry. Please retake it in good light with all four corners visible.',
            fn (ReviewDriver $r, Driver $d, User $u, string $why) => $r->askForNewPhoto($d, $u, $why), 'New photo requested');
    }

    public function rejectAction(): Action
    {
        return $this->reasonAction('reject', 'Reject driver', 'Why can’t this driver be approved?', 'The license expires before the return date.',
            fn (ReviewDriver $r, Driver $d, User $u, string $why) => $r->reject($d, $u, $why), 'Driver rejected')
            ->color('danger');
    }

    public function policyStatus(int $rule): SettingStatus
    {
        return app(Policy::class)->ruleStatus($rule);
    }

    public function minAge(): ?int
    {
        $v = app(Policy::class)->value('drivers.min_age');

        return is_numeric($v) ? (int) $v : null;
    }

    private function reasonAction(string $name, string $label, string $question, string $placeholder, callable $do, string $done): Action
    {
        return Action::make($name)
            ->label($label)
            ->button()
            ->size(Size::Large)
            ->icon($name === 'reject' ? Heroicon::OutlinedXCircle : Heroicon::OutlinedPaperAirplane)
            ->extraAttributes(['class' => 'crr-btn '.($name === 'reject' ? 'crr-btn--ghost' : 'crr-btn--secondary'), 'data-test' => $name])
            ->visible(fn () => $this->canReview())
            ->modalHeading($label)
            ->modalSubmitActionLabel($label)
            ->schema([Textarea::make('reason')->label($question)->placeholder($placeholder)->required()->minLength(5)->maxLength(500)->rows(3)])
            ->action(function (array $data, array $arguments) use ($do, $done) {
                $this->decide((int) ($arguments['driver'] ?? 0), fn (ReviewDriver $r, Driver $d, User $u) => $do($r, $d, $u, (string) $data['reason']), $done);
            });
    }

    private function decide(int $driverId, callable $do, string $done): void
    {
        abort_unless($this->canReview(), 403);
        $driver = $this->drivers()->firstWhere('id', $driverId);
        abort_if($driver === null, 404);
        /** @var User $user */
        $user = auth()->user();

        try {
            $do(app(ReviewDriver::class), $driver, $user);
        } catch (InvalidArgumentException $e) {
            Notification::make()->title($e->getMessage())->warning()->send();

            return;
        }
        Notification::make()->title($done)->body('We emailed the renter.')->success()->send();
    }
}
