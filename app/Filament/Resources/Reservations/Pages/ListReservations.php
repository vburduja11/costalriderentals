<?php

namespace App\Filament\Resources\Reservations\Pages;

use App\Domain\Reservations\ReservationRow;
use App\Filament\Resources\Reservations\ReservationResource;
use App\Models\Reservation;
use App\Support\Money;
use Filament\Actions\Action;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Support\Enums\Size;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Builder;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Figma "Reservations — All reservations" (162:4095) and its Today / pickups / returns / active / cancellations views. */
class ListReservations extends ListRecords
{
    protected static string $resource = ReservationResource::class;

    private const TITLES = [
        'all' => ['All reservations', 'Every booking in one list. Click a row to open its workspace.'],
        'upcoming' => ['Upcoming', 'Booked for after today.'],
        'today' => ['Today', 'Pickups today, plus cars due back today or late.'],
        'pickups' => ["Today's pickups", 'Renters collecting a car today. Open one to check them out.'],
        'returns' => ["Today's returns", 'Cars due back today, and any that are late.'],
        'out' => ['Active rentals', 'Cars out with renters right now.'],
        'completed' => ['Completed', 'Returned cars.'],
        'cancelled' => ['Cancellations', 'Cancelled bookings and no-shows, with any refund still to send.'],
    ];

    public function getTitle(): string
    {
        return self::TITLES[$this->activeTab ?? 'all'][0] ?? 'Reservations';
    }

    public function getSubheading(): string
    {
        return self::TITLES[$this->activeTab ?? 'all'][1] ?? '';
    }

    /** @return array<string, string> */
    public function getBreadcrumbs(): array
    {
        return [ReservationResource::getUrl() => 'Reservations', '' => $this->getTitle()];
    }

    public function getDefaultActiveTab(): string|int|null
    {
        return 'all';
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('export')
                ->label('Export')->icon(Heroicon::OutlinedArrowDownTray)->size(Size::Large)
                ->extraAttributes(['class' => 'crr-btn crr-btn--secondary'])
                ->action(fn () => $this->export()),
            Action::make('new')
                ->label('New reservation')->icon(Heroicon::OutlinedPlus)->size(Size::Large)
                ->extraAttributes(['class' => 'crr-btn crr-btn--primary'])
                ->url(ReservationResource::getUrl('create')),
        ];
    }

    public function getTabs(): array
    {
        // Filament passes the query by parameter name: it must be called $query.
        $scopes = [
            'all' => ['All', null],
            'upcoming' => ['Upcoming', fn (Builder $query) => ReservationRow::upcoming($query)],
            'today' => ['Today', fn (Builder $query) => ReservationRow::today($query)],
            'out' => ['On rental', fn (Builder $query) => ReservationRow::onRental($query)],
            'completed' => ['Completed', fn (Builder $query) => ReservationRow::completed($query)],
            'cancelled' => ['Cancelled', fn (Builder $query) => ReservationRow::cancelled($query)],
            'pickups' => ["Today's pickups", fn (Builder $query) => ReservationRow::pickups($query)],
            'returns' => ["Today's returns", fn (Builder $query) => ReservationRow::returns($query)],
        ];
        $tabs = [];
        foreach ($scopes as $key => [$label, $scope]) {
            $count = ($scope ? $scope(Reservation::query()) : Reservation::query())->count();
            $tab = Tab::make($label)->badge($count);
            if ($scope) {
                $tab->modifyQueryUsing($scope);
            }
            // The two "today's" views are reached from the sidebar; keep the tab bar to Figma's six.
            $tabs[$key] = in_array($key, ['pickups', 'returns'], true) && $this->activeTab !== $key ? $tab->hidden() : $tab;
        }

        return $tabs;
    }

    /** CSV for the office: one line per booking in the current view. */
    public function export(): StreamedResponse
    {
        $query = $this->getFilteredSortedTableQuery() ?? Reservation::query();

        return response()->streamDownload(function () use ($query) {
            $out = fopen('php://output', 'w');
            assert($out !== false);
            fputcsv($out, ['Reservation', 'Booked', 'Source', 'Renter', 'Phone', 'Email', 'Car type', 'Car', 'Pickup', 'Return', 'Status', 'Total', 'Paid', 'Refunded', 'Balance'], escape: '');
            $query->chunk(200, function ($rows) use ($out) {
                foreach ($rows as $r) {
                    /** @var Reservation $r */
                    fputcsv($out, [
                        $r->number, $r->created_at->format('Y-m-d'), $r->source->value, $r->customer?->fullName(), $r->customer?->phone, $r->customer?->email,
                        $r->vehicleClass->name, $r->vehicle?->unit_number, $r->pickup_at->format('Y-m-d H:i'), $r->return_at->format('Y-m-d H:i'),
                        $r->status->label(), Money::toInput($r->total_cents), Money::toInput($r->paid_cents), Money::toInput($r->refunded_cents), Money::toInput($r->balance_cents),
                    ], escape: '');
                }
            });
            fclose($out);
        }, 'reservations-'.now()->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv']);
    }
}
