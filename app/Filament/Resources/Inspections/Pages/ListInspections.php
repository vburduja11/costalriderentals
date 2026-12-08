<?php

namespace App\Filament\Resources\Inspections\Pages;

use App\Domain\Inspections\Actions\ScheduleInspection;
use App\Enums\InspectionStatus;
use App\Enums\InspectionType;
use App\Enums\ReservationStatus;
use App\Filament\Resources\Inspections\InspectionResource;
use App\Models\Reservation;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Schema;
use Filament\Support\Enums\Size;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Builder;

/** Figma "Inspections — List" (167:6059). */
class ListInspections extends ListRecords
{
    protected static string $resource = InspectionResource::class;

    protected static ?string $title = 'Inspections';

    public function getSubheading(): string
    {
        return 'Photos, mileage and fuel taken at every pickup and return.';
    }

    /** @return array<string, string> */
    public function getBreadcrumbs(): array
    {
        return [InspectionResource::getUrl() => 'Inspections'];
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('startInspection')
                ->label('Start inspection')
                ->icon(Heroicon::OutlinedClipboardDocumentCheck)
                ->size(Size::Large)
                ->extraAttributes(['class' => 'crr-btn crr-btn--primary'])
                ->modalHeading('Start an inspection')
                ->modalDescription('Pick the booking. Cars going out get a pickup inspection; cars coming back get a return inspection.')
                ->schema([
                    Select::make('reservation')
                        ->label('Booking')
                        ->required()
                        ->searchable()
                        ->options(fn () => self::startable()),
                ])
                ->modalSubmitActionLabel('Start')
                ->action(function (array $data) {
                    $reservation = Reservation::query()->findOrFail((int) $data['reservation']);
                    $type = $reservation->status === ReservationStatus::CheckedOut ? InspectionType::Return : InspectionType::Pickup;
                    $inspection = app(ScheduleInspection::class)->run($reservation, $type);

                    return redirect(InspectionResource::getUrl('run', ['record' => $inspection]));
                }),
        ];
    }

    /** @return array<int, string> */
    public static function startable(): array
    {
        return Reservation::query()
            ->whereIn('status', [ReservationStatus::Confirmed, ReservationStatus::CheckedOut])
            ->with(['customer', 'vehicle'])
            ->orderByRaw("case when status = 'confirmed' then pickup_at else return_at end")
            ->limit(100)->get()
            ->mapWithKeys(fn (Reservation $r) => [$r->id => sprintf('#%s · %s · %s %s · %s',
                $r->number, $r->customer?->fullName(),
                $r->status === ReservationStatus::CheckedOut ? 'return' : 'pickup',
                ($r->status === ReservationStatus::CheckedOut ? $r->return_at : $r->pickup_at)->format('M j g:i A'),
                $r->vehicle?->title() ?? 'no car assigned')])
            ->all();
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            $this->getTabsContentComponent(),
            EmbeddedTable::make(),
        ]);
    }

    public function getTabs(): array
    {
        // Filament passes the query by parameter name: it must be called $query.
        $today = fn (Builder $query) => $query->where('inspections.status', '!=', InspectionStatus::Completed)
            ->where(fn (Builder $q) => $q->where('inspections.status', InspectionStatus::InProgress)
                ->orWhere(InspectionResource::dueAt(), '<=', now()->endOfDay()));
        $review = fn (Builder $query) => $query->where('inspections.status', InspectionStatus::Completed)->where('type', InspectionType::Return)
            ->whereNull('charges_added_at')->whereHas('damages', fn (Builder $d) => $d->where('is_new', true));
        $pickup = fn (Builder $query) => $query->where('type', InspectionType::Pickup);
        $return = fn (Builder $query) => $query->where('type', InspectionType::Return);
        $count = fn (?callable $scope = null) => ($scope ? $scope(InspectionResource::getEloquentQuery()) : InspectionResource::getEloquentQuery())->count();

        return [
            'today' => Tab::make('To do today')->badge($count($today))->modifyQueryUsing($today),
            'review' => Tab::make('Damage to review')->badge($count($review))->modifyQueryUsing($review),
            'pickup' => Tab::make('Pickup')->badge($count($pickup))->modifyQueryUsing($pickup),
            'return' => Tab::make('Return')->badge($count($return))->modifyQueryUsing($return),
            'all' => Tab::make('All')->badge($count()),
        ];
    }
}
