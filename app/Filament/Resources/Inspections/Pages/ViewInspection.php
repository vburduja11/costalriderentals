<?php

namespace App\Filament\Resources\Inspections\Pages;

use App\Domain\Documents\DocumentStore;
use App\Domain\Inspections\Actions\AddReturnCharges;
use App\Domain\Inspections\InspectionPdf;
use App\Domain\Inspections\InspectionPhotos;
use App\Domain\Inspections\ReturnCharges;
use App\Domain\Settings\Policy;
use App\Domain\Settings\SettingStatus;
use App\Enums\InspectionType;
use App\Enums\PhotoAngle;
use App\Enums\SignatureRole;
use App\Enums\StaffPermission;
use App\Filament\Resources\Inspections\InspectionResource;
use App\Filament\Resources\Reservations\ReservationResource;
use App\Models\Inspection;
use App\Models\InspectionDamage;
use App\Models\InspectionPhoto;
use App\Models\Signature;
use App\Models\User;
use App\Support\Money;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\Concerns\InteractsWithRecord;
use Filament\Resources\Pages\Page;
use Filament\Support\Enums\Size;
use Filament\Support\Icons\Heroicon;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Office review of a finished inspection (spec "Damage comparison"): summary tiles, pickup and
 * return photos side by side, damage found with charges, checks, signatures, return charges.
 *
 * @property Inspection $record
 */
class ViewInspection extends Page
{
    use InteractsWithRecord;

    protected static string $resource = InspectionResource::class;

    protected string $view = 'filament.inspections.view';

    public function mount(int|string $record): void
    {
        $inspection = $this->resolveRecord($record);
        assert($inspection instanceof Inspection);
        $this->record = $inspection->load(['reservation.customer', 'vehicle', 'photos', 'damages.photos', 'results.item', 'signatures', 'performer']);
        abort_unless(InspectionResource::canView($inspection), 403);
    }

    public function getTitle(): string
    {
        return $this->record->type->label().' inspection · '.($this->record->reservation->customer?->fullName() ?? '#'.$this->record->reservation->number);
    }

    public function getSubheading(): string
    {
        $i = $this->record;
        if (! $i->isCompleted()) {
            return 'Not finished yet. Open it on the iPad to carry on.';
        }

        return 'Finished '.$i->completed_at?->tz((string) config('app.timezone'))->format('D, M j \a\t g:i A').' by '.rtrim($i->performer->name ?? 'staff', '.').'. The record can not change.';
    }

    /** @return array<string, string> */
    public function getBreadcrumbs(): array
    {
        return [InspectionResource::getUrl() => 'Inspections', ReservationResource::getUrl('view', ['record' => $this->record->reservation]) => '#'.$this->record->reservation->number, '' => $this->record->type->label()];
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('download')
                ->label('Download report')->icon(Heroicon::OutlinedArrowDownTray)->size(Size::Large)
                ->extraAttributes(['class' => 'crr-btn crr-btn--secondary'])
                ->action(function (): StreamedResponse {
                    $i = $this->record;
                    $bytes = $i->document ? app(DocumentStore::class)->read($i->document) : app(InspectionPdf::class)->render($i);

                    return response()->streamDownload(fn () => print ($bytes), $i->reservation->number.'-'.$i->type->value.'-inspection.pdf', ['Content-Type' => 'application/pdf']);
                }),
            Action::make('resume')
                ->label('Open on iPad')->icon(Heroicon::OutlinedDeviceTablet)->size(Size::Large)
                ->extraAttributes(['class' => 'crr-btn crr-btn--primary'])
                ->visible(fn () => ! $this->record->isCompleted())
                ->url(fn () => InspectionResource::getUrl('run', ['record' => $this->record])),
            Action::make('damageCharge')
                ->label('Set damage charge')->icon(Heroicon::OutlinedCurrencyDollar)->size(Size::Large)
                ->extraAttributes(['class' => 'crr-btn crr-btn--secondary'])
                ->visible(fn () => $this->canCharge() && $this->record->newDamages()->isNotEmpty())
                ->modalDescription('What it costs to repair. The damage fee rule (rule 18) still needs the owner’s approval; use the repair quote.')
                ->schema([
                    Select::make('damage')->label('Damage')->required()
                        ->options(fn () => $this->record->newDamages()->mapWithKeys(fn (InspectionDamage $d) => [$d->id => $d->summary()])->all()),
                    TextInput::make('amount')->label('Charge ($)')->required()->numeric()->minValue(0)->maxValue(50000)->prefix('$'),
                ])
                ->action(function (array $data) {
                    $damage = $this->record->damages->firstWhere('id', (int) $data['damage']) ?? abort(404);
                    app(AddReturnCharges::class)->setDamageCharge($damage, (int) round(((float) $data['amount']) * 100), $this->user());
                    $this->record->load('damages.photos');
                    Notification::make()->success()->title('Damage charge saved')->send();
                }),
            Action::make('addCharges')
                ->label('Add these charges')->icon(Heroicon::OutlinedPlusCircle)->size(Size::Large)
                ->extraAttributes(['class' => 'crr-btn crr-btn--accent'])
                ->visible(fn () => $this->canCharge() && $this->record->charges_added_at === null && $this->charges()['total_cents'] > 0)
                ->requiresConfirmation()
                ->modalHeading(fn () => 'Add '.Money::format($this->charges()['total_cents']).' to the bill?')
                ->modalDescription('The charges go on the booking and the balance due goes up. Charging the card or the deposit is done from Payments.')
                ->action(function () {
                    $sum = app(AddReturnCharges::class)->run($this->record, $this->user());
                    $this->record->refresh();
                    Notification::make()->success()->title(Money::format($sum).' added to the bill')->send();
                }),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function charges(): array
    {
        return app(ReturnCharges::class)->for($this->record);
    }

    public function pickup(): ?Inspection
    {
        return $this->record->isReturn()
            ? $this->record->reservation->inspection(InspectionType::Pickup)?->load(['photos', 'signatures'])
            : null;
    }

    /** @return list<array{angle: PhotoAngle, then: ?string, now: ?string, verdict: ?string}> */
    public function photoRows(): array
    {
        $pickup = $this->pickup();

        return array_map(fn (PhotoAngle $a) => [
            'angle' => $a,
            'then' => $this->url($pickup?->photoFor($a)),
            'now' => $this->url($this->record->photoFor($a)),
            'verdict' => $this->record->photoFor($a)?->compare_result,
        ], PhotoAngle::required());
    }

    public function url(?InspectionPhoto $photo): ?string
    {
        return $photo ? app(InspectionPhotos::class)->url($photo) : null;
    }

    public function ruleStatus(int $n): SettingStatus
    {
        return app(Policy::class)->ruleStatus($n);
    }

    /** @return array<string, Signature|null> */
    public function signatureRows(): array
    {
        $pickup = $this->record->isReturn() ? $this->pickup() : $this->record;

        return array_filter([
            'Renter at pickup' => $pickup?->signature(SignatureRole::Renter),
            'Renter at return' => $this->record->isReturn() ? $this->record->signature(SignatureRole::Renter) : false,
            'Staff' => $this->record->signature(SignatureRole::Staff),
        ], fn ($v) => $v !== false);
    }

    private function canCharge(): bool
    {
        return $this->record->isReturn() && $this->record->isCompleted() && $this->user()->can(StaffPermission::TakePayments->value);
    }

    private function user(): User
    {
        $user = auth()->user();
        assert($user instanceof User);

        return $user;
    }
}
