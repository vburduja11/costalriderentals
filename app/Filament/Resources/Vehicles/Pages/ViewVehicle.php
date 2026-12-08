<?php

namespace App\Filament\Resources\Vehicles\Pages;

use App\Domain\Fleet\Actions\ReturnVehicleFromShop;
use App\Domain\Fleet\Actions\SendVehicleToShop;
use App\Domain\Fleet\VehicleMoney;
use App\Domain\Settings\Policy;
use App\Enums\ReservationStatus;
use App\Enums\StaffPermission;
use App\Enums\VehicleCostType;
use App\Enums\VehicleStatus;
use App\Filament\Forms\MoneyInput;
use App\Filament\Resources\Vehicles\VehicleResource;
use App\Models\Inspection;
use App\Models\InspectionDamage;
use App\Models\User;
use App\Models\Vehicle;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Support\Enums\Size;
use Filament\Support\Icons\Heroicon;

/**
 * Figma "Vehicle detail" (171:7492).
 *
 * @property Vehicle $record
 */
class ViewVehicle extends ViewRecord
{
    protected static string $resource = VehicleResource::class;

    protected string $view = 'filament.fleet.view-vehicle';

    public function getTitle(): string
    {
        return $this->record->title();
    }

    public function getSubheading(): string
    {
        $r = $this->record;
        $type = mb_strtolower($r->vehicleClass->name);

        return "{$r->color} {$type} · Unit {$r->unit_number} · {$r->seats} seats";
    }

    /** @return array<string, string> */
    public function getBreadcrumbs(): array
    {
        return [VehicleResource::getUrl() => 'Fleet', '' => "{$this->record->make} {$this->record->model}"];
    }

    protected function getHeaderActions(): array
    {
        return [
            EditAction::make()->icon(Heroicon::OutlinedPencil)->size(Size::Large)->color('gray')
                ->extraAttributes(['class' => 'crr-btn crr-btn--secondary']),
            $this->sendToShopAction(),
            $this->backFromShopAction(),
        ];
    }

    public function sendToShopAction(): Action
    {
        return Action::make('sendToShop')
            ->label('Send to shop')
            ->icon(Heroicon::OutlinedWrench)
            ->size(Size::Large)
            ->extraAttributes(['class' => 'crr-btn crr-btn--navy'])
            ->visible(fn () => $this->canManage() && in_array($this->record->status, [VehicleStatus::Available, VehicleStatus::OutOfService], true))
            ->modalHeading('Send this car to the shop?')
            ->modalDescription('It stops showing as available until you bring it back.')
            ->modalSubmitActionLabel('Send to shop')
            ->schema([TextInput::make('reason')->label('What is it for?')->required()->maxLength(120)->placeholder('Oil change')])
            ->action(function (array $data) {
                app(SendVehicleToShop::class)->run($this->user(), $this->record, $data['reason']);
                $this->record->refresh();
                Notification::make()->title('Sent to the shop.')->success()->send();
            });
    }

    public function backFromShopAction(): Action
    {
        return Action::make('backFromShop')
            ->label('Back from shop')
            ->icon(Heroicon::OutlinedCheckCircle)
            ->size(Size::Large)
            ->extraAttributes(['class' => 'crr-btn crr-btn--navy'])
            ->visible(fn () => $this->canManage() && $this->record->status === VehicleStatus::Maintenance)
            ->requiresConfirmation()
            ->modalHeading('Is the car ready to rent again?')
            ->action(function () {
                app(ReturnVehicleFromShop::class)->run($this->user(), $this->record);
                $this->record->refresh();
                Notification::make()->title('Ready to rent.')->success()->send();
            });
    }

    public function addServiceNoteAction(): Action
    {
        return Action::make('addServiceNote')
            ->label('Add service note')
            ->icon(Heroicon::OutlinedPlus)
            ->size(Size::Large)
            ->color('gray')
            ->extraAttributes(['class' => 'crr-btn crr-btn--secondary crr-btn--block'])
            ->visible(fn () => $this->canManage())
            ->modalHeading('Add a service note')
            ->schema([
                Select::make('type')->options(VehicleCostType::options())->required()->default(VehicleCostType::Service->value)->native(false),
                TextInput::make('notes')->label('What was done')->required()->maxLength(200),
                MoneyInput::make('amount_cents')->label('Cost')->required(),
                DatePicker::make('incurred_on')->label('Date')->required()->default(now())->maxDate(now()->addDay())->native(false),
                TextInput::make('odometer')->label('Miles')->integer()->minValue(0),
                TextInput::make('vendor')->label('Shop')->maxLength(80),
            ])
            ->action(function (array $data) {
                $this->record->costs()->create([...$data, 'created_by' => $this->user()->id]);
                if (($data['odometer'] ?? null) && $data['odometer'] > $this->record->odometer) {
                    $this->record->update(['odometer' => $data['odometer']]);
                }
                Notification::make()->title('Service note added.')->success()->send();
            });
    }

    public function blockDatesAction(): Action
    {
        return Action::make('blockDates')
            ->label('Block dates')
            ->icon(Heroicon::OutlinedNoSymbol)
            ->link()
            ->visible(fn () => $this->canManage())
            ->modalHeading('Block this car')
            ->modalDescription('The car can’t be booked in this time (detailing, a private use, a recall).')
            ->schema([
                DateTimePicker::make('starts_at')->label('From')->required()->seconds(false)->native(false),
                DateTimePicker::make('ends_at')->label('Until')->required()->seconds(false)->native(false)
                    ->rule(fn (Get $get) => 'after:'.$get('starts_at'))
                    ->validationMessages(['after' => 'The end must be after the start.']),
                TextInput::make('reason')->required()->maxLength(120),
            ])
            ->action(function (array $data) {
                $this->record->blocks()->create([...$data, 'created_by' => $this->user()->id]);
                Notification::make()->title('Dates blocked.')->success()->send();
            });
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        $policy = app(Policy::class);
        $class = $this->record->vehicleClass;

        return [
            'vehicle' => $this->record->load(['photos', 'costs', 'blocks']),
            'money' => VehicleMoney::for($this->record),
            'openBlock' => $this->record->blocks->firstWhere('ends_at', null),
            'deposit' => $class->deposit_cents,
            'depositStatus' => $policy->ruleStatus(8),
            'lastService' => $this->record->costs->first(),
            // Its bookings (on now and coming up, then the last few), inspections and damage history: each links to the booking.
            'bookings' => $this->record->reservations()->with('customer')
                ->whereIn('status', [ReservationStatus::Confirmed, ReservationStatus::CheckedOut])->orderBy('pickup_at')->limit(6)->get(),
            'pastBookings' => $this->record->reservations()->with('customer')
                ->whereNotIn('status', [ReservationStatus::Confirmed, ReservationStatus::CheckedOut, ReservationStatus::PendingPayment])->latest('return_at')->limit(4)->get(),
            'inspections' => Inspection::query()->with(['reservation', 'performer'])->withCount('damages')->where('vehicle_id', $this->record->id)
                ->whereNotNull('completed_at')->latest('completed_at')->limit(6)->get(),
            'damages' => InspectionDamage::query()->with('inspection.reservation')->where('is_new', true)
                ->whereHas('inspection', fn ($q) => $q->where('vehicle_id', $this->record->id))->latest('id')->limit(6)->get(),
        ];
    }

    private function canManage(): bool
    {
        return $this->user()->can(StaffPermission::ManageFleet->value);
    }

    private function user(): User
    {
        /** @var User */
        return auth()->user();
    }
}
